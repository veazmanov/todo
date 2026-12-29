<?php

namespace App\Console\Terminal;

use App\Models\Task;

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
        $message = VimEditor::edit($original, $save);

        return $message === 'Saved.' ? 'Note saved.' : $message;
    }
}
