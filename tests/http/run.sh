#!/usr/bin/env bash
set -euo pipefail

WP_PATH="${1:-${WP_PATH:-}}"
if [[ -z "$WP_PATH" || ! -f "$WP_PATH/wp-load.php" ]]; then
    echo "Usage: tests/http/run.sh /path/to/disposable/wordpress" >&2
    exit 1
fi

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="${PLUGIN_DIR:-$(cd "$HERE/../.." && pwd)}"
LOCAL_PORT="${LOCAL_PORT:-18899}"
PROD_PORT="${PROD_PORT:-18898}"
TMP_DIR="$(mktemp -d)"
PIDS=()

cleanup() {
    for pid in "${PIDS[@]:-}"; do
        kill "$pid" 2>/dev/null || true
        wait "$pid" 2>/dev/null || true
    done
    rm -rf "$TMP_DIR"
}
trap cleanup EXIT

wp_version() {
    sed -n "s/^\$wp_version = '\(.*\)';/\1/p" "$WP_PATH/wp-includes/version.php"
}
WP_VERSION_TESTED="$(wp_version)"

mkdir -p "$WP_PATH/wp-content/mu-plugins" "$WP_PATH/wp-content/plugins"
cp "$HERE/wae-http-smoke.php" "$WP_PATH/wp-content/mu-plugins/wae-http-smoke.php"
if [[ ! -e "$WP_PATH/wp-content/plugins/wp-aware-errors" ]]; then
    ln -s "$PLUGIN_DIR" "$WP_PATH/wp-content/plugins/wp-aware-errors"
fi

start_server() {
    local env_type="$1"
    local port="$2"
    local home="http://127.0.0.1:${port}"
    # Production must cope with a server that has display_errors on.
    local display=0
    [[ "$env_type" == production ]] && display=1
    WP_ENVIRONMENT_TYPE="$env_type" WP_HOME="$home" WP_SITEURL="$home" \
        php -d "display_errors=${display}" -S "127.0.0.1:${port}" -t "$WP_PATH" >"$TMP_DIR/server-${port}.log" 2>&1 &
    PIDS+=("$!")
}

wait_for_server() {
    local url="$1"
    for _ in $(seq 1 50); do
        if curl -sS -o /dev/null "$url" 2>/dev/null; then
            return 0
        fi
        sleep 0.1
    done
    echo "Server did not start: $url" >&2
    return 1
}

assert_contains() {
    local file="$1"
    local needle="$2"
    grep -qF "$needle" "$file" || {
        echo "Expected '$needle' in $file" >&2
        echo "Its last lines:" >&2
        sed -e 's/<[^>]*>/ /g' "$file" | grep -v '^[[:space:]]*$' | tail -n 15 | cut -c1-300 >&2
        exit 1
    }
}

assert_not_contains() {
    local file="$1"
    local needle="$2"
    if grep -qF "$needle" "$file"; then
        echo "Secret/detail leaked: '$needle' in $file" >&2
        exit 1
    fi
}

start_server local "$LOCAL_PORT"
start_server production "$PROD_PORT"
wait_for_server "http://127.0.0.1:${LOCAL_PORT}/?wae_http_smoke=1"
wait_for_server "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1"

curl -sS -o "$TMP_DIR/local-anon.html" -w '%{http_code}' \
    "http://127.0.0.1:${LOCAL_PORT}/?wae_http_smoke=1" >"$TMP_DIR/local-anon.code"
curl -sS -o "$TMP_DIR/local-admin.html" -w '%{http_code}' \
    "http://127.0.0.1:${LOCAL_PORT}/?wae_http_smoke=1&wae_http_admin=1" >"$TMP_DIR/local-admin.code"
curl -sS -o "$TMP_DIR/prod-anon.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1" >"$TMP_DIR/prod-anon.code"
curl -sS -o "$TMP_DIR/prod-admin.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1&wae_http_admin=1" >"$TMP_DIR/prod-admin.code"
curl -sS -o "$TMP_DIR/local-wpdie.html" -w '%{http_code}' \
    "http://127.0.0.1:${LOCAL_PORT}/?wae_http_wp_die_fatal=1&wae_http_admin=1" >"$TMP_DIR/local-wpdie.code"
curl -sS -o "$TMP_DIR/prod-wpdie.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_wp_die_fatal=1" >"$TMP_DIR/prod-wpdie.code"

curl -sS --max-time 20 -D "$TMP_DIR/partial.headers" -o "$TMP_DIR/prod-partial.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1&wae_http_partial=1" >"$TMP_DIR/prod-partial.code"
curl -sS -o "$TMP_DIR/prod-native.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1&wae_http_native=1" >"$TMP_DIR/prod-native.code"
for target in "local-oom:${LOCAL_PORT}:&wae_http_admin=1" "prod-oom:${PROD_PORT}:"; do
    IFS=: read -r name port query <<<"$target"
    curl -sS -o "$TMP_DIR/${name}.html" -w '%{http_code}' \
        "http://127.0.0.1:${port}/?wae_http_smoke=1&wae_http_oom=1${query}" >"$TMP_DIR/${name}.code"
