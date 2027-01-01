# To-Do

A minimal, list-based to-do app. No due dates — just lists in a sidebar
and tasks inside them, magic-link auth, own SQLite database, deployed
at todo.vjbe.net alongside (but entirely separate from) Penny Post.

## Local setup

See the "Laravel commands to run" section below for the full sequence
from a fresh clone, including how these generated files fit into a new
`laravel new` skeleton.

## Seed local database

```sh
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoDataSeeder
```

## Run tests

```sh
composer test
```

If you hit `Allowed memory size of 134217728 bytes exhausted`, that's PHP's
CLI `memory_limit` (128M default in some installs, including Herd Lite),
not a bug in the tests. Fix permanently in `php --ini`'s "Loaded
Configuration File" — set `memory_limit = 512M` — rather than passing
`-d memory_limit=-1` each time, since `artisan test` shells out to a
fresh `pest` process that won't inherit a one-off CLI flag anyway.

## Run locally

```sh
php artisan serve
```

## To deploy

Deployed to the same Hetzner VPS as Penny Post, but as its own app with
its own SQLite database — the two never share a database connection or
file. Only Victor Elgersma can deploy this app (SSH keys).

Run `npm run build` for frontend changes and commit the generated files in
`public/build`. Push to `main` before deploying. Verify the SSH host key
through the VPS console and confirm `ssh hetzner` works as `elgersmav`.

From your local checkout run:

```sh
./deploy.sh
```

The script fast-forwards a clean server checkout to the fetched main branch,
installs locked production dependencies, and runs migrations as `www-data`.
It verifies cron and asks for sudo before updating files. It also checks the
www-data crontab and adds the Laravel scheduler if missing. If a step fails after the Git
update, fix the error and rerun the script. It does not roll back automatically.

Caddy config lives in `deploy/Caddyfile.todo.vjbe.net` — add that block
to the server's main Caddyfile once, then `sudo systemctl reload caddy`.

## Task reminders

Dates use Europe/Amsterdam. Press `r` in the TUI to see Reminders.
Visibility on page load does not require a worker. For optional email, set
APP_URL to the public site URL and configure SMTP. The deployment script
installs a per-minute schedule:run entry for this checkout in the www-data
crontab. Check storage/logs/scheduler.log for its output. Avoid running a
second scheduler for this site through another account or system service.

The scheduler checks every five minutes and catches up on unsent reminders
after 09:00. For local testing use MAIL_MAILER=log and php artisan schedule:work.

## Remote terminal

Run `php artisan todo` in an interactive Unix terminal with PHP POSIX, stty and Vim.
Set `TODO_SSH_LOGIN` to the effective Unix account and `TODO_USER_ID` to its numeric
Laravel user ID in the server's .env. Missing or unmatched configuration denies access.
Refresh cached configuration if enabled. This mapping is for a trusted operator.
Anyone with SQLite write access can bypass application controls and access every account.

### One-time Hetzner setup

1. Deploy the command and launcher. Check the user ID against the intended account.
2. As elgersmav, in /var/www/todo.vjbe.net, run
   `sudo -u www-data php artisan backup:database --label=terminal`.
   Inspect `stat -c '%U:%G %a %n' database database/database.sqlite` and record original permissions.
3. Review and run `bash deploy/terminal-access.sh`. This requires sudo once during setup.
   The script creates the todo-vjbe group for www-data and elgersmav. Only database/
   and database/database.sqlite change group and mode. The directory needs write
   access for SQLite journals. Setgid makes new entries inherit the group.
   The script tests writes as both identities on a temporary database.
4. Start a fresh SSH login and check `id` and `bin/todo-remote`. Existing SSH
   multiplexers or tmux sessions may retain old group membership. Check the web
   app too. Recheck permissions after restoring or replacing the SQLite file.

To undo the setup, close terminal sessions and remove the two .env settings.
For the original Hetzner ownership and modes verified on 2026-12-29, run
`sudo chgrp www-data database database/database.sqlite`,
`sudo chmod 00755 database` and `sudo chmod 0644 database/database.sqlite`.
Remove the new memberships with `sudo gpasswd -d elgersmav todo-vjbe` and
`sudo gpasswd -d www-data todo-vjbe`. Only remove the group if unused.

### Use

Copy bin/todo-remote to a directory on PATH on the Mac or Fedora host with
a working `ssh hetzner` alias. On the application server the launcher runs
directly. The launcher sends log output to stderr. No local database is needed.

