# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [0.2.0] - 2026-12-11

### Added

- **Logo:** an image from the site's media replaces the customizer sidebar logo (up to 40 px high).
  The brand name stays its accessible name. Without a logo, the brand name shows as before.
- **Admin icon:** an image from the site's media replaces YOOtheme's icon, as a mask in the admin's
  text colour: on WordPress the admin menu item and the admin bar button, on Joomla the administrator
  menu item and the control-panel quick icon.
- WordPress picks both images in the media library; Joomla uses image fields. Only the site's own
  media is accepted, never a URL. New lock constants `WHITELABEL_LOGO` and `WHITELABEL_ICON`.
- `bin/audit` checks the markup the logo and icon depend on.

## [0.1.0] - 2026-12-11

First release, for WordPress and Joomla.

### Added

- **Rebranding** of the YOOtheme customizer for every user: customizer name, sidebar logo (with an
  accessible name), the "YOOtheme Help" string in every locale YOOtheme ships, and an optional help URL.
- **WordPress:** the admin menu item and the admin bar button show the brand. Settings live under
  Settings → White Label.
- **Joomla:** the admin menu item and the "System - YOOtheme Framework" plugin name show the brand.
  Settings live in the plugin's options form.
- **Client view:** users who can open the customizer but are not the agency no longer see API Key,
  Advanced (with Image Quality), System Check, About, or YOOtheme's help videos and links.
- **Save guard:** when a client saves, the settings of those hidden panels, including fields other
  extensions add to them, keep their stored values. A tampered save request cannot change them.
- **Locks:** every setting can be fixed with a `WHITELABEL_*` constant (`wp-config.php`, or Joomla's
  `defines.php`).
- **`bin/audit`:** checks a new YOOtheme release against the plugin's assumptions before you support it.
- **Security:** the YOOtheme API key is no longer sent to a client's browser; on Joomla, the template
  style form is guarded too, and only the agency can change the plugin's options (both CMSs).
- Uninstall removes the plugin's settings and generated files; the theme config is never touched.

Tested with YOOtheme Pro 5.0.56 on WordPress 7.1 and Joomla 6.2, PHP 8.4.
