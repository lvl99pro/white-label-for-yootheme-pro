# White Label for YOOtheme Pro

Shows your agency's brand instead of "YOOtheme" in the WordPress admin and in the YOOtheme
customizer, and hides technical panels from clients. Open source (GPL-2.0-or-later).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

- **Spec:** [`../docs/specs/white-label.md`](../docs/specs/white-label.md)
- **Status:** M0 (WordPress) done. Joomla is M1; the feasibility spike already ran on Joomla 6.

## What it does

| For | Change |
|---|---|
| Everyone | WordPress admin menu item, admin bar button, customizer name, logo (with accessible name) and the "YOOtheme Help" string show the brand. Optional help URL. |
| Clients only | API Key, Advanced (with Image Quality), System Check and About are removed from the customizer, and so are YOOtheme's help videos and links. |
| Clients only | **Save guard:** when a client saves, the keys owned by those panels are reset to their stored values. A tampered save request cannot change the API key or image settings. |

A **client** is a user who can open the customizer (`edit_theme_options`) but lacks the agency
capability (`manage_options` by default). Administrators see everything.

## Settings

Settings → White Label (agency only). Every field can be locked in `wp-config.php`:

```php
define('WHITELABEL_NAME', 'Acme Studio');
define('WHITELABEL_HELP_URL', 'https://help.acme.example/');
define('WHITELABEL_HIDE_TECHNICAL', true);
define('WHITELABEL_HIDE_HELP', true);
define('WHITELABEL_AGENCY_CAP', 'manage_options'); // server-only setting
define('WHITELABEL_HIDE_SETTINGS', true);           // hide the settings page entirely
```

Not renamed, by design: folders, slugs, CSS prefixes, the update endpoint (renaming them breaks
updates), and anything on the front end (YOOtheme prints no "powered by").

## Development

```bash
composer install
composer check          # Pint, PHPStan level 8, Pest unit tests
bin/build.sh 0.1.0      # dist/whitelabel-wordpress-0.1.0.zip
tests/e2e/run.sh        # browser checks on the page-builder sandbox (WordPress :8080)
```

`tests/e2e/run.sh` builds and installs the plugin, runs 29 checks (agency, client, a tampered save
as client and as agency for control, plugin off), then restores the theme config, deletes the test
user and removes the plugin. The sandbox is shared: while it runs, admins there see the test brand.

Before pushing, also run:

```bash
opengrep scan --config p/php --config p/secrets --config p/xss --config p/owasp-top-ten \
  --config p/default --exclude vendor --exclude dist modules tests bin build
```

- `p/javascript` currently fails to load in opengrep 1.x (invalid YAML from the registry). `p/xss` and
  `p/owasp-top-ten` cover the JavaScript files instead.
- `p/default` reports 4 known false positives:
  - 3× `unlink-use` (fixed paths: the plugin's own uploads folder and a random temp file);
  - 1× `symfony-non-literal-redirect` (the private `redirect()` always targets `admin_url()`).

`gitleaks` runs as a pre-commit hook (`.pre-commit-config.yaml`).

## Layout

```
modules/whitelabel/            core, platform-neutral (Settings, CustomizerPruner, SaveGuard, Strings, LogoAssets)
modules/whitelabel-wordpress/  WordPress adapter (platform, settings page, theme name)
build/wordpress/               plugin entry and uninstall files
stubs/                         signatures for PHPStan (no YOOtheme code)
tests/Unit/                    Pest, pure PHP
tests/e2e/                     playwright-cli checks + wp-cli fixtures
```
