#!/usr/bin/env bash
set -euo pipefail

# Keep stdin attached so sudo can prompt on the server.
exec ssh -t -o StrictHostKeyChecking=yes hetzner '
    set -eu
    cd /var/www/todo.vjbe.net
    if [ "$(git branch --show-current)" != main ] || [ -n "$(git status --porcelain)" ]; then
        echo "Deployment stopped. Check the server branch and working tree." >&2
        exit 1
    fi

    git fetch origin main
    git merge-base --is-ancestor HEAD FETCH_HEAD || {
        echo "Deployment stopped. Server commits are missing from origin/main." >&2
        exit 1
    }
    systemctl is-active --quiet cron
    sudo -v
    backup() { sudo -u www-data php artisan backup:database --label=deploy; }
    # Back up before touching the code; the first deploy has to fetch the command.
    backed_up=
    if [ -f app/Console/Commands/BackupDatabase.php ]; then
        backup
        backed_up=1
    fi
    git merge --ff-only FETCH_HEAD
    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts
    sudo -u www-data php artisan package:discover
    [ -n "$backed_up" ] || backup
    sudo -u www-data php artisan migrate --force
    sudo -u www-data php artisan schedule:list
    sudo -u www-data bash deploy/scheduler.sh
    git log -1 --format="Deployed %h %s"
'
