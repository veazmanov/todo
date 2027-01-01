<?php

namespace App\Console\Terminal;

final class ShortcutGuide
{
    public static function pages(array $context): array
    {
        $navigation = [
            'gr' => 'Open reminders',
            'R' => 'Refresh the current list',
            'ga' => 'AI entry',
            'gg/G' => 'First / last row',
            'Ctrl+D/U' => 'Ten rows down / up',
            'j/k ↑↓' => 'Select or scroll',
            '[ ]' => 'Jump ten rows in lists, reminders and search',
            ':' => 'Find and run a command',
            '?' => 'Show this guide',
        ];
        if (isset($context[KeyBindings::GLOBAL_SEARCH])) {
            $context[isset($context['/']) ? ': Search' : '/'] = $context[KeyBindings::GLOBAL_SEARCH];
            unset($context[KeyBindings::GLOBAL_SEARCH]);
        }
        $tasks = KeyBindings::commands(false, false, true, planning: true);
        $ideas = KeyBindings::commands(true, false, true);
        $common = KeyBindings::commands(false, false, false);

        return [
            'This view' => $navigation + $context + ['Ctrl+C' => 'Quit from the board'],
            'Navigation' => [
                'Ctrl+O' => 'Back one page',
                'Ctrl+I' => 'Forward one page (Tab)',
                'gt' => 'Today', 'gi' => 'Inbox', 'gw' => 'This Week', 'gp' => 'Projects',
                'gs' => 'Someday', 'gd' => 'Ideas', 'gr' => 'Reminders', 'ga' => 'AI entry',
                'gf' => 'Find a project', 'gg/G' => 'First / last row', 'R' => 'Refresh', 'q' => 'Quit from the board',
                'Tab ] →' => 'Next help page', 'Shift+Tab [ ←' => 'Previous help page',
                'Enter Esc' => 'Close help. q or ? also works.',
            ],
            'Tasks' => [
                'Enter' => 'Inspect the selected task',
                'o' => 'Add a task. Enter continues, Esc finishes.',
                'yy' => 'Copy title and notes',
                'p/P' => 'Paste below / above, in any task list · u undoes',
                'dd' => 'Dismiss the selected task',
                'i/a' => 'Edit title from start / end. I and A also work.',
                'cc' => 'Replace title',
                's' => 'Open the schedule menu',
                'J/K' => 'Reorder within a planning section',
                'u' => 'Undo one inline edit, reorder, completion or dismissal',
                'si' => 'Inbox, or unplanned in its project',
            ] + array_diff_key($tasks, $common) + ['o/O' => 'Insert below / above in planning lists'],
            'Subtasks' => [
                'Enter' => 'Open a task, then Enter on a child to go deeper',
                'j/k ↑↓' => 'Select a child or scroll notes',
                'o/O' => 'Insert below / above',
                'i/a' => 'Edit from start / append',
                'cc' => 'Replace title',
                'x' => 'Complete or reopen child',
                'J/K' => 'Move down / up',
                'dd' => 'Dismiss child and descendants',
                'u' => 'Undo edits in this inspector',
                'n' => 'Edit the open task’s notes',
                'Ctrl+O/I' => 'Back / forward',
                'q Esc' => 'Back one level',
            ],
            'Typing' => [
                'o/O' => 'Start entering tasks below / above',
                'i/a' => 'Edit at start / end. I and A also work.',
                'cc' => 'Replace the title',
                'Enter' => 'Save line and start another',
                'Esc' => 'Save line and finish. Blank lines are skipped.',
                'Ctrl+C/D' => 'Discard current line and finish',
                '← / →' => 'Move cursor. Ctrl+B/F also work.',
                'Home/End' => 'Start / end. Ctrl+A/E also work.',
                'Ctrl+U' => 'Erase text before cursor',
                '⌫ / Del' => 'Delete previous / next character',
            ],
            'Projects' => [
                'gp' => 'Browse open projects',
                'z' => 'Archive or restore selected project',
                'Z' => 'Switch active / archived projects',
                'a' => 'Create and open a project from Projects',
                'o' => 'Add tasks inside a project in urgency order',
                'Enter' => 'Open selected project',
                'gf' => 'Find a project',
                'l' => 'Link task or idea. Choose No project to unlink.',
                'Type' => 'Filter by name. Create is the last option for a new name.',
                'Tab ↑↓' => 'Select a match',
                'Enter ↵' => 'Choose highlighted option',
                'Esc' => 'Cancel picker',
            ],
            'Ideas' => ['gd' => 'Open Ideas', 'a' => 'Add an idea', 'Enter' => 'Edit notes', 'Z' => 'Switch active / archived', 'z' => 'Archive / restore'] + array_diff_key($ideas, $common),
            'Reminders' => [
                'gr' => 'Open all reminders by date',
                'j/k ↑↓' => 'Select a reminder',
                'Enter' => 'Inspect the selected task',
                'n' => 'Edit notes in Vim',
                'ga' => 'Create or reschedule with AI',
                's' => 'Reschedule to tomorrow or YYYY-MM-DD',
                'R' => 'Refresh reminders',
                'q Esc' => 'Return to the board',
            ],
            'Search' => [
                '/' => 'Search tasks, projects and ideas. In Ideas, filter ideas only.',
                ': Search' => 'Choose global search from Ideas',
                'j/k ↑↓' => 'Select a result',
                'Enter' => 'Inspect a result',
                'R' => 'Refresh results',
                'q Esc' => 'Return to previous view',
                ':' => 'Open command palette. Type part of a command name.',
                'Tab ↑↓' => 'Pick a command, Enter runs it, Esc cancels.',
            ],
            'Notes' => [
                'n' => 'Edit notes for the open task or selected item',
                'Number' => 'Choose a note if several exist',
                'i' => 'Start typing in Vim',
                'Esc' => 'Leave Vim insert mode',
                ':wq' => 'Save and return with Enter',
                ':q!' => 'Discard and return with Enter',
            ],
            'AI entry' => [
                'ga' => 'Open from the board or Reminders',
                'Type' => 'Ask to add, remind, reschedule, search or list. Each prompt goes to Hetzner.',
                'Example' => 'Remind me in two days to check logs',
                'Change' => 'Move reminder #42 to 3 January 2027',
                'Date' => 'YYYY-MM-DD if asked. Email starts at 09:00 Amsterdam time.',
                'y / yes' => 'Confirm the preview with Enter',
                'Enter' => 'Decline at Save or return at a blank request prompt',
                'q' => 'Quit at the request prompt',
            ],
        ];
    }
}
