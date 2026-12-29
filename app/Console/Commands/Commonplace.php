<?php

namespace App\Console\Commands;

use App\Console\Terminal\CommonplaceBook;
use App\Console\Terminal\CommonplaceReader;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Laravel\Prompts\Terminal;
use Symfony\Component\Console\Output\OutputInterface;

class Commonplace extends Command
{
    protected $signature = 'cpb {mode=open} {text?}';

    protected $description = 'Read a random passage or capture a thought in your commonplace book';

    public function handle(): int
    {
        if (! ($user = User::forTerminal())) {
            $this->error('Set TODO_SSH_LOGIN and TODO_USER_ID for this login.');

            return self::FAILURE;
        }
        $book = new CommonplaceBook($user);
        $mode = $this->argument('mode');
        $text = '';
        if (in_array($mode, ['add', 'search'], true)) {
            $text = trim($this->argument('text') ?? (stream_isatty(STDIN) ? '' : stream_get_contents(STDIN)));
            if ($text === '') {
                $this->error('Provide text as an argument or on stdin.');

                return self::INVALID;
            }
        }

        if ($mode === 'add') {
            try {
                $book->save(['kind' => 'thought', 'body' => $text]);
            } catch (ValidationException $error) {
                $this->error($error->getMessage());

                return self::INVALID;
            }
            $this->info('Thought saved.');

            return self::SUCCESS;
        }

        if (in_array($mode, ['search', 'today', 'random'], true)) {
            $entries = $book->entries($text, $mode === 'today');
            if ($entries->isEmpty()) {
                $this->line('No entries found.');
            } else {
                foreach ($mode === 'random' ? [$entries->random()] : $entries as $entry) {
                    $this->output->writeln(CommonplaceReader::passage($entry)."\n", OutputInterface::OUTPUT_RAW);
                }
            }

            return self::SUCCESS;
        }

        if (! in_array($mode, ['open', 'quote', 'excerpt'], true) || ! stream_isatty(STDIN) || ! stream_isatty(STDOUT)) {
            $this->error('Use cpb in an interactive terminal or use add, search, today or random.');

            return self::INVALID;
        }

        $terminal = new Terminal;
        echo "\033[?1049h";
        try {
            (new CommonplaceReader($book, $terminal))->browse($mode);
        } finally {
            $terminal->restoreTty();
            echo "\033[?25h\033[?1049l";
        }

        return self::SUCCESS;
    }
}
