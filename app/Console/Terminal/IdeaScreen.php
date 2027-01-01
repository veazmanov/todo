<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use Illuminate\Support\Collection;

class IdeaScreen
{
    private bool $archive = false;

    private string $search = '';

    public function __construct(private IdeaBoard $board, private Renderer $renderer, private NoteEditor $editor, private ProjectPicker $picker) {}

    public function filter(): string
    {
        return $this->search;
    }

    public function archived(): bool
    {
        return $this->archive;
    }

    public function rows(): Collection
    {
        return $this->board->rows($this->archive, $this->search);
    }

    public function render(Collection $rows, int $cursor, string $message): string
    {
        $title = $this->archive ? 'Ideas · Archive' : 'Ideas';
        if ($this->search !== '') {
            $title .= ' / '.$this->search;
        }

        $actions = $this->archive ? ['Z' => 'Active'] : ['a' => 'Add idea'];
        if ($rows->isNotEmpty()) {
            $actions += [KeyBindings::TAGS => 'Tags', 'l' => 'Link'];
        }
        $actions += [KeyBindings::GO => 'Go to', KeyBindings::AGENT => 'AI', KeyBindings::REMINDERS => 'Reminders', '?' => 'Help', 'q' => 'Quit'];

        return $this->renderer->screen($title, $rows, $cursor, $message, $actions,
            $this->search !== '' ? 'No matches' : ($this->archive ? 'No archived ideas' : 'No ideas yet'),
            function (Idea $idea) {
                $label = $idea->title;
                if ($idea->project) {
                    $label .= ' · '.$idea->project->name;
                }
                if ($idea->tags) {
                    $label .= '  #'.implode(' #', $idea->tags);
                }
                if ($idea->notes) {
                    $label .= '  — '.$idea->notes;
                }

                return $label;
            }, section: 'ideas');
    }

    public function handle(string $key, ?Idea $idea, int &$cursor): string
    {
        if ($key === KeyBindings::SEARCH) {
            $this->search = $this->renderer->ask('Search ideas', 'blank clears');
            $cursor = 0;
        } elseif ($key === KeyBindings::ARCHIVES) {
            $this->archive = ! $this->archive;
            $this->search = '';
            $cursor = 0;
        } elseif ($key === KeyBindings::ADD && ! $this->archive) {
            $title = $this->renderer->ask('New idea');
            if ($title !== '') {
                $this->board->add($title);
                $this->search = '';
                $cursor = 0;

                return 'Added '.$title;
            }
        } elseif ($idea) {
            return $this->edit($key, $idea);
        }

        return '';
    }

    private function edit(string $key, Idea $idea): string
    {
        if ($key === KeyBindings::RENAME) {
            $title = $this->renderer->ask('New title');
            if ($title !== '') {
                $this->board->edit($idea, ['title' => $title]);
            }
        } elseif (in_array($key, [KeyBindings::NOTES, KeyBindings::OPEN], true)) {
            return $this->editor->editText($idea->notes ?? '', fn ($body) => $this->board->edit($idea, ['notes' => $body]));
        } elseif ($key === KeyBindings::TAGS) {
            $tags = $this->renderer->ask('Tags, comma separated (- clears)');
            if ($tags !== '') {
                $this->board->edit($idea, ['tags' => $tags === '-' ? [] : array_map('trim', explode(',', $tags))]);
            }
        } elseif ($key === KeyBindings::LINK) {
            return $this->picker->choose($idea, $this->board->projects(), $this->board->link(...));
        } elseif ($key === KeyBindings::ARCHIVE) {
            $this->board->archive($idea);

            return $this->archive ? 'Idea restored.' : 'Idea archived.';
        } elseif (! $this->archive && in_array($key, [KeyBindings::TO_TASK, KeyBindings::TO_PROJECT], true)) {
            $asProject = $key === KeyBindings::TO_PROJECT;
            $target = $asProject ? 'project' : 'task in '.($idea->project?->name ?? 'Inbox');
            if ($this->renderer->ask($this->renderer->clean("Create $target and archive idea?"), 'y confirms') === 'y') {
                $this->board->promote($idea, $asProject);

                return $asProject ? 'Project created.' : 'Task created.';
            }
        }

        return '';
    }
}
