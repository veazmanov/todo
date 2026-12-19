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

Dates use Europe/Amsterdam. Future tasks are available under Scheduled.
Visibility on page load does not require a worker. For optional email, set
APP_URL to the public site URL and configure SMTP. The deployment script
installs a per-minute schedule:run entry for this checkout in the www-data
crontab. Check storage/logs/scheduler.log for its output. Avoid running a
second scheduler for this site through another account or system service.

The scheduler checks every five minutes and catches up on unsent reminders
after 09:00. For local testing use MAIL_MAILER=log and php artisan schedule:work.