Each highlighted key is case-sensitive. Press `?` for the current shortcuts,
Tab or right arrow for the next topic, Shift+Tab or left arrow for the previous
topic, and `j/k` to scroll. Press `q` or Escape to close help.
Go to another page with `g` and its letter: `gt` Today, `gi` Inbox, `gw` This Week,
`gp` Projects, `gs` Someday, `gd` Ideas, `gr` Reminders, `ga` AI entry and `gf` to
find a project. `R` refreshes. The tab bar shows the letter to press after `g`.
Press `s` for scheduling options. Subtasks move with their parent.

Press `l` on a task to link it to a project. Type part of its name,
then Enter to link the first match. Tab cycles through matches. Escape cancels. Choose No project to unlink. Scheduled tasks keep their
plan. Linking from Inbox files the task in its project. Unlinking an unplanned
task returns it to Inbox. Subtasks follow their parent.

Use j/k to navigate, Enter to open
a project, o to add tasks, n to edit a note in remote Vim, x to complete,
dd to dismiss, R to refresh and q to exit. Dismissed tasks stay out of Done
and are purged after 30 days. Dismissal asks for confirmation for tasks with
subtasks. Press u once to undo the most recent inline insert, rename, reorder, completion or dismissal in this
terminal session, even from an empty task list. Closing the TUI ends undo history. The task list refreshes
after writes and view changes. Use :wq to save or :q! to cancel. A failed
note save leaves a private temporary draft on the server for recovery.

### Ideas (terminal only)

Press `gd` to open Ideas. Ideas are private and separate from tasks. They do
not affect planning lists, reminders or completion counts.

- `a` captures a title. Use `e` to rename and `n` or Enter to edit notes in Vim.
- `t` replaces comma-separated tags. Enter `-` to remove them.
- `/` searches titles, notes, tags and project names. Submit an empty search to clear it.
- `l` opens the project picker. Use `j` and `k` to select, Enter to link or
  `q` to cancel. Choose No project to unlink.
- `z` archives the selected idea. Press `Z` to browse the archive, where
  `z` restores the selection. Press `Z` again to return.
- `T` creates a task in the linked project or Inbox. `P` creates a new
  standard project. Confirm with `y` to copy the notes and archive the idea.
  Tasks also inherit the tags. The archived idea remains available for reference.

### Commonplace book

Run `cpb` (the `bin/cpb` launcher) for a separate reader that opens on a
random entry. It uses the same SSH account mapping and SQLite database as
`todo`, with its own user-scoped `commonplace_entries` table. Run the
migration before launching. The server command is `php artisan cpb`.

Press `a` and type a thought, then press Enter. No title is required.
Use `Q` for a quotation or `E` for an excerpt, with optional author and
source/page. At the text prompt, enter a single period to compose in Vim.

Browse with `j/k`, page through long entries with Space or `b`, and press
`r` for a random entry. Use `/` to search or submit an empty query to
clear the filter. Edit with `e`, update attribution with `s`, add commentary
with `n` or replace tags with `g`. Press `q` to quit.

```sh
cpb add "A thought worth keeping"
cpb quote
cpb excerpt
cpb search attention
cpb random
cpb today
```

The launcher also accepts piped text with `cpb add`. Use the interactive
prompt for text you prefer to keep out of shell history. Dates use Europe/Amsterdam.

## Terminal shortcuts

Use Ctrl+O to go back and Ctrl+I (Tab) to go forward through lists, projects,
search results, reminders and inspectors. Opening a new page clears forward
history. Tab still cycles choices in pickers and help topics in the guide.

With `todo` pointing to `bin/todo-remote`, run `todo` to open the interactive board.
Task lists use Vim keys. `gg` and `G` jump to the first and last row, and Ctrl+D
and Ctrl+U move ten rows. `i` edits a title from the start, `a` from the end and
`cc` replaces it. `dd` dismisses a task and `u` undoes.

In Inbox, Today, This Week and Someday, use `j/k` to select and `J/K` to move
the selected task down or up within its section. Use `o/O` to insert below or
above. Enter saves and continues on
a new line. Escape saves and exits. Ctrl+C cancels the current line.

Use [ and ] to jump ten rows too, in board lists, reminders and search results.
Press `yy` to copy a task's title and notes, then `p` or `P` to paste it below or
above the cursor in any task list. Projects keep their urgency order. The copy
starts open without reminders or subtasks. Press `u` to undo.
In Reminders, press `s` and type `t` for tomorrow or a date in YYYY-MM-DD format.
A blank answer cancels.

Press Enter to inspect a task. Its project appears beside its title as `#Project`.
Press `n` to edit the open task’s notes in Vim. To edit a child’s notes, open
that child with Enter first. Save with `:wq` or discard with `:q!`.

In the inspector, use `j/k` or the arrows to select a subtask. Press `o` to
insert below, `O` above, `i` to edit at the start, or `a` to append. Enter saves
each nonblank line immediately and opens the next. Escape saves the current
nonblank line and returns to normal mode. Ctrl+C cancels the current line.
Use `cc` to replace a subtask's title. Inside a project, `o` adds tasks in project urgency order.

Use `x` to complete or reopen, `J/K` to move down or up, `dd` to dismiss and
`u` to undo subtask edits in the current inspector session. Vim has its own
undo for notes. Press `?` for help or `q` to go back one level. Completing all
subtasks leaves the parent open until you complete it yourself.

Use `/` to search and `:` for the command palette.

```sh
todo project "Gift Ideas"
todo add "Write introduction" +Essays @week
todo --maybe "Read another chapter"
todo maybe
todo today
todo inbox
todo projects
todo search "introduction"
todo 42 done
todo reminders
todo due
todo agenda
todo morning
todo agent
```

Press gp then a to create and open a project. Press gf to go to a project.
Type a name and press Enter to open the first match. If there is no exact match,
the final option creates the project. Tab cycles through options and Esc cancels.
Press `l` on a task or idea and start typing to select or create a project.
Choose No project to unlink. Changing a task’s project keeps its schedule.

Press `s` on a task to see scheduling options, then press a second key.
Use `st` for Today, `sw` for This Week, `sm` for Maybe (if time permits today),
`ss` for Someday, and `si` to remove scheduling (Inbox or the linked project).
Escape cancels. Use `gs` to browse Someday. Press `?` for contextual help.

Agenda combines today's appointments from the local `~/.local/bin/dav` with remote tasks.
Morning adds due reminders and a random commonplace entry. Calendar data stays local.

Use `todo reminders` for all open reminders, `todo due` for today and overdue, or
`todo scheduled` for future reminders only. Press `r` in the TUI for open reminders grouped by date. Use `j/k` to select, `n` to open notes in Vim, Enter to inspect,
`R` to refresh and `q` to go back. Press `A` on the board or in Reminders to open
AI entry. Submit a blank line at the request prompt to return to the previous view.

In the agent, try `remind me in 2 days to check on the VPS logs`. Review the preview
and type y to save, Enter to cancel, or q at the next prompt to quit. Reminders use
calendar dates and require verified email. Delivery starts at 09:00 Amsterdam time.
Each prompt goes to Hetzner Inference and may incur usage charges. If the agent asks
a follow-up question, recent messages about that request are sent with your answer.
They are kept in memory only and forgotten once the request is understood.
If a reply is invalid, the app sends it back once with the reason, as a second request.
The app validates the JSON response and runs searches locally on the server.
It does not include your task database in the prompt.

The SSH user's token lives in `~/.config/todo/inference-token` (mode 600).
The agent prompts privately on first use if missing. Server configuration can
override the token with `HETZNER_INFERENCE_TOKEN` and the model with `TODO_AI_MODEL`.

To change an existing reminder, try `Move my flight reminder to 3 January 2027`.
The app searches open reminders locally. If several match, repeat the request
with the task ID, e.g. `Move reminder #42 to 3 January 2027`. If asked for an
exact date, use `YYYY-MM-DD`. Check the old and new dates and confirm with y.

### Project archive and naming

In Projects (`p`), press `z` to archive a project and `Z` to browse the archive.
Press `z` on an archived project to restore it. This shares the web app’s finished
status. Tasks, their schedules and links are retained.

Run `todo agent rename-projects` to send only project names that still need
kebab-case formatting to Hetzner. Archived projects are included. System lists
and names already in kebab-case are skipped. If none remain, no request is sent.
Use j/k to navigate, Space to select, e to edit and select, a to select all changes
or clear the selection, and Enter then y to rename. Quit with q without saving.
The review updates actual names and keeps IDs and links. Afterward use the new
names in shell commands such as `todo add "Draft" +gift-ideas`.
