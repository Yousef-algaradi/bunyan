#!/usr/bin/env bash
set -euo pipefail

# Build the BUNYAN source and ready-to-run XAMPP packages.
#
# Safety rule: the developer's local .env (SQLite preview) must never enter a
# package. Both staging trees exclude it. The ready package's .env is created
# only by copying .env.example, then the finished ZIP is inspected before it
# replaces the previous deliverable.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUTPUT_DIR="${1:-$ROOT/../your_files/bunyan-v2}"
SOURCE_ZIP_NAME="BUNYAN-v2-source.zip"
READY_ZIP_NAME="BUNYAN-v2-ready-xampp.zip"

mkdir -p "$OUTPUT_DIR"
OUTPUT_DIR="$(cd "$OUTPUT_DIR" && pwd)"

for command_name in rsync zip unzip grep; do
    if ! command -v "$command_name" >/dev/null 2>&1; then
        echo "Missing required command: $command_name" >&2
        exit 1
    fi
done

PHP_BIN="${BUNYAN_PHP_BIN:-}"
if [[ -z "$PHP_BIN" ]]; then
    for candidate in \
        "$ROOT/../.tmp-bunyan-php82/php" \
        "$ROOT/../dev-toolkit/bin/php" \
        "$(command -v php || true)"; do
        if [[ -n "$candidate" && -x "$candidate" ]]; then
            PHP_BIN="$candidate"
            break
        fi
    done
fi
if [[ -z "$PHP_BIN" || ! -x "$PHP_BIN" ]]; then
    echo "PHP binary not found. Set BUNYAN_PHP_BIN." >&2
    exit 1
fi

COMPOSER_PHAR="${BUNYAN_COMPOSER_PHAR:-}"
if [[ -z "$COMPOSER_PHAR" && -f "$ROOT/../dev-toolkit/bin/composer.phar" ]]; then
    COMPOSER_PHAR="$ROOT/../dev-toolkit/bin/composer.phar"
fi

run_composer() {
    if [[ -n "$COMPOSER_PHAR" ]]; then
        "$PHP_BIN" "$COMPOSER_PHAR" "$@"
    elif command -v composer >/dev/null 2>&1; then
        composer "$@"
    else
        echo "Composer not found. Set BUNYAN_COMPOSER_PHAR." >&2
        exit 1
    fi
}

verify_xampp_env() {
    local env_file="$1"
    local label="$2"

    grep -Fxq 'APP_URL=http://localhost:8000/bunyan/public' "$env_file" || {
        echo "$label has an unexpected APP_URL" >&2
        exit 1
    }
    grep -Fxq 'DB_CONNECTION=mysql' "$env_file" || {
        echo "$label is not configured for MySQL" >&2
        exit 1
    }
    grep -Fxq 'DB_DATABASE=bunyan_v2' "$env_file" || {
        echo "$label does not target bunyan_v2" >&2
        exit 1
    }
    if grep -Eiq 'DB_CONNECTION=sqlite|bunyan-preview\.sqlite|127\.0\.0\.1:8092' "$env_file"; then
        echo "$label contains local preview/SQLite settings" >&2
        exit 1
    fi
}

verify_xampp_env "$ROOT/.env.example" ".env.example"

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/bunyan-packages.XXXXXX")"
cleanup() {
    rm -rf "$WORK_DIR"
}
trap cleanup EXIT

SOURCE_STAGE="$WORK_DIR/source"
READY_STAGE="$WORK_DIR/ready"
mkdir -p "$SOURCE_STAGE" "$READY_STAGE"

# Copy the project without local state. In particular, /.env is excluded so a
# developer preview configuration cannot leak into either deliverable.
rsync -a \
    --exclude='/.git/' \
    --exclude='/node_modules/' \
    --exclude='/.env' \
    --exclude='/vendor/' \
    --exclude='/.phpunit.result.cache' \
    --exclude='/storage/*.sqlite' \
    --exclude='/storage/logs/*.log' \
    --include='/storage/documents/.gitkeep' \
    --include='/storage/documents/.htaccess' \
    --exclude='/storage/documents/*' \
    --include='/storage/mpdf-tmp-otl/.gitkeep' \
    --exclude='/storage/mpdf-tmp-otl/*' \
    "$ROOT/" "$SOURCE_STAGE/"

if [[ -e "$SOURCE_STAGE/.env" ]]; then
    echo "Refusing to package: local .env leaked into source staging" >&2
    exit 1
fi

# The ready package starts from the exact source staging tree, then receives
# production Composer dependencies and an .env copied only from the example.
rsync -a "$SOURCE_STAGE/" "$READY_STAGE/"
cp "$ROOT/.env.example" "$READY_STAGE/.env"
verify_xampp_env "$READY_STAGE/.env" "ready package .env"

(
    cd "$READY_STAGE"
    run_composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --prefer-dist
)

if [[ -e "$READY_STAGE/vendor/phpunit" ]]; then
    echo "Refusing to package: development dependencies leaked into ready staging" >&2
    exit 1
fi

SOURCE_TMP="$WORK_DIR/$SOURCE_ZIP_NAME"
READY_TMP="$WORK_DIR/$READY_ZIP_NAME"
(
    cd "$SOURCE_STAGE"
    zip -qr "$SOURCE_TMP" .
)
(
    cd "$READY_STAGE"
    zip -qr "$READY_TMP" .
)

# Inspect the finished archives, not just staging. This is the final guard
# against repeating the SQLite-preview .env incident.
if unzip -Z1 "$SOURCE_TMP" | grep -Fxq '.env'; then
    echo "Refusing to deliver: source ZIP contains .env" >&2
    exit 1
fi

READY_ENV_TMP="$WORK_DIR/ready.env"
unzip -p "$READY_TMP" .env >"$READY_ENV_TMP"
verify_xampp_env "$READY_ENV_TMP" "ready ZIP .env"

if unzip -Z1 "$READY_TMP" | grep -Eq '(^|/)[^/]+\.sqlite$|(^|/)vendor/phpunit(/|$)'; then
    echo "Refusing to deliver: ready ZIP contains SQLite data or PHPUnit" >&2
    exit 1
fi

unzip -tq "$SOURCE_TMP" >/dev/null
unzip -tq "$READY_TMP" >/dev/null

mv -f "$SOURCE_TMP" "$OUTPUT_DIR/$SOURCE_ZIP_NAME"
mv -f "$READY_TMP" "$OUTPUT_DIR/$READY_ZIP_NAME"

echo "Built and verified:"
echo "  $OUTPUT_DIR/$READY_ZIP_NAME"
echo "  $OUTPUT_DIR/$SOURCE_ZIP_NAME"
echo "Ready ZIP .env: DB_CONNECTION=mysql, DB_DATABASE=bunyan_v2"
