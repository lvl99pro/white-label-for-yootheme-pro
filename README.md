# White Label for YOOtheme Pro

Shows your agency's brand instead of "YOOtheme" in the WordPress and Joomla admin and in the YOOtheme
customizer, and hides technical panels from clients. Open source (GPL-2.0-or-later).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

- **Spec:** [`../docs/specs/white-label.md`](../docs/specs/white-label.md)
- **Status:** M0 (WordPress) and M1 (Joomla 6) done. M2 (release audit, other locales) is open.

## What it does

| For | Change |
|---|---|
| Everyone | Customizer name, logo (with accessible name) and the "YOOtheme Help" string show the brand. Optional help URL. |
| Everyone, WordPress | Admin menu item and admin bar button. |
| Everyone, Joomla | Admin menu item (`mod_yootheme_link`) and the plugin name "System - YOOtheme Framework" in the Plugins and Extensions lists. |
| Clients only | API Key, Advanced (with Image Quality), System Check and About are removed from the customizer, and so are YOOtheme's help videos and links. |
| Clients only | **Save guard:** when a client saves, the keys owned by those panels are reset to their stored values. A tampered save request cannot change the API key or image settings. |

A **client** is a user who can open the customizer but is not the agency:

| | Can open the customizer | Agency (sees everything) |
|---|---|---|
| WordPress | `edit_theme_options` | `manage_options` (default) |
| Joomla | `core.edit` on `com_templates` | `core.admin`, i.e. Super Users (default) |

On Joomla the default Manager group cannot open the customizer; give clients the Administrator group
or `core.edit` on Templates.

## Settings

- WordPress: Settings → White Label (agency only).
- Joomla: System → Plugins → "System - White Label for YOOtheme Pro" (Super Users).

Every field can be locked with constants: in `wp-config.php` on WordPress, and in `defines.php` /
`administrator/defines.php` on Joomla:

```php
define('WHITELABEL_NAME', 'Acme Studio');
define('WHITELABEL_HELP_URL', 'https://help.acme.example/');
define('WHITELABEL_HIDE_TECHNICAL', true);
define('WHITELABEL_HIDE_HELP', true);
define('WHITELABEL_AGENCY_CAP', 'manage_options'); // server-only; Joomla: an ACL action, e.g. 'core.admin'
define('WHITELABEL_HIDE_SETTINGS', true);           // WordPress: hide the settings page entirely
```

Not renamed, by design:
- folders, slugs, CSS prefixes and the update endpoint, because renaming them breaks updates;
- anything on the front end, because YOOtheme prints no "powered by";
- on Joomla, the template name in the Templates list (Joomla does not translate it) and the titles
  "YOOtheme - Default" and "YOOtheme Link" (database rows you rename once in the admin).

**Known limit:** fields that other extensions add to a hidden panel, such as YOOedge Images'
`edge_images` in Advanced, are hidden from clients but not yet protected by the save guard (M2).

## Development

```bash
composer install
composer check          # Pint, PHPStan level 8, Pest unit tests
bin/build.sh all 0.1.0  # dist/whitelabel-{wordpress,joomla}-0.1.0.zip
tests/e2e/run.sh        # browser checks on the page-builder sandbox (WordPress :8080, Joomla :8090)
```

`tests/e2e/run.sh [wordpress|joomla|all]` does the following on each CMS:
1. builds and installs the plugin;
2. runs the checks (55 in total): agency, client, a tampered save as client and the same as agency
   for control, then plugin off;
3. restores the theme config and, on Joomla, the YOOtheme update-site key, deletes the test user and
   removes the plugin.

The sandbox is shared: while it runs, admins there see the test brand.

Before pushing, also run:

```bash
opengrep scan --config p/php --config p/secrets --config p/xss --config p/owasp-top-ten \
  --config p/default --exclude vendor --exclude dist modules tests bin build
```

- `p/javascript` currently fails to load in opengrep 1.x (invalid YAML from the registry). `p/xss` and
  `p/owasp-top-ten` cover the JavaScript files instead.
- `p/default` reports 2 known false positives:
  - 1× `unlink-use` in `AtomicFile` (the path is a random temp file the plugin just created);
  - 1× `symfony-non-literal-redirect` (the private `redirect()` always targets `admin_url()`).

`gitleaks` runs as a pre-commit hook (`.pre-commit-config.yaml`).

## Layout

```
modules/whitelabel/            core, platform-neutral (Settings, CustomizerPruner, SaveGuard, Strings, LogoAssets)
modules/whitelabel-wordpress/  WordPress adapter (platform, settings page, theme name)
modules/whitelabel-joomla/     Joomla adapter (platform, generated admin language file)
build/wordpress/               plugin entry and uninstall files
build/joomla/                  plugin manifest (options form), service provider, extension class
stubs/                         signatures for PHPStan (no YOOtheme code)
tests/Unit/                    Pest, pure PHP
tests/e2e/                     playwright-cli checks + wp-cli and Joomla fixtures
```
