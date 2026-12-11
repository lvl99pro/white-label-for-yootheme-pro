# White Label for YOOtheme Pro

Shows your agency's brand instead of "YOOtheme" in the WordPress and Joomla admin and in the YOOtheme
customizer, and hides technical panels from clients. Open source (MIT).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

- **Status:** 0.1.0. Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Required | Tested |
|---|---|---|
| YOOtheme Pro | 5.0.x | 5.0.56 |
| WordPress | 6.4 or newer | 7.1 |
| Joomla | 6 | 6.2 |
| PHP | 8.1 or newer | 8.4 (8.1 checked statically only) |

## Install

- **WordPress:** Plugins → Add New → Upload Plugin, choose `whitelabel-wordpress-<version>.zip`, then
  activate. Set the brand under Settings → White Label.
- **Joomla:** System → Install → Extensions, upload `whitelabel-joomla-<version>.zip`. The plugin is
  installed disabled: enable "System - White Label for YOOtheme Pro" in System → Plugins and set the
  brand in its options.

Without YOOtheme Pro active, the plugin does nothing (WordPress shows an admin notice).

## What it does

| For | Change |
|---|---|
| Everyone | Customizer name, logo (with accessible name) and the "YOOtheme Help" string show the brand, in every locale YOOtheme ships (e.g. German: "Acme Hilfe"). Optional help URL. |
| Everyone | Optional **logo** image in place of the customizer sidebar logo (up to 40 px high; the brand stays its accessible name). |
| Everyone, WordPress | Admin menu item and admin bar button; optional **admin icon** for both. |
| Agency, WordPress | **Child theme** download: Appearance → Themes shows your brand, author and screenshot instead of YOOtheme. |
| Everyone, Joomla | Admin menu item (`mod_yootheme_link`) and the plugin name "System - YOOtheme Framework" in the Plugins and Extensions lists; optional **admin icon** for the menu item and the quick icon. |
| Clients only | API Key, Advanced (with Image Quality), System Check and About are removed from the customizer, and so are YOOtheme's help videos and links. |
| Clients only | **Save guard:** when a client saves, the keys owned by those panels are reset to their stored values. A tampered save request cannot change the API key or image settings, nor fields that other extensions add to those panels (e.g. YOOedge Images' `edge_images`). |

A **client** is a user who can open the customizer but is not the agency:

| | Can open the customizer | Agency (sees everything) |
|---|---|---|
| WordPress | `edit_theme_options` | `manage_options` (default) |
| Joomla | `core.edit` on `com_templates` | `core.admin`, i.e. Super Users (default) |

### Who can be a client

The plugin protects the agency's settings from users who can edit the theme. It cannot protect them
from users who can manage extensions, because those users can switch the plugin off. So a client must
**not** be able to install, activate or configure extensions:

- **WordPress:** give clients `edit_theme_options` without `activate_plugins`, `install_plugins` or
  `manage_options` (for example an Editor with that one extra capability).
- **Joomla:** the default Manager group cannot open the customizer, and the Administrator group can
  manage extensions. Create a group that may log in to the administrator and has `core.manage` and
  `core.edit` on Templates only. (The e2e suite uses the Administrator group, which also shows that the
  plugin refuses option changes from it; this recommended group is not covered by the suite.)
- In both cases, lock the critical settings with constants (below), at least `WHITELABEL_HIDE_TECHNICAL`.

**Known limit: scripts.** YOOtheme lets anyone who can open the customizer add JavaScript to the site
(Settings → Scripts, and code in builder elements). A client with bad intent could use it against the
agency's own logged-in session. Give customizer access only to clients you trust with the site's code.

## Settings

- WordPress: Settings → White Label (agency only).
- Joomla: System → Plugins → "System - White Label for YOOtheme Pro" (Super Users).

**Logo and admin icon** come from the site's own media, never from a URL, so the admin makes no
third-party request:
- WordPress: chosen in the media library (the setting stores the attachment ID). PNG, JPEG, GIF or
  WebP; WordPress does not accept SVG uploads by default.
- Joomla: the plugin's image fields (a file under `images/`). SVG works too.
- The icon is used as a **mask**: only its shape counts, painted in the admin's text colour, so hover,
  active and dark colour schemes keep working. Use a square image with a transparent background.

**Child theme (WordPress):** Appearance → Themes reads the theme's own files, so the plugin cannot
rename YOOtheme there without breaking its updates. Instead, Settings → White Label builds a child
theme of YOOtheme named after the brand, with an optional author, author URL and screenshot:
1. Save the brand (and the child-theme fields), then click **Download child theme**.
2. Install the zip in Appearance → Themes → Add New → Upload Theme, and activate it.
3. On first activation YOOtheme copies the current theme settings, menus and widgets to the child, so
   the site stays the same. YOOtheme keeps updating as the parent theme.

The plugin never writes to `wp-content/themes` nor switches themes. The download is refused while a
theme folder with the same name exists. WordPress still shows "This is a child theme of YOOtheme" in
the theme details. Uninstalling the plugin leaves the child theme in place; it only needs YOOtheme.

Every field can be locked with constants: in `wp-config.php` on WordPress, and in `defines.php` /
`administrator/defines.php` on Joomla:

```php
define('WHITELABEL_NAME', 'Acme Studio');
define('WHITELABEL_HELP_URL', 'https://help.acme.example/');
define('WHITELABEL_HIDE_TECHNICAL', true);
define('WHITELABEL_HIDE_HELP', true);
define('WHITELABEL_AGENCY_CAP', 'manage_options'); // server-only; Joomla: an ACL action, e.g. 'core.admin'
define('WHITELABEL_LOGO', '42');                    // WordPress: attachment ID; Joomla: 'images/acme/logo.svg'
define('WHITELABEL_ICON', '43');                    // same format as WHITELABEL_LOGO
define('WHITELABEL_THEME_AUTHOR', 'Acme Studio');   // WordPress child theme
define('WHITELABEL_THEME_URI', 'https://acme.example/');
define('WHITELABEL_THEME_SCREENSHOT', '44');        // attachment ID
define('WHITELABEL_HIDE_SETTINGS', true);           // WordPress: hide the settings page entirely
```

Not renamed, by design:
- folders, slugs, CSS prefixes and the update endpoint, because renaming them breaks updates;
- anything on the front end, because YOOtheme prints no "powered by";
- on Joomla, the template name in the Templates list (Joomla does not translate it) and the titles
  "YOOtheme - Default" and "YOOtheme Link" (database rows you rename once in the admin).

**How the guard works:**
- **Which keys:** when anyone opens the customizer, the plugin reads the hidden panels, including fields
  other extensions add at `customizer.init` priority -10 or higher, and stores their key names in
  YOOtheme's storage (in the database). The guard protects those keys plus a fixed list. An extension
  that adds fields at a priority below -15 is not seen.
- **Where:** YOOtheme's customizer save, and on Joomla also the template style form (`com_templates`).
- **The API key** is removed from the customizer data that a client's browser receives.
- **Settings:** only the agency can change the plugin's own settings (WordPress: also through
  `options.php`; Joomla: the plugin options form).

