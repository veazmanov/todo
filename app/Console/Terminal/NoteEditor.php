<?php

namespace App\Console\Terminal;

use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class NoteEditor
{
    public function __construct(private TaskBoard $board, private Renderer $renderer) {}

    public function edit(Task $task): string
    {
        $entries = $task->noteEntries();
        $index = 0;
        if (count($entries) > 1) {
            echo "\033[H\033[2J";
            foreach ($entries as $i => $entry) {
                echo $this->renderer->clean(($i + 1).'  '.$entry['title']), "\n";
            }
            $index = (int) $this->renderer->ask('Note number') - 1;
            if (! isset($entries[$index])) {
                return '';
            }
        }

        return $this->editText($entries[$index]['body'] ?? '', fn (string $body) => $this->board->saveNote($task, $index, $body));
    }

    public function editText(string $original, callable $save): string
    {
        $file = tempnam(sys_get_temp_dir(), 'todo-');
        if (! $file || file_put_contents($file, $original) === false) {
            throw new RuntimeException('Cannot prepare note.');
        }
        try {
            echo "\033[?25h";
            $vim = proc_open(['vim', '-N', '-u', 'NONE', '-i', 'NONE', '-n', '--', $file], [STDIN, STDOUT, STDERR], $pipes);
            if (! $vim || proc_close($vim) !== 0) {
                return 'Edit cancelled.';
            }
            $body = file_get_contents($file);
            if ($body !== false && $body !== $original) {
                try {
                    $save(preg_replace('/\n$/', '', $body));
                } catch (RuntimeException|ValidationException $error) {
                    $reason = match (true) {
                        $error instanceof TaskChangedException => 'Task changed',
                        $error instanceof TaskUnavailableException => 'Task or note unavailable',
                        $error instanceof ValidationException => 'Invalid note',
                        default => 'Save failed',
                    };
                    $message = "Draft: $file · $reason";
                    $file = null;

                    return $message;
                }

                return 'Note saved.';
            }

            return '';
        } finally {
            if ($file !== null) {
                unlink($file);
            }
        }
    }
}
