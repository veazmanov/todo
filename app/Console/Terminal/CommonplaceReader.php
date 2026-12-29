<?php

namespace App\Console\Terminal;

use App\Models\CommonplaceEntry;
use Illuminate\Validation\ValidationException;
use Laravel\Prompts\Terminal;

class CommonplaceReader
{
    private Renderer $renderer;

    public function __construct(private CommonplaceBook $book, private Terminal $terminal)
    {
        $this->renderer = new Renderer($terminal);
    }

    public static function passage(CommonplaceEntry $entry): string
    {
        $date = $entry->created_at->setTimezone(CommonplaceBook::TIMEZONE)->format('j M Y');
        $tags = $entry->tags ? '   #'.implode(' #', $entry->tags) : '';
        $credit = implode(' · ', array_filter([$entry->author, $entry->source]));
        $parts = ["$date   ".ucfirst($entry->kind).$tags, $entry->body];
        if ($credit !== '') {
            $parts[] = '— '.$credit;
        }
        if ($entry->commentary) {
            $parts[] = 'Commentary'."\n".$entry->commentary;
        }

        return preg_replace('/(?!\n)\p{Cc}/u', ' ', implode("\n\n", $parts)) ?? '';
    }

    public function browse(string $mode): void
    {
        $query = $message = '';
        $entries = $this->book->entries();
        $cursor = $entries->isEmpty() ? 0 : random_int(0, $entries->count() - 1);
        $offset = 0;
        $pending = match ($mode) {
            'quote' => 'Q',
            'excerpt' => 'E',
            default => null,
        };

        while (true) {
            $count = $entries->count();
            $cursor = max(0, min($cursor, $count - 1));
            $entry = $entries->get($cursor);
            $this->draw($entry, $cursor, $count, $query, $offset, $message);
            $key = $pending ?? $this->key();
            $pending = null;
            $message = '';
            if ($key === 'q') {
                return;
            }
            if ($key === ' ' || $key === 'b') {
                $offset += ($key === ' ' ? 1 : -1) * max(1, $this->terminal->lines() - 8);

                continue;
            }
            $offset = 0;
            if ($key === 'j' || $key === 'k') {
                $cursor += $key === 'j' ? 1 : -1;

                continue;
            }
            if ($key === 'r') {
                $cursor = $count > 1 ? ($cursor + random_int(1, $count - 1)) % $count : 0;

                continue;
            }

            try {
                if ($key === '/') {
                    $query = $this->renderer->ask('Search', 'blank clears');
                    $cursor = 0;
                } elseif (in_array($key, ['a', 'Q', 'E'], true)) {
                    $message = $this->capture($key);
                    if ($message === 'Saved.') {
                        $query = '';
                        $cursor = 0;
                    }
                } elseif ($entry && in_array($key, ['e', 'n'], true)) {
                    $field = $key === 'e' ? 'body' : 'commentary';
                    $message = VimEditor::edit($entry->$field ?? '', fn ($value) => $this->book->save([$field => $value], $entry));
                } elseif ($entry && $key === 'g') {
                    $tags = $this->renderer->ask('Comma-separated tags (- clears)');
                    if ($tags !== '') {
                        $this->book->save(['tags' => $tags === '-' ? [] : array_map('trim', explode(',', $tags))], $entry);
                    }
                } elseif ($entry && $key === 's') {
                    $this->book->save($this->citation(), $entry);
                } else {
                    continue;
                }
            } catch (ValidationException $error) {
                $message = $error->getMessage();
            }
            $entries = $this->book->entries($query);
        }
    }

    private function capture(string $key): string
    {
        $kind = ['a' => 'thought', 'Q' => 'quotation', 'E' => 'excerpt'][$key];
        $body = $this->renderer->ask(ucfirst($kind).' (type . for Vim)');
        if ($body === '') {
            return '';
        }
        $fields = ['kind' => $kind];
        if ($key !== 'a') {
            $fields += $this->citation();
        }
        if ($body === '.') {
            return VimEditor::edit('', fn ($text) => $this->book->save($fields + ['body' => $text]));
        }
        $this->book->save($fields + ['body' => $body]);

        return 'Saved.';
    }

    private function citation(): array
    {
        $fields = [];
        foreach (['author' => 'Author', 'source' => 'Source and page'] as $field => $label) {
            $value = $this->renderer->ask($label, 'optional, - clears');
            if ($value !== '') {
                $fields[$field] = $value === '-' ? null : $value;
            }
        }

        return $fields;
    }

    private function key(): string
    {
        $this->terminal->setTty('-icanon -echo -isig -ixon min 1 time 0');
        try {
            return KeyBindings::normalize(fgetc(STDIN));
        } finally {
            $this->terminal->restoreTty();
        }
    }

    private function draw(?CommonplaceEntry $entry, int $cursor, int $count, string $query, int &$offset, string $message): void
    {
        $this->terminal->initDimensions();
        $width = max(4, min(76, $this->terminal->cols() - 5));
        $height = max(1, $this->terminal->lines() - 8);
        $text = $entry ? self::passage($entry) : ($query === '' ? 'Press a to capture your first thought.' : 'No matches. Press / to change your search.');
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            while (mb_strwidth($paragraph) > $width) {
                $line = mb_strimwidth($paragraph, 0, $width);
                $break = mb_strrpos($line, ' ') ?: mb_strlen($line);
                $lines[] = mb_substr($paragraph, 0, $break);
                $paragraph = ltrim(mb_substr($paragraph, $break));
            }
            $lines[] = $paragraph;
        }
        $offset = max(0, min($offset, count($lines) - $height));
        $position = $count ? $cursor + 1 : 0;
        $title = "  COMMONPLACE    $position/$count".($query === '' ? '' : '    / '.$query);
        $page = array_slice($lines, $offset, $height);
        $status = count($lines) > $height ? 'Space/b Page   ' : '';
        echo "\033[?25l\033[H\033[2J\033[1;36m", $this->renderer->clean($title), "\033[0m\n\n";
        foreach (array_pad($page, $height, '') as $line) {
            echo $this->renderer->clean('  '.$line), "\n";
        }
        echo "\n", $this->renderer->clean('  j/k Browse   r Random   / Search   '.$status.'q Quit'), "\n",
        $this->renderer->clean('  a Thought   Q Quote   E Excerpt   e Edit   s Source   n Commentary   g Tags'), "\n",
        $this->renderer->clean('  '.$message);
    }
}
