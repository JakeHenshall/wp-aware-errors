#!/usr/bin/env bash
# Builds an installable plugin zip from a git ref (default: HEAD) into dist/.
#
# Runtime dependencies ship only as the Strauss-scoped vendor-prefixed/
# directory. The unscoped vendor/ directory never goes into the zip, so the
# bundled libraries cannot clash with copies loaded by other plugins. The one
# exception is the Freemius SDK, which ships unprefixed in freemius/: its copies
# in different plugins coordinate through global names.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
ref="${1:-HEAD}"
version="$(sed -n "s/^ \* Version: *//p" "$root/wp-aware-errors.php" | tr -d '[:space:]')"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

git -C "$root" archive "$ref" | tar -x -C "$work"
mkdir -p "$work/src-tree"
(cd "$work" && find . -mindepth 1 -maxdepth 1 ! -name src-tree -exec mv {} src-tree/ \;)

# A dev install is needed so Strauss is available to scope the runtime deps.
(cd "$work/src-tree" && composer install --no-interaction --no-progress --prefer-dist --optimize-autoloader)

if ! grep -q 'Hensh\\WpAwareErrors\\Vendor\\Spatie\\Ignition' "$work/src-tree/vendor-prefixed/spatie/ignition/src/Ignition.php"; then
    echo "vendor-prefixed/ was not scoped correctly; aborting." >&2
    exit 1
fi

if ! grep -q "function fs_dynamic_init" "$work/src-tree/freemius/start.php"; then
    echo "freemius/ is missing or was prefixed; aborting." >&2
    exit 1
fi

mkdir -p "$work/out"
rsync -a --exclude-from="$work/src-tree/.distignore" "$work/src-tree/" "$work/out/wp-aware-errors/"

mkdir -p "$root/dist"
zip_path="$root/dist/wp-aware-errors-$version.zip"
rm -f "$zip_path"
(cd "$work/out" && zip -qr "$zip_path" wp-aware-errors)
echo "$zip_path"
