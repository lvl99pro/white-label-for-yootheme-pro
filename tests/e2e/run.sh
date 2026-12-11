#!/usr/bin/env bash
# Browser checks against the local sandbox (page-builder/sandbox, WordPress http://localhost:8080).
# Builds the plugin, installs and activates it, runs the checks, then leaves the sandbox as found:
# theme config restored from a backup, test client deleted, plugin deactivated and removed.
# Uses its own headless playwright-cli session and closes only that session.
#
# The sandbox is shared: while this runs (about 2 minutes) every admin sees the test brand.
#
# Usage: tests/e2e/run.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="whitelabel-e2e"
compose=(docker compose -p yootheme-lab -f "$root/../page-builder/sandbox/docker-compose.yml")
plugin_dir=/var/www/html/wp-content/plugins/white-label
brand="Acme E2E"
work="$(mktemp -d)"
failed=0
started="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

wp_cid="$("${compose[@]}" ps -q wordpress)"
if [[ -z "$wp_cid" ]]; then
    echo "e2e: sandbox wordpress container is not running" >&2
    exit 2
fi

wp() { "${compose[@]}" --profile tools run --rm -T wp-cli wp "$@" 2>/dev/null; }

fixture() {
    docker cp "$root/tests/e2e/fixtures.php" "$wp_cid":/var/www/html/whitelabel-fixtures.php
    wp eval-file /var/www/html/whitelabel-fixtures.php "$1" | tail -1
    docker exec "$wp_cid" rm -f /var/www/html/whitelabel-fixtures.php
}

# shellcheck disable=SC2329 # invoked by the EXIT trap below
cleanup() {
    rm -rf "$work"
    (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)
    fixture cleanup >/dev/null || true
    wp plugin deactivate white-label >/dev/null || true
    docker exec "$wp_cid" rm -rf "$plugin_dir" || true
}
trap cleanup EXIT

json_field() { node -e 'process.stdout.write(String(JSON.parse(process.argv[1])[process.argv[2]] ?? ""))' "$1" "$2"; }

result() {
    if [[ "$2" == pass ]]; then echo "PASS  $1"; else echo "FAIL  $1  ($3)"; failed=1; fi
}

# run <checks.js> <label> <sed-expr...>: fills placeholders, prints PASS/FAIL lines, counts failures.
run() {
    local file="$1" label="$2"
    shift 2
    local code="$work/$label.js"
    sed -e '' "$@" "$root/tests/e2e/$file" >"$code"
    # A dialog left open by the previous script (beforeunload) blocks every command; dismiss it.
    taskset -c 0-7 "$cli" -s="$session" dialog-accept >/dev/null 2>&1 || true
    taskset -c 0-7 "$cli" -s="$session" --raw run-code --filename="$code" >"$work/out" || true
    # shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
    node -e '
      const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
      let results;
      try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
      catch { console.error("e2e: unexpected output:\n" + raw.slice(0, 1500)); process.exit(2); }
      let failed = 0;
      for (const r of results) {
        if (!r.pass) failed++;
        console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
      }
      console.log(`${results.length - failed}/${results.length} passed (${process.argv[2]})\n`);
      process.exit(failed ? 1 : 0);
    ' "$work/out" "$label" || failed=1
}

# state_is <label> <apikey> <webp> <cmonitor>: compares the stored theme config with expectations.
state_is() {
    local state
    state="$(fixture state)"
    local got
    got="$(json_field "$state" apikey)|$(json_field "$state" webp)|$(json_field "$state" cmonitor)"
    local want="$2|$3|$4"
    if [[ "$got" == "$want" ]]; then result "$1" pass; else result "$1" fail "got $got, want $want"; fi
}

echo "== build and install"
"$root/bin/build.sh" >/dev/null
docker exec "$wp_cid" rm -rf "$plugin_dir"
docker cp "$root/dist/wordpress/white-label" "$wp_cid":"$plugin_dir"
docker exec "$wp_cid" chown -R 33:33 "$plugin_dir"
wp plugin activate white-label | tail -1
if [[ "$(wp plugin get white-label --field=status | tail -1)" != active ]]; then
    echo "e2e: plugin did not activate" >&2
    exit 2
fi
echo

mkdir -p "$root/.playwright"
cd "$root"
taskset -c 0-7 "$cli" -s="$session" open about:blank >/dev/null

fixture reset >/dev/null
run admin.e2e.js agency -e "s#BRAND_VALUE#${brand}#g"

creds="$(fixture client)"
user="$(json_field "$creds" user)"
pass="$(json_field "$creds" password)"
run client.e2e.js client -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#${user}#" -e "s#CLIENT_PASSWORD#${pass}#"

echo "== save guard"
fixture sentinel >/dev/null
run tamper.e2e.js tamper-client -e "s#LOGIN_USER#${user}#" -e "s#LOGIN_PASSWORD#${pass}#" -e "s#LEGIT_VALUE#client-change#" -e "s#LABEL#client#g"
state_is "guard: client cannot change protected keys, legitimate change saved" E2E-SENTINEL false client-change
docker logs --since "$started" "$wp_cid" >"$work/log" 2>&1
if grep -q '"event":"protected_keys_reset","keys":\["yootheme_apikey","webp"\]' "$work/log"; then
    result "log: protected_keys_reset WARN with key names" pass
else
    result "log: protected_keys_reset WARN with key names" fail "no matching line in container log"
fi
if grep -q 'E2E-ATTACK\|E2E-SENTINEL' "$work/log"; then
    result "log: no protected values in the log" fail "a sentinel value was logged"
else
    result "log: no protected values in the log" pass
fi
run tamper.e2e.js tamper-agency -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-change#" -e "s#LABEL#agency control#g"
state_is "guard: agency (control) changes protected keys" E2E-ATTACK true agency-change
echo

echo "== plugin off"
wp plugin deactivate white-label >/dev/null
run inactive.e2e.js inactive

exit "$failed"
