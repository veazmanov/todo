#!/usr/bin/env bash
# Run once as elgersmav on Hetzner, after reviewing the permissions below.
set -euo pipefail
cd /var/www/todo.vjbe.net
db=database/database.sqlite
group=todo-vjbe
[[ $(id -un) == elgersmav && -d database && -f $db ]]
for path in database "$db"; do
    [[ ! -L "$path" && $(stat -c %U "$path") == www-data ]]
    case "$(stat -c %G "$path")" in
        www-data|todo-vjbe) ;;
        *) echo "Unexpected group on $path" >&2; exit 1 ;;
    esac
done
if compgen -G "$db-*" >/dev/null; then
    echo "SQLite sidecar files present. Stop here and inspect them. Do not delete them." >&2
    exit 1
fi

if getent group "$group" >/dev/null; then
    members=$(getent group "$group" | cut -d: -f4)
    for member in ${members//,/ }; do
        [[ $member == www-data || $member == elgersmav ]] || exit 1
    done
    gid=$(getent group "$group" | cut -d: -f3)
    if getent passwd | cut -d: -f4 | grep -Fx "$gid" >/dev/null; then
        echo "Group already used as a primary group." >&2
        exit 1
    fi
else
    sudo groupadd --system "$group"
fi
sudo usermod -aG "$group" elgersmav
sudo usermod -aG "$group" www-data

# Keep the web user as owner. Inherit the group for journals created by either process.
sudo chgrp "$group" database "$db"
sudo chmod 2775 database
sudo chmod 0660 "$db"

# Exercise both identities on disposable SQLite data. Never write trial rows to production.
probe=$(sudo -u www-data mktemp database/.terminal-check-XXXXXXXX)
trap 'sudo -u www-data unlink "$probe"' EXIT
sudo -u www-data chmod 0660 "$probe"
sudo -u www-data sqlite3 "$probe" 'CREATE TABLE check_access (value INTEGER);'
for login in elgersmav www-data; do
    sudo -u "$login" test -w "$db"
    sudo -u "$login" sqlite3 "$probe" 'INSERT INTO check_access VALUES (1);'
done
[[ $(sudo -u www-data sqlite3 "$probe" 'SELECT count(*) FROM check_access;') == 2 ]]
echo "Both users passed. Reconnect SSH to pick up group membership."
