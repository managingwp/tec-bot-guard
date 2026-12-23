#!/usr/bin/env bash
# =============================================================================
# release.sh — build a distributable zip of the TEC Bot Guard plugin
#
# Usage:
#   ./release.sh            build dist/tec-bot-guard-<version>.zip from HEAD
#   ./release.sh --force    build from the working tree instead (requires zip)
#
# The version is auto-detected from the plugin header (tec-bot-guard.php)
# and cross-checked against the TEC_BOT_GUARD_VERSION constant and the
# readme.txt "Stable tag" — the build fails on any mismatch.
#
# By default the zip is built from the committed tree via `git archive`, so
# it only ever contains what is committed (reproducible releases). Dev
# artifacts are excluded: tests/, vendor/, composer.lock, .phpunit.result.cache.
# =============================================================================

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

PLUGIN_DIR="tec-bot-guard"
MAIN_FILE="$PLUGIN_DIR/tec-bot-guard.php"
DIST_DIR="dist"

log()  { printf '\033[1;36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

# --- Preconditions -----------------------------------------------------------

[ -f "$MAIN_FILE" ] || die "Plugin main file not found: $MAIN_FILE (run from the repo root)"

# --- Detect version (source of truth: plugin header) -------------------------

header_ver="$(sed -n 's/^ \* Version: //p' "$MAIN_FILE" | head -n1)"
const_ver="$(grep -oP "TEC_BOT_GUARD_VERSION', '\K[^']+" "$MAIN_FILE" | head -n1)"
stable_tag="$(sed -n 's/^Stable tag: //p' "$PLUGIN_DIR/readme.txt" | head -n1)"

[ -n "$header_ver" ] || die "Could not detect 'Version:' in $MAIN_FILE"
[ "$header_ver" = "$const_ver" ] || die "Version mismatch: header '$header_ver' != TEC_BOT_GUARD_VERSION '$const_ver'"
[ "$header_ver" = "$stable_tag" ] || die "Version mismatch: header '$header_ver' != readme.txt Stable tag '$stable_tag'"

VERSION="$header_ver"
ZIP_NAME="tec-bot-guard-$VERSION.zip"
ZIP_PATH="$DIST_DIR/$ZIP_NAME"

# --- Dirty-tree check --------------------------------------------------------

if [ -n "$(git status --porcelain)" ]; then
    if [ "${1:-}" = "--force" ]; then
        warn "Working tree is dirty — building from the working tree (--force)."
    else
        warn "Working tree has uncommitted changes; the zip will be built from HEAD (committed state)."
        warn "Commit your changes first, or use ./release.sh --force to build from the working tree."
    fi
fi

# --- Build -------------------------------------------------------------------

mkdir -p "$DIST_DIR"
rm -f "$ZIP_PATH"

if [ "${1:-}" = "--force" ]; then
    command -v zip >/dev/null 2>&1 || die "--force requires the 'zip' command (apt install zip)"
    zip -rq "$ZIP_PATH" "$PLUGIN_DIR" \
        -x "$PLUGIN_DIR/tests/*" \
        -x "$PLUGIN_DIR/vendor/*" \
        -x "$PLUGIN_DIR/composer.lock" \
        -x "$PLUGIN_DIR/.phpunit.result.cache"
else
    # No --prefix: git archive writes repo-relative paths, so the plugin
    # folder at the repo root becomes the zip root folder (tec-bot-guard/).
    git archive --format=zip -o "$ZIP_PATH" HEAD -- \
        tec-bot-guard ':(exclude)tec-bot-guard/tests'
fi

# --- Sanity checks + summary -------------------------------------------------

unzip -l "$ZIP_PATH" | grep -qE ' tec-bot-guard/tec-bot-guard\.php$' \
    || die "Sanity check failed: tec-bot-guard.php missing from zip"

size="$(du -h "$ZIP_PATH" | cut -f1)"
count="$(unzip -l "$ZIP_PATH" | awk 'END { print $2 }')"

log "Built $ZIP_PATH ($size, $count files)"
log "Install: unzip $ZIP_PATH into wp-content/plugins/"