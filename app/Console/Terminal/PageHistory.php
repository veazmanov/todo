<?php

namespace App\Console\Terminal;

use Closure;

final class PageHistory
{
    private array $past = [];

    private array $future = [];

    public function visit(array $current): void
    {
        $this->past[] = $current;
        if (count($this->past) > 100) {
            array_shift($this->past);
        }
        $this->branch();
    }

    public function branch(): void
    {
        $this->future = [];
    }

    public function back(array $current): ?array
    {
        if (! $this->past) {
            return null;
        }
        $this->future[] = $current;

        return array_pop($this->past);
    }

    public function forward(array $current): ?array
    {
        if (! is_array(end($this->future))) {
            return null;
        }
        $this->past[] = $current;

        return array_pop($this->future);
    }

    // Nested screens already have a caller to return to. Only store how to reopen them.
    public function remember(Closure $reopen): void
    {
        $this->future[] = $reopen;
    }

    public function reopen(): bool
    {
        if (! end($this->future) instanceof Closure) {
            return false;
        }
        $open = array_pop($this->future);
        $open();

        return true;
    }
}
