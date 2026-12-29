<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use Closure;
use Illuminate\Support\Collection;

class IdeaScreen
{
    private bool $archive = false;

    private string $search = '';

    public function __construct(private IdeaBoard $board, private Renderer $renderer, private NoteEditor $editor, private Closure $readKey) {}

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

        return $this->renderer->screen($title, $rows, $cursor, $message, KeyBindings::ideaActions($this->archive),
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
            });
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
            $this->chooseProject($idea);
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

    private function chooseProject(Idea $idea): void
    {
        $options = $this->board->projects()->pluck('name', 'id')->prepend('No project', 0);
        $ids = $options->keys();
        $labels = $options->values();
        $cursor = (int) $ids->search($idea->project_id ?? 0);
        $footer = [KeyBindings::NEXT.'/'.KeyBindings::PREVIOUS.' Select   '.KeyBindings::OPEN.' Link   '.KeyBindings::QUIT.' Cancel'];
        while (true) {
            echo $this->renderer->screen('Link idea to project', $labels, $cursor, $idea->title, $footer, '', fn ($name) => $name);
            $key = ($this->readKey)();
            if ($key === KeyBindings::QUIT || $key === "\033") {
                return;
            }
            if ($key === KeyBindings::OPEN) {
                $this->board->link($idea, $ids[$cursor] ?: null);

                return;
            }
            if ($key === KeyBindings::NEXT || $key === KeyBindings::PREVIOUS) {
                $cursor = max(0, min($ids->count() - 1, $cursor + ($key === KeyBindings::NEXT ? 1 : -1)));
            }
        }
    }
}
