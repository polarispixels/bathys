#!/usr/bin/env bash
#
# Copies the nightly database dumps, and the book covers, from the server to
# this computer (ADR-0017).
# Runs on Ryan's PC, in WSL, once a day. Safe to run at any time: it only
# fetches dumps it does not have yet, and never deletes one.
#
# Its settings live outside the repository, in ~/.config/bathys/backups.env:
#
#   BATHYS_BACKUP_HOST=forge@bathys.polarispixels.com
#   BATHYS_BACKUP_DESTINATION=/mnt/<drive>/<folder>
#
# To move the backups to another drive, see docs/restore.md.

set -euo pipefail

settings="${BATHYS_BACKUP_SETTINGS:-$HOME/.config/bathys/backups.env}"
# shellcheck disable=SC1090
source "$settings"

host="${BATHYS_BACKUP_HOST:?is not set in $settings}"
destination="${BATHYS_BACKUP_DESTINATION:?is not set in $settings}"
storage="/home/forge/bathys.polarispixels.com/storage/app"

# Never create the folder here. When a drive is missing, /mnt/<drive> can be an
# empty folder on the Linux disk, and the backups would quietly land there.
if [ ! -d "$destination" ]; then
    echo "The backup folder $destination does not exist. Is the drive connected?" >&2
    exit 1
fi

fetch() {
    rsync --times --ignore-existing -e "ssh -o BatchMode=yes -o ConnectTimeout=20" "$@"
}

fetch "$host:$storage/backups/bathys-*.dump" "$destination/"

newest="$(find "$destination" -maxdepth 1 -name 'bathys-*.dump' | sort | tail -n 1)"
if [ -z "$newest" ]; then
    echo "There are still no dumps in $destination." >&2
    exit 1
fi

# Covers are files, not rows, so no dump holds them.
fetch --recursive "$host:$storage/public/covers/" "$destination/covers/"

# Tells tonight's backup that a copy left the server.
ssh -o BatchMode=yes -o ConnectTimeout=20 "$host" "touch $storage/backups/.collected"

echo "Newest backup on this computer: $(basename "$newest")"
