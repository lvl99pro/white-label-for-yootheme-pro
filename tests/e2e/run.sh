#!/usr/bin/env bash
# Browser checks against the local sandbox (page-builder/sandbox):
#   WordPress http://localhost:8080 and Joomla http://localhost:8090.
# Builds the plugin, installs and enables it, runs the checks, then leaves the sandbox as found:
# theme config (and on Joomla the update-site key) restored from a backup, test client and test
# images deleted, plugin disabled and removed. Uses its own headless playwright-cli session and closes only that one.
#
# The sandbox is shared: while this runs (a few minutes) every admin there sees the test brand.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|all]   (default: all)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
target="${1:-all}"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="whitelabel-e2e"
compose=(docker compose -p yootheme-lab -f "$root/../page-builder/sandbox/docker-compose.yml")
brand="Acme E2E"
work="$(mktemp -d)"
failed=0
started="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

container() {
    local cid
    cid="$("${compose[@]}" ps -q "$1")"
    if [[ -z "$cid" ]]; then
        echo "e2e: sandbox $1 container is not running" >&2
        exit 2
    fi
    echo "$cid"
}

# --- WordPress helpers (wp-cli shares /var/www/html with the wordpress container)
wp_plugin_dir=/var/www/html/wp-content/plugins/white-label
wp() { "${compose[@]}" --profile tools run --rm -T wp-cli wp "$@" 2>/dev/null; }
wp_fixture() {
    docker cp "$root/tests/e2e/fixtures.php" "$wp_cid":/var/www/html/whitelabel-fixtures.php
    wp eval-file /var/www/html/whitelabel-fixtures.php "$1" | tail -1
    docker exec "$wp_cid" rm -f /var/www/html/whitelabel-fixtures.php
}

# --- Throwaway WordPress (child-theme activation; never on the shared sandbox)
tw=(docker compose -f "$root/tests/e2e/throwaway/docker-compose.yml")
tw_up=0
twp() { "${tw[@]}" --profile tools run --rm -T wp-cli wp "$@" 2>/dev/null; }
slug="acme-e2e"

# --- Joomla helpers (CLI and plain PHP inside the joomla container)
joomla_cli() { docker exec -u www-data "$j_cid" php /var/www/html/cli/joomla.php "$@" -n 2>/dev/null; }
joomla_fixture() {
    docker cp "$root/tests/e2e/joomla-fixtures.php" "$j_cid":/tmp/whitelabel-fixtures.php
    docker exec "$j_cid" php /tmp/whitelabel-fixtures.php "$1" | tail -1
    docker exec "$j_cid" rm -f /tmp/whitelabel-fixtures.php
}
# shellcheck disable=SC2329 # used by cleanup (EXIT trap)
joomla_extension_id() { joomla_cli extension:list --type=plugin | awk '/White Label for YOOtheme Pro/ {print $(NF-3)}'; }
j_user=whitelabel_e2e_client

# shellcheck disable=SC2329 # invoked by the EXIT trap below
cleanup() {
    if [[ "$tw_up" -eq 1 ]]; then "${tw[@]}" down -v --remove-orphans >/dev/null 2>&1 || true; fi
    rm -rf "$work"
    (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)
    if [[ -n "${wp_cid:-}" ]]; then
        wp_fixture cleanup >/dev/null || true
        wp plugin deactivate white-label >/dev/null || true
        docker exec "$wp_cid" rm -rf "$wp_plugin_dir" || true
    fi
    if [[ -n "${j_cid:-}" ]]; then
        joomla_fixture cleanup >/dev/null || true
        joomla_cli user:delete --username="$j_user" >/dev/null || true
        docker exec "$j_cid" rm -rf /var/www/html/images/whitelabel-e2e || true
        local id
        id="$(joomla_extension_id || true)"
        if [[ -n "$id" ]]; then joomla_cli extension:remove "$id" >/dev/null || true; fi
    fi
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
    local attempt status
    for attempt in 1 2; do
        # A dialog left open by the previous script (beforeunload) blocks every command; dismiss it.
        taskset -c 0-7 "$cli" -s="$session" dialog-accept >/dev/null 2>&1 || true
        taskset -c 0-7 "$cli" -s="$session" --raw run-code --filename="$code" >"$work/out" || true
        status=0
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
    ' "$work/out" "$label" || status=$?
        # Exit 2 = no results at all (the browser stalled, e.g. a customizer that never loaded in the
        # shared sandbox): run the script once more, visibly. Assertion failures (exit 1) are final.
        if [[ "$status" -eq 2 && "$attempt" -eq 1 ]]; then
            echo "RETRY $label (no results: browser stalled)"
            continue
        fi
        if [[ "$status" -ne 0 ]]; then failed=1; fi
        break
    done
}

