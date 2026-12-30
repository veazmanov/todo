<?php

namespace App\Console\Terminal;

use Laravel\Prompts\Terminal;
use RuntimeException;

final class InferenceToken
{
    public static function get(): ?string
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
