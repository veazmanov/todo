<?php

namespace App\Console\Terminal;

use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Prompts\Terminal;
use RuntimeException;

class AgentSession
{
    public function run(TaskShell $shell, bool $embedded = false): void
    {
        if ($embedded) {
            echo "\033[H\033[2J\033[?25h";
            $frame = new TerminalFrame(max(4, (new Terminal)->cols() - 4));
            echo '  '.$frame->heading('AI entry')."\n  ".$frame->rule()."\n";
        }
        $token = $this->token();
        if (! $token) {
            return;
        }

        echo $embedded
            ? "  Hetzner Inference · Follow-up answers are remembered · Blank or q to return\n\n"
            : "Hetzner Inference · Follow-up answers are remembered until a request is complete. Type quit to exit.\n";
        $agent = new TaskAgent;
        while (true) {
            echo $embedded ? '  › ' : '>> ';
            $line = fgets(STDIN);
            if ($line === false) {
                return;
            }
            $input = trim($line);
            if (($embedded && $input === '') || in_array($input, ['quit', 'exit', 'q'], true)) {
                return;
            }
            if ($input === '') {
                continue;
            }
            if (mb_strlen($input) > 4000) {
                echo "Please shorten the request.\n";

                continue;
            }
            try {
                $proposal = $agent->propose($token, $input);
                $lines = $agent->respond($shell, $proposal, function ($preview) {
                    echo TaskShell::clean($preview)."\nSave? [y/N] ";

                    return in_array(strtolower(trim((string) fgets(STDIN))), ['y', 'yes'], true);
                }, function ($label) {
                    echo TaskShell::clean($label)."\nNew date (YYYY-MM-DD, blank cancels) › ";

                    return (string) fgets(STDIN);
                });
                foreach ($lines as $line) {
                    echo TaskShell::clean($line)."\n";
                }
            } catch (TaskChangedException|TaskUnavailableException|InvalidArgumentException|ValidationException $error) {
                echo TaskShell::clean($error->getMessage())."\n";
            } catch (RuntimeException $error) {
                if ($error::class !== RuntimeException::class) {
                    throw $error;
                }
                echo $error->getMessage()."\n";
            }
        }
    }

    public function token(): ?string
    {
        if ($token = config('todo.inference_token')) {
            return $token;
        }
        $directory = posix_getpwuid(posix_geteuid())['dir'].'/.config/todo';
        $path = $directory.'/inference-token';
        if (is_file($path)) {
            return trim(file_get_contents($path));
        }
        echo 'Hetzner Inference Token (hidden, saved under ~/.config/todo on this host, blank cancels): ';
        $terminal = new Terminal;
        try {
            $terminal->setTty('-echo -isig');
            $token = trim((string) fgets(STDIN));
        } finally {
            $terminal->restoreTty();
            echo "\n";
        }
        if ($token === '' || preg_match('/[[:cntrl:] ]/', $token)) {
            return null;
        }
        $mask = umask(0077);
        try {
            if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
                throw new RuntimeException('Cannot create token directory.');
            }
            $file = fopen($path, 'x');
            if (! $file || fwrite($file, $token) !== strlen($token)) {
                throw new RuntimeException('Cannot save token.');
            }
            fclose($file);
        } finally {
            umask($mask);
        }

        return $token;
    }
}