# expect_state <label> <want> <got>
expect_state() {
    if [[ "$3" == "$2" ]]; then result "$1" pass; else result "$1" fail "got $3, want $2"; fi
}

# log_checks <container> <label>: the guard logged key names, and no sentinel value reached the log.
log_checks() {
    docker logs --since "$started" "$1" >"$work/log" 2>&1
    if grep -q '"event":"protected_keys_reset"' "$work/log"; then
        result "$2 log: protected_keys_reset WARN" pass
    else
        result "$2 log: protected_keys_reset WARN" fail "no matching line in container log"
    fi
    if grep -q 'E2E-ATTACK\|E2E-SENTINEL\|E2E-MARKER' "$work/log"; then
        result "$2 log: no protected values in the log" fail "a sentinel value was logged"
    else
        result "$2 log: no protected values in the log" pass
    fi
}

mkdir -p "$root/.playwright"
cd "$root"
taskset -c 0-7 "$cli" -s="$session" open about:blank >/dev/null

if [[ "$target" == wordpress || "$target" == all ]]; then
    wp_cid="$(container wordpress)"
    echo "== WordPress: build and install"
    "$root/bin/build.sh" wordpress >/dev/null
    docker exec "$wp_cid" rm -rf "$wp_plugin_dir"
    docker cp "$root/dist/wordpress/white-label" "$wp_cid":"$wp_plugin_dir"
    docker cp "$root/tests/e2e/thirdparty" "$wp_cid":"$wp_plugin_dir/modules/e2e-thirdparty"
    docker exec "$wp_cid" chown -R 33:33 "$wp_plugin_dir"
    wp plugin activate white-label | tail -1
    if [[ "$(wp plugin get white-label --field=status | tail -1)" != active ]]; then
        echo "e2e: plugin did not activate" >&2
        exit 2
    fi
    echo

    wp_fixture reset >/dev/null
    run admin.e2e.js wordpress-agency -e "s#BRAND_VALUE#${brand}#g"

    creds="$(wp_fixture client)"
    user="$(json_field "$creds" user)"
    pass="$(json_field "$creds" password)"
    run client.e2e.js wordpress-client -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#${user}#" -e "s#CLIENT_PASSWORD#${pass}#"

    echo "== WordPress: save guard"
    wp_fixture sentinel >/dev/null
    tamper_wp=(-e "s#BASE_URL#http://localhost:8080#" -e "s#THEME_ID#0#")
    run tamper.e2e.js wordpress-tamper-client "${tamper_wp[@]}" -e "s#LOGIN_USER#${user}#" -e "s#LOGIN_PASSWORD#${pass}#" -e "s#LEGIT_VALUE#client-change#" -e "s#LABEL#client#g" -e "s#EXPECT_KEY#absent#g"
    state="$(wp_fixture state)"
    expect_state "guard: client cannot change protected keys, legitimate change saved" \
        "E2E-SENTINEL|false|client-change" "$(json_field "$state" apikey)|$(json_field "$state" webp)|$(json_field "$state" cmonitor)"
    expect_state "guard: client cannot change a third-party field in a hidden panel" "E2E-SENTINEL" "$(json_field "$state" thirdparty)"
    log_checks "$wp_cid" wordpress
    run tamper.e2e.js wordpress-tamper-agency "${tamper_wp[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-change#" -e "s#LABEL#agency control#g" -e "s#EXPECT_KEY#present#g"
    state="$(wp_fixture state)"
    expect_state "guard: agency (control) changes protected keys" \
        "E2E-ATTACK|true|agency-change" "$(json_field "$state" apikey)|$(json_field "$state" webp)|$(json_field "$state" cmonitor)"
    expect_state "guard: agency (control) changes the third-party field" "E2E-ATTACK" "$(json_field "$state" thirdparty)"
    echo

    echo "== WordPress: locale"
    wp_fixture locale >/dev/null
    run locale.e2e.js wordpress-locale -e "s#BRAND_VALUE#${brand}#g" -e "s#CLIENT_USER#${user}#" -e "s#CLIENT_PASSWORD#${pass}#"

    echo "== WordPress: logo and icon"
    for f in logo icon screenshot; do docker cp "$root/tests/e2e/assets/whitelabel-e2e-$f.png" "$wp_cid":/var/www/html/; done
    media="$(wp_fixture media)"
    docker exec "$wp_cid" rm -f /var/www/html/whitelabel-e2e-logo.png /var/www/html/whitelabel-e2e-icon.png /var/www/html/whitelabel-e2e-screenshot.png
    logo_id="$(json_field "$media" logo)"
    icon_id="$(json_field "$media" icon)"
    if [[ ! "$logo_id" =~ ^[0-9]+$ || ! "$icon_id" =~ ^[0-9]+$ ]]; then
        echo "e2e: media import failed: $media" >&2
        exit 2
    fi
    run images.e2e.js wordpress-images -e "s#BRAND_VALUE#${brand}#g" -e "s#LOGO_ID#${logo_id}#g" -e "s#ICON_ID#${icon_id}#g"

    echo "== WordPress: child theme (download on the shared sandbox)"
    shot_id="$(json_field "$media" screenshot)"
    child_zip="$work/$slug.zip"
    run child-theme.e2e.js wordpress-child-theme -e "s#SCREENSHOT_ID#${shot_id}#g" -e "s#DOWNLOAD_PATH#${child_zip}#g" -e "s#SLUG_VALUE#${slug}#g"
    if [[ -f "$child_zip" ]]; then
        style="$(unzip -p "$child_zip" "$slug/style.css")"
        expect_state "child zip: files inside the theme folder" \
            "$slug/functions.php $slug/screenshot.png $slug/style.css" "$(unzip -Z1 "$child_zip" | sort | tr '\n' ' ' | sed 's/ $//')"
        expect_state "child zip: style.css names the brand, the parent and the author" "yes" \
            "$(grep -q "Theme Name: ${brand}$" <<<"$style" && grep -q '^ \* Template: yootheme$' <<<"$style" && grep -q '^ \* Author: Acme E2E GmbH$' <<<"$style" && echo yes || echo no)"
        unzip -p "$child_zip" "$slug/screenshot.png" >"$work/shot.png"
        expect_state "child zip: screenshot is the chosen image" "same" \
            "$(cmp -s "$work/shot.png" "$root/tests/e2e/assets/whitelabel-e2e-screenshot.png" && echo same || echo different)"

        echo "== WordPress: child theme (activation on a throwaway WordPress)"
        tw_up=1
        "${tw[@]}" up -d --wait db wordpress >/dev/null 2>&1
        tw_cid="$("${tw[@]}" ps -q wordpress)"
        for _ in $(seq 60); do
            [[ "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8085/wp-admin/install.php)" == 200 ]] && break
            sleep 2
        done
        twp core install --url=http://localhost:8085 --title=Throwaway --admin_user=admin \
            --admin_password=throwaway-local-123 --admin_email=admin@example.invalid --skip-email >/dev/null
        twp theme install /pkg/yootheme_wp.zip --activate >/dev/null
        twp eval 'set_theme_mod("config", wp_json_encode(["whitelabel_e2e_parent" => "E2E-PARENT"]));' >/dev/null
        docker cp "$root/dist/wordpress/white-label" "$tw_cid":/var/www/html/wp-content/plugins/white-label
        docker cp "$child_zip" "$tw_cid":/var/www/html/child.zip
        docker exec "$tw_cid" chown -R 33:33 /var/www/html/wp-content/plugins/white-label /var/www/html/child.zip
        twp plugin activate white-label >/dev/null
        twp option update whitelabel "{\"brand\":\"${brand}\"}" --format=json >/dev/null
        twp theme install /var/www/html/child.zip >/dev/null
        docker exec "$tw_cid" rm -f /var/www/html/child.zip
        twp theme activate "$slug" >/dev/null
        # after_switch_theme fires on the next request: YOOtheme then copies the parent's theme mods.
        front="$(curl -s -o "$work/front.html" -w '%{http_code}' http://localhost:8085/)"
        tw_state="$(twp eval 'echo wp_json_encode(["stylesheet" => get_stylesheet(), "template" => get_template(), "name" => wp_get_theme()->get("Name"), "config" => json_decode((string) get_theme_mod("config", "{}"), true)["whitelabel_e2e_parent"] ?? null]);' | tail -1)"
        expect_state "throwaway: child theme active on YOOtheme" "$slug|yootheme|$brand" \
            "$(json_field "$tw_state" stylesheet)|$(json_field "$tw_state" template)|$(json_field "$tw_state" name)"
        expect_state "throwaway: YOOtheme copied the theme settings to the child" "E2E-PARENT" "$(json_field "$tw_state" config)"
        expect_state "throwaway: front page renders with YOOtheme's assets" "200|yes" \
            "$front|$(grep -q 'wp-content/themes/yootheme/' "$work/front.html" && echo yes || echo no)"
        run child-throwaway.e2e.js wordpress-child-throwaway -e "s#BRAND_VALUE#${brand}#g" -e "s#SLUG_VALUE#${slug}#g"
        "${tw[@]}" down -v --remove-orphans >/dev/null 2>&1
        tw_up=0
    else
        result "child zip: downloaded" fail "no zip at $child_zip"
    fi

    echo "== WordPress: plugin off"
    # wp-cli runs in a throwaway container and can fail transiently; verify, retry once, else abort.
    for _ in 1 2; do
        wp plugin deactivate white-label >/dev/null || true
        [[ "$(wp plugin get white-label --field=status | tail -1)" == inactive ]] && break
    done
    if [[ "$(wp plugin get white-label --field=status | tail -1)" != inactive ]]; then
        echo "e2e: plugin did not deactivate" >&2
        exit 2
    fi
    run inactive.e2e.js wordpress-inactive

    echo "== WordPress: uninstall"
    before="$(wp_fixture leftovers)"
    wp plugin uninstall white-label --deactivate >/dev/null
    left="$(wp_fixture leftovers)"
    expect_state "uninstall: option and generated files removed" "false|false" "$(json_field "$left" option)|$(json_field "$left" dir)"
    # Only our key leaves YOOtheme's shared storage; every other entry stays.
    expect_state "uninstall: only our key removed from YOOtheme storage" \
        "true|false|$(( $(json_field "$before" storage_size) - 1 ))" "$(json_field "$before" storage)|$(json_field "$left" storage)|$(json_field "$left" storage_size)"
    echo
