<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** @return array<string, list<string>> */
    protected function noteAndLinkRules(): array
    {
        return [
            'url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'note_entries' => ['array', 'list', 'max:100'],
            'note_entries.*' => ['array:title,body'],
            'note_entries.*.title' => ['required', 'string', 'max:255'],
            'note_entries.*.body' => ['nullable', 'string', 'max:20000'],
        ];
    }
}
