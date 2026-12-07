#!/bin/bash
# Copies a published release to its live folders on the cPanel server.
#
# It runs from the cloned repository (branch "release"), started by .cpanel.yml. The file MODE
# in this folder says what to do:
#
#   access-test  only creates claudeWasHere.txt in both live folders, to prove the deploy works
#   full         copies the application
#
# A full deploy never overwrites what belongs to the installation: .env, install.token and
# everything in storage/. The cached config is removed so the new version starts clean (the
# updater at /install caches it again).
set -euo pipefail

PUBLIC_DIR="${ATABEY_PUBLIC_DIR:-/homes3/quarsec/public_html/atabey}"
CORE_DIR="${ATABEY_CORE_DIR:-/homes3/quarsec/atabey_data}"
MODE="$(tr -d '[:space:]' < MODE)"

echo "Atabey deploy, mode: $MODE"
mkdir -p "$PUBLIC_DIR" "$CORE_DIR"

case "$MODE" in
  access-test)
    echo "Claude was here (deploy access test)" > "$PUBLIC_DIR/claudeWasHere.txt"
    echo "Claude was here (deploy access test)" > "$CORE_DIR/claudeWasHere.txt"
    echo "Created claudeWasHere.txt in $PUBLIC_DIR and $CORE_DIR"
    exit 0
    ;;
  full) ;;
  *)
    echo "Unknown mode '$MODE'" >&2
    exit 1
    ;;
esac

# Refuse an incomplete release before touching anything: without vendor/ the application cannot
# start, and a half-copied core would replace a working one.
for required in atabey-core/vendor/autoload.php atabey-core/bootstrap/cache/packages.php \
  atabey-core/bootstrap/cache/services.php atabey-public/index.html atabey-public/api/index.php; do
  if [ ! -f "$required" ]; then
    echo "The release is incomplete: $required is missing. Nothing was copied." >&2
    exit 1
  fi
done

# Replace the whole folder tree with the release, keeping what belongs to the installation.
# rsync is used when the server has it; cp is the fallback (it cannot delete old files).
sync_tree() {
  local from="$1" to="$2"
  shift 2
  if command -v rsync > /dev/null 2>&1; then
    rsync -rlt --delete --chmod=D755,F644 "$@" "$from/" "$to/"
  else
    echo "rsync not found: copying without removing old files" >&2
    cp -R "$from/." "$to/"
  fi
}

sync_tree atabey-public "$PUBLIC_DIR" --exclude '/claudeWasHere.txt'

# Writable folders: created on the first deploy only, never overwritten afterwards.
mkdir -p "$CORE_DIR/storage" "$CORE_DIR/bootstrap/cache"
# (a loop instead of `cp -n`, whose behaviour differs between coreutils versions)
(
  cd atabey-core/storage
  find . -mindepth 1 | while IFS= read -r entry; do
    if [ -d "$entry" ]; then
      mkdir -p "$CORE_DIR/storage/$entry"
    elif [ ! -e "$CORE_DIR/storage/$entry" ]; then
      cp "$entry" "$CORE_DIR/storage/$entry"
    fi
  done
)

sync_tree atabey-core "$CORE_DIR" \
  --exclude '/.env' \
  --exclude '/install.token' \
  --exclude '/claudeWasHere.txt' \
  --exclude '/storage/' \
  --exclude '/bootstrap/cache/'

# The package manifests follow the dependencies; a cached config from the old version does not.
cp atabey-core/bootstrap/cache/packages.php atabey-core/bootstrap/cache/services.php "$CORE_DIR/bootstrap/cache/"
rm -f "$CORE_DIR/bootstrap/cache/config.php"

echo "Deployed to $PUBLIC_DIR and $CORE_DIR"