fi

if [[ "$target" == joomla || "$target" == all ]]; then
    j_cid="$(container joomla)"
    echo "== Joomla: build and install"
    "$root/bin/build.sh" joomla >/dev/null
    docker cp "$root/dist/whitelabel-joomla-0.0.0-dev.zip" "$j_cid":/tmp/whitelabel-joomla.zip
    joomla_cli extension:install --path=/tmp/whitelabel-joomla.zip | grep -o 'Extension installed successfully' || { echo "e2e: Joomla install failed" >&2; exit 2; }
    docker exec "$j_cid" rm -f /tmp/whitelabel-joomla.zip
    docker cp "$root/tests/e2e/thirdparty" "$j_cid":/var/www/html/plugins/system/whitelabel/modules/e2e-thirdparty
    docker exec "$j_cid" chown -R www-data:www-data /var/www/html/plugins/system/whitelabel/modules/e2e-thirdparty
    info="$(joomla_fixture reset)"
    theme_id="$(json_field "$info" theme_id)"
    ext_id="$(json_field "$info" extension_id)"
    echo "theme style $theme_id, plugin $ext_id"
    echo

    run joomla-admin.e2e.js joomla-agency -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"

    j_pass="$(node -e 'process.stdout.write(require("crypto").randomBytes(18).toString("base64url") + "aA1")')"
    joomla_cli user:delete --username="$j_user" >/dev/null || true
    # Administrator group: may edit templates (opens the customizer), is not a Super User.
    joomla_cli user:add --username="$j_user" --name="White Label e2e" --password="$j_pass" \
        --email=whitelabel-e2e@example.invalid --usergroup=Administrator >/dev/null
    run joomla-client.e2e.js joomla-client -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#CLIENT_USER#${j_user}#" -e "s#CLIENT_PASSWORD#${j_pass}#"

    echo "== Joomla: save guard"
    joomla_fixture sentinel >/dev/null
    tamper_j=(-e "s#BASE_URL#http://localhost:8090#" -e "s#THEME_ID#${theme_id}#g")
    run tamper.e2e.js joomla-tamper-client "${tamper_j[@]}" -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#LEGIT_VALUE#client-change#" -e "s#LABEL#client#g" -e "s#EXPECT_KEY#absent#g"
    state="$(joomla_fixture state)"
    # The client has installer rights, so without the guard YOOtheme would write E2E-ATTACK to the update site.
    expect_state "guard: client cannot change protected keys or the update-site key" \
        "false|client-change|key=E2E-MARKER" "$(json_field "$state" webp)|$(json_field "$state" cmonitor)|$(json_field "$state" site_key)"
    expect_state "guard: client cannot change a third-party field in a hidden panel" "E2E-SENTINEL" "$(json_field "$state" thirdparty)"
    log_checks "$j_cid" joomla
    run tamper.e2e.js joomla-tamper-agency "${tamper_j[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-change#" -e "s#LABEL#agency control#g" -e "s#EXPECT_KEY#present#g"
    state="$(joomla_fixture state)"
    expect_state "guard: agency (control) changes protected keys and the update-site key" \
        "true|agency-change|key=E2E-ATTACK" "$(json_field "$state" webp)|$(json_field "$state" cmonitor)|$(json_field "$state" site_key)"
    expect_state "guard: agency (control) changes the third-party field" "E2E-ATTACK" "$(json_field "$state" thirdparty)"
    echo

    # Before the plugin-options tamper below: it leaves the plugin checked out by the client, which
    # keeps the agency out of the options form.
    echo "== Joomla: logo and icon"
    docker exec "$j_cid" mkdir -p /var/www/html/images/whitelabel-e2e
    for f in logo icon; do docker cp "$root/tests/e2e/assets/whitelabel-e2e-$f.png" "$j_cid":/var/www/html/images/whitelabel-e2e/$f.png; done
    docker exec "$j_cid" chown -R www-data:www-data /var/www/html/images/whitelabel-e2e
    joomla_fixture quickicon_on >/dev/null
    run joomla-images.e2e.js joomla-images -e "s#BRAND_VALUE#${brand}#g" -e "s#THEME_ID#${theme_id}#g" -e "s#EXTENSION_ID#${ext_id}#g"
    joomla_fixture quickicon_off >/dev/null
    echo

    echo "== Joomla: saves outside the customizer"
    joomla_fixture sentinel >/dev/null
    style_j=(-e "s#THEME_ID#${theme_id}#g")
    run joomla-style-tamper.e2e.js joomla-style-client "${style_j[@]}" -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#LEGIT_VALUE#client-form#" -e "s#LABEL#client#g"
    state="$(joomla_fixture state)"
    expect_state "style form: client cannot change protected keys, legitimate change saved" \
        "false|E2E-SENTINEL|client-form" "$(json_field "$state" webp)|$(json_field "$state" thirdparty)|$(json_field "$state" cmonitor)"
    run joomla-style-tamper.e2e.js joomla-style-agency "${style_j[@]}" -e "s#LOGIN_USER#admin#" -e "s#LOGIN_PASSWORD#yootheme-local-123#" -e "s#LEGIT_VALUE#agency-form#" -e "s#LABEL#agency control#g"
    state="$(joomla_fixture state)"
    expect_state "style form: agency (control) changes protected keys" \
        "true|E2E-ATTACK|agency-form" "$(json_field "$state" webp)|$(json_field "$state" thirdparty)|$(json_field "$state" cmonitor)"
    run joomla-plugin-tamper.e2e.js joomla-plugin-client -e "s#LOGIN_USER#${j_user}#" -e "s#LOGIN_PASSWORD#${j_pass}#" -e "s#EXTENSION_ID#${ext_id}#g"
    state="$(joomla_fixture state)"
    expect_state "plugin options: hide_technical unchanged after the client's attempt" "1" "$(json_field "$state" hide_technical)"
    echo

    echo "== Joomla: plugin off"
    joomla_cli extension:disable "$ext_id" >/dev/null
    run joomla-inactive.e2e.js joomla-inactive

    echo "== Joomla: uninstall"
    before="$(joomla_fixture storage)"
    joomla_cli extension:remove "$ext_id" >/dev/null
    left="$(joomla_fixture storage)"
    expect_state "uninstall: only our key removed from YOOtheme storage" \
        "true|false|$(( $(json_field "$before" storage_size) - 1 ))" "$(json_field "$before" storage)|$(json_field "$left" storage)|$(json_field "$left" storage_size)"
    if docker exec "$j_cid" test -e /var/www/html/cache/whitelabel; then
        result "uninstall: cache/whitelabel removed" fail "directory still present"
    else
        result "uninstall: cache/whitelabel removed" pass
    fi
    echo
fi

exit "$failed"