## Development

```bash
composer install
composer check          # Pint, PHPStan level 8, Pest unit tests
bin/build.sh all 0.1.0  # dist/whitelabel-{wordpress,joomla}-0.1.0.zip
bin/audit <dir>         # check an unpacked YOOtheme release before supporting it (exit 1 = drift)
tests/e2e/run.sh        # browser checks on the page-builder sandbox (WordPress :8080, Joomla :8090)
```

`tests/e2e/run.sh [wordpress|joomla|all]` does the following on each CMS:
1. builds and installs the plugin;
2. runs the checks (101 in total): agency, client, a tampered save as client and the same as agency
   for control (including a field added by a stand-in third-party module, `tests/e2e/thirdparty/`),
   the API key kept out of the client's page, on Joomla the template style form and the plugin
   options, a German locale (WordPress), logo and admin icon, the WordPress child theme, plugin off,
   then uninstall;
3. restores the theme config and, on Joomla, the YOOtheme update-site key and the YOOtheme quick
   icon module (published only for the icon check), deletes the test user, the test images and
   removes the plugin.

The child theme is downloaded on the sandbox but installed and activated only on a **throwaway
WordPress** (`tests/e2e/throwaway/`, port 8085), started for the run and removed with its volumes:
switching themes on the shared sandbox would disturb other sessions.

