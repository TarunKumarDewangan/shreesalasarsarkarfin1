#!/usr/bin/env bash
# Put the CODE back to the version before the last update (or a version you name):
#   bash rollback.sh            -> the "code=..." before the last "DEPLOY done" in backend/storage/logs/deploy.log
#   bash rollback.sh 45f79cb    -> that version
# Data is NOT touched (no rows are deleted, no migration is undone). To put the DATA back too:
# Settings → Data → Restore → the restore point "Before update (code ...)" (it first saves the data as it is now).
set -euo pipefail
cd "$(dirname "$0")"
LOG=backend/storage/logs/deploy.log
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" | tee -a "$LOG"; }

target=${1:-}
if [ -z "$target" ]; then
  target=$(grep 'DEPLOY done' "$LOG" 2>/dev/null | tail -1 | sed -E 's/.*code=([0-9a-f]+) -> .*/\1/')
fi
if [ -z "$target" ] || ! git cat-file -e "$target^{commit}" 2>/dev/null; then
  echo "Which version? e.g. bash rollback.sh 45f79cb   (see: git log --oneline -10, or $LOG)"
  exit 1
fi

now=$(git rev-parse --short HEAD)
log "ROLLBACK start code=$now -> $target"
(cd backend && php artisan sss:safepoint "Before rollback (code $now)") || { log "ROLLBACK stopped: backup failed. Nothing was changed."; exit 1; }
# --keep: refuses instead of overwriting anything changed on the server
git reset --keep "$target"
cd backend
php artisan config:cache
php artisan route:cache
php artisan view:clear
cd ..
log "ROLLBACK done code=$now -> $(git rev-parse --short HEAD)"
echo "Code is back at $(git rev-parse --short HEAD). The next 'bash deploy.sh' brings the latest code again."
