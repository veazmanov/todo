#!/usr/bin/env bash
# Run as www-data from the production checkout.
set -euo pipefail
export LC_ALL=C
[[ $(id -un) == www-data && $PWD == /var/www/todo.vjbe.net ]] || exit 1
entry="* * * * * cd $PWD && /usr/bin/php artisan schedule:run --quiet >> storage/logs/scheduler.log 2>&1"
has_scheduler() {
    awk -v app="$PWD" '!/^[[:space:]]*#/ && index($0, app) && /artisan schedule:(run|work)/ {found=1} END {exit !found}'
}

if ! current=$(crontab -l 2>&1); then
    if [[ $current != "no crontab for www-data" ]]; then
        echo "Could not read the crontab, leaving it untouched." >&2
        exit 1
    fi
    current=
fi

if ! has_scheduler <<< "$current"; then
    printf '%s\n%s\n' "$current" "$entry" | crontab -
fi
crontab -l | has_scheduler
echo "Verified To-Do scheduler in www-data crontab."