The sandbox is shared: while it runs, admins there see the test brand. Do not run it while another
suite saves the same customizer (e.g. Layout Sync's e2e): concurrent saves make the tamper checks
fail. A script that returns no results at all (a stalled browser) is run once more and logged as
`RETRY`; assertion failures are never retried.

### Supporting a new YOOtheme release

Unpack both packages and run `bin/audit` on each. It reports, as one JSON line per check:
- menu items and panels the plugin hides that no longer exist, and new sub-panels;
- theme config keys in the hidden panels that differ from `ProtectedKeys::CONFIG_KEYS`;
- translator keys containing "YOOtheme" that are neither replaced (`Strings::TEMPLATES`) nor
  reviewed (`Strings::LEFT_ALONE`);
- `customizer.init` and `config.save` listener priorities that would break the -15 / +10 assumptions;
- the markup the logo and icon CSS targets (`yo-sidebar-logo`, the WordPress menu item and admin bar
  node, Joomla's `yo-quicklink-*` classes);
- on WordPress, YOOtheme's copy of the theme settings to a new child theme (`CopyThemeConfig`).

It includes the release's `customizer.php`, so run it only on packages downloaded from YOOtheme.

Before pushing, also run:

```bash
opengrep scan --config p/php --config p/secrets --config p/xss --config p/owasp-top-ten \
  --config p/default --exclude vendor --exclude dist modules tests bin build
```

- `p/javascript` currently fails to load in opengrep 1.x (invalid YAML from the registry). `p/xss` and
  `p/owasp-top-ten` cover the JavaScript files instead.
- `p/default` reports known false positives, all reviewed:
  - `unlink-use` in `AtomicFile`, `SettingsPage` (the child-theme zip) and `uninstall.php`: each path is
    a temp file the plugin just created or a file it generated in its own folder;
  - `symfony-non-literal-redirect` in `SettingsPage` (the redirect always targets `admin_url()`);
  - `unlink-use` / `exec-use` in tests and e2e fixtures (temp dirs, the audit run).

`gitleaks` runs as a pre-commit hook (`.pre-commit-config.yaml`).

## Layout

```
modules/whitelabel/            core, platform-neutral (Settings, CustomizerPruner, PanelFields, SaveGuard, Strings, LogoAssets)
modules/whitelabel-wordpress/  WordPress adapter (platform, settings page, theme name)
modules/whitelabel-joomla/     Joomla adapter (platform, generated admin language file)
build/wordpress/               plugin entry and uninstall files
build/joomla/                  plugin manifest (options form), service provider, extension class, uninstall script
bin/                           build.sh, audit
stubs/                         signatures for PHPStan (no YOOtheme code)
tests/Unit/                    Pest, pure PHP
tests/Fixtures/release/        synthetic YOOtheme release layout for the audit tests
tests/e2e/                     playwright-cli checks + wp-cli and Joomla fixtures
```

## License

MIT (GPL-compatible, so it can be combined with WordPress and Joomla); see `LICENSE`. Releases up
to 0.3.1 were published under GPL-2.0-or-later and stay available under it. YOOtheme Pro is not
included; see `NOTICE`.
