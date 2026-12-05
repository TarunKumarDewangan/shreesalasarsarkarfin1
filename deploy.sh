#!/usr/bin/env bash
# Safe update on the server (run from the sss folder):   bash deploy.sh
#  1. restore point + backup file (stops here if that fails: nothing is changed)
#  2. git pull (fast-forward only), migrate, caches
#  3. every step in backend/storage/logs/deploy.log
# Undo the code: bash rollback.sh   ·   undo the data: Settings → Data → Restore (the restore point printed below)
set -euo pipefail
cd "$(dirname "$0")"
LOG=backend/storage/logs/deploy.log
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" | tee -a "$LOG"; }

before=$(git rev-parse --short HEAD)
log "DEPLOY start code=$before"

if ! git diff --quiet || ! git diff --cached --quiet; then
  log "DEPLOY stopped: files changed on the server (git status). Nothing was changed."
  git status --short
  exit 1
fi

(cd backend && php artisan sss:safepoint "Before update (code $before)") || { log "DEPLOY stopped: backup failed. Nothing was changed."; exit 1; }

git pull --ff-only || { log "DEPLOY stopped: git pull failed. Code is still $before."; exit 1; }
after=$(git rev-parse --short HEAD)

cd backend
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:clear
cd ..
log "DEPLOY done code=$before -> $after"
echo "Done. To undo the code: bash rollback.sh   (goes back to $before)"
