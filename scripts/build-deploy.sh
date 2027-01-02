#!/usr/bin/env bash
set -euo pipefail

# Build the BUNYAN shared-hosting (InfinityFree) deploy package.
#
# Produces ~/workspace/bunyan-deploy/ (upload tree) and
# ~/workspace/your_files/bunyan-v2/bunyan-deploy.zip with contents at the
# zip root, ready to extract inside htdocs. The real .env is never included;
# only scripts/deploy/env.example ships, as .env.example.
# The finished zip is inspected for leaked secrets/state before delivery.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY_DIR="${1:-$ROOT/../bunyan-deploy}"
ZIP_PATH="${2:-$ROOT/../your_files/bunyan-v2/bunyan-deploy.zip}"

for command_name in rsync zip unzip grep; do
    command -v "$command_name" >/dev/null 2>&1 || { echo "Missing required command: $command_name" >&2; exit 1; }
done

PHP_BIN="${BUNYAN_PHP_BIN:-}"
if [[ -z "$PHP_BIN" ]]; then
    for candidate in "$ROOT/../.tmp-bunyan-php82/php" "$ROOT/../dev-toolkit/bin/php" "$(command -v php || true)"; do
        if [[ -n "$candidate" && -x "$candidate" ]]; then PHP_BIN="$candidate"; break; fi
    done
fi
[[ -n "$PHP_BIN" && -x "$PHP_BIN" ]] || { echo "PHP binary not found. Set BUNYAN_PHP_BIN." >&2; exit 1; }

COMPOSER_PHAR="${BUNYAN_COMPOSER_PHAR:-$ROOT/../dev-toolkit/bin/composer.phar}"
run_composer() {
    if [[ -f "$COMPOSER_PHAR" ]]; then "$PHP_BIN" "$COMPOSER_PHAR" "$@";
    elif command -v composer >/dev/null 2>&1; then composer "$@";
    else echo "Composer not found." >&2; exit 1; fi
}

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/bunyan-deploy.XXXXXX")"
trap 'rm -rf "$WORK_DIR"' EXIT
STAGE="$WORK_DIR/stage"
mkdir -p "$STAGE"

# Application code only: no tests, docs, node_modules, local state or .env.
rsync -a \
    --exclude='/.git/' \
    --exclude='/node_modules/' \
    --exclude='/.env' \
    --exclude='/vendor/' \
    --exclude='/tests/' \
    --exclude='/docs/' \
    --exclude='/scripts/' \
    --exclude='/.phpunit.result.cache' \
    --exclude='/storage/*.sqlite' \
    --exclude='/storage/logs/*.log' \
    --include='/storage/documents/.gitkeep' \
    --include='/storage/documents/.htaccess' \
    --exclude='/storage/documents/*' \
    --include='/storage/mpdf-tmp-otl/.gitkeep' \
    --exclude='/storage/mpdf-tmp-otl/*' \
    --exclude='/package.json' \
    --exclude='/package-lock.json' \
    --exclude='/phpunit.xml' \
    --exclude='/PRODUCT.md' \
    --exclude='/DESIGN.md' \
    --exclude='/README.md' \
    --exclude='/START-HERE-*.txt' \
    --exclude='/.htaccess' \
    "$ROOT/" "$STAGE/"

# Production dependencies only, resolved for the target PHP platform.
cp "$ROOT/composer.json" "$ROOT/composer.lock" "$STAGE/"
(cd "$STAGE" && run_composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist)
rm -f "$STAGE/composer.json" "$STAGE/composer.lock"

# mPDF ships ~88MB of fonts; BUNYAN renders Arabic with its own local IBM
# Plex Sans Arabic and only needs DejaVu as mPDF's internal fallback.
if [[ -d "$STAGE/vendor/mpdf/mpdf/ttfonts" ]]; then
    find "$STAGE/vendor/mpdf/mpdf/ttfonts" -type f \
        ! -name 'DejaVuSans.ttf' ! -name 'DejaVuSans-Bold.ttf' \
        ! -name 'DejaVuSans-Oblique.ttf' ! -name 'DejaVuSans-BoldOblique.ttf' -delete
fi

# Hosting hardening files.
cp "$ROOT/scripts/deploy/root.htaccess" "$STAGE/.htaccess"
cp "$ROOT/scripts/deploy/env.example" "$STAGE/.env.example"
for dir in app config database views vendor storage storage/documents storage/logs storage/mpdf-tmp-otl; do
    mkdir -p "$STAGE/$dir"
    cp "$ROOT/scripts/deploy/deny.htaccess" "$STAGE/$dir/.htaccess"
done
touch "$STAGE/storage/documents/.gitkeep" "$STAGE/storage/logs/.gitkeep" "$STAGE/storage/mpdf-tmp-otl/.gitkeep"

# Guards: nothing secret or stateful may ship.
[[ ! -e "$STAGE/.env" ]] || { echo "Refusing: real .env in staging" >&2; exit 1; }
[[ ! -e "$STAGE/vendor/phpunit" ]] || { echo "Refusing: dev dependencies in staging" >&2; exit 1; }
if find "$STAGE" -name '*.sqlite' -o -name '*.log' | grep -q .; then
    echo "Refusing: sqlite/log state in staging" >&2; exit 1
fi
grep -Fxq 'ALLOW_REGISTRATION=false' "$STAGE/.env.example" || { echo "Refusing: registration not closed in env.example" >&2; exit 1; }
grep -Fxq 'APP_DEBUG=false' "$STAGE/.env.example" || { echo "Refusing: debug on in env.example" >&2; exit 1; }

ZIP_TMP="$WORK_DIR/bunyan-deploy.zip"
(cd "$STAGE" && zip -qr "$ZIP_TMP" .)
unzip -tq "$ZIP_TMP" >/dev/null
if unzip -Z1 "$ZIP_TMP" | grep -Fxq '.env'; then
    echo "Refusing to deliver: deploy ZIP contains .env" >&2; exit 1
fi
if unzip -Z1 "$ZIP_TMP" | grep -Eq '(^|/)[^/]+\.(sqlite|log)$|(^|/)vendor/phpunit(/|$)|(^|/)tests/'; then
    echo "Refusing to deliver: deploy ZIP contains state/tests" >&2; exit 1
fi

mkdir -p "$(dirname "$ZIP_PATH")"
rm -rf "$DEPLOY_DIR"
mkdir -p "$DEPLOY_DIR"
rsync -a "$STAGE/" "$DEPLOY_DIR/"
mv -f "$ZIP_TMP" "$ZIP_PATH"

echo "Built and verified:"
echo "  $DEPLOY_DIR"
echo "  $ZIP_PATH ($(du -h "$ZIP_PATH" | cut -f1), $(unzip -Z1 "$ZIP_PATH" | wc -l) files)"