done
xmlrpc_status="$(curl -sS -X POST -o "$TMP_DIR/prod-xmlrpc.xml" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/xmlrpc.php?wae_http_smoke=1&wae_http_native=1")"
curl -sS -H 'Accept: application/json' -o "$TMP_DIR/prod-json.html" -w '%{http_code}' \
    "http://127.0.0.1:${PROD_PORT}/?wae_http_smoke=1" >"$TMP_DIR/prod-json.code"

for code_file in "$TMP_DIR"/*.code; do
    [[ "$(cat "$code_file")" == "500" ]] || {
        echo "Expected HTTP 500 in $(basename "$code_file"): $(cat "$code_file")" >&2
        exit 1
    }
done

# Anonymous local: generic page with reference, no details.
assert_contains "$TMP_DIR/local-anon.html" "Something went wrong"
assert_contains "$TMP_DIR/local-anon.html" "WAE-"
assert_not_contains "$TMP_DIR/local-anon.html" "TEST_PASSWORD_123"
assert_not_contains "$TMP_DIR/local-anon.html" "TEST_TOKEN_123"
assert_not_contains "$TMP_DIR/local-anon.html" "RuntimeException"

# Administrator local: detailed page, but still redacted.
assert_contains "$TMP_DIR/local-admin.html" "HTTP smoke"
assert_contains "$TMP_DIR/local-admin.html" "WordPress context"
assert_not_contains "$TMP_DIR/local-admin.html" "TEST_PASSWORD_123"
assert_not_contains "$TMP_DIR/local-admin.html" "TEST_TOKEN_123"
assert_not_contains "$TMP_DIR/local-admin.html" "throw new RuntimeException"

# Production anonymous and administrator: generic only, even with an admin session.
for page in "$TMP_DIR/prod-anon.html" "$TMP_DIR/prod-admin.html"; do
    assert_contains "$page" "Something went wrong"
    assert_contains "$page" "WAE-"
    assert_not_contains "$page" "TEST_PASSWORD_123"
    assert_not_contains "$page" "TEST_TOKEN_123"
    assert_not_contains "$page" "RuntimeException"
    assert_not_contains "$page" "WordPress context"
done

# A WordPress wp_die()/WP_Error fatal is intercepted by the same policy.
assert_contains "$TMP_DIR/local-wpdie.html" "HTTP wp_die fatal"
assert_contains "$TMP_DIR/local-wpdie.html" "WordPress context"
assert_not_contains "$TMP_DIR/local-wpdie.html" "TEST_PASSWORD_123"
assert_contains "$TMP_DIR/prod-wpdie.html" "Something went wrong"
assert_not_contains "$TMP_DIR/prod-wpdie.html" "TEST_PASSWORD_123"
assert_not_contains "$TMP_DIR/prod-wpdie.html" "WordPress context"

# The error page replaces a half-finished response, including its headers.
assert_contains "$TMP_DIR/prod-partial.html" "</html>"
assert_not_contains "$TMP_DIR/prod-partial.html" "HALF_FINISHED_PAGE"
assert_not_contains "$TMP_DIR/partial.headers" "Content-Disposition"
assert_not_contains "$TMP_DIR/partial.headers" "Content-Length: 5"
assert_contains "$TMP_DIR/partial.headers" "X-Content-Type-Options: nosniff"

# Native PHP fatals never reach production visitors, even with display_errors on.
assert_contains "$TMP_DIR/prod-native.html" "Something went wrong"
assert_not_contains "$TMP_DIR/prod-native.html" "Allowed memory size"
assert_not_contains "$TMP_DIR/prod-native.html" "wae-http-smoke.php"

# Running completely out of memory still produces a page.
assert_contains "$TMP_DIR/local-oom.html" "WordPress context"
assert_contains "$TMP_DIR/prod-oom.html" "Something went wrong"

# XML-RPC faults are sent with HTTP 200, also after PHP has already set 500 for a native fatal.
assert_contains "$TMP_DIR/prod-xmlrpc.xml" "<fault>"
[[ "$xmlrpc_status" == "200" ]] || {
    echo "Expected HTTP 200 for the XML-RPC fault: $xmlrpc_status" >&2
    exit 1
}

# The plugin must not add PHP warnings of its own to the log.
if grep -hE 'PHP (Warning|Notice|Deprecated)' "$TMP_DIR"/server-*.log | grep -F "wp-aware-errors"; then
    echo "The plugin raised PHP warnings while handling an error" >&2
    exit 1
fi

# JSON clients get JSON, without details.
assert_contains "$TMP_DIR/prod-json.html" '"reference":"WAE-'
assert_not_contains "$TMP_DIR/prod-json.html" "TEST_PASSWORD_123"

[[ "$(wp_version)" == "$WP_VERSION_TESTED" ]] || {
    echo "WordPress changed from $WP_VERSION_TESTED to $(wp_version) during the tests." >&2
    exit 1
}

echo "HTTP smoke tests passed on WordPress $WP_VERSION_TESTED, PHP $(php -r 'echo PHP_VERSION;')."
