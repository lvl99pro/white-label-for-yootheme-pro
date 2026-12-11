# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Once the repository is published, use its private vulnerability reporting: "Security" tab, then
  "Report a vulnerability".
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **Hiding is not access control.** Removing panels from the customizer only changes what a client
  sees. The control is the save guard: on YOOtheme's `config.save` filter (priority +10, before
  YOOtheme's own filters) the keys of hidden panels are reset to their stored values when the user
  is a client. A report that a client can change a protected key is in scope.
- **Who is protected against:** clients who can edit the theme but cannot manage extensions. A user
  who can deactivate, uninstall or configure plugins can always switch the guard off; that is out of
  scope (see "Who can be a client" in the README).
- **Known limit:** YOOtheme lets every customizer user add JavaScript (Settings → Scripts, builder
  code). Abusing that against the agency's session is a YOOtheme-level risk, not a guard bypass.
- **Save paths guarded:** YOOtheme's customizer save (`config.save`) and, on Joomla, the template style
  form (`onExtensionBeforeSave`, context `com_templates.style`).
- **Protected keys** are a fixed list plus the keys of every field in the hidden panels, read from the
  customizer config (including fields other extensions add at `customizer.init` priority -10 or
  higher) and stored in YOOtheme's storage, in the database.
- **Settings:** on WordPress the settings page requires the agency capability (default
  `manage_options`) and a nonce, and a `pre_update_option` filter refuses changes through
  `options.php` from anyone else; on Joomla, saving the plugin options requires the agency ACL action
  (default `core.admin`).
  Values are validated (length, `https` URL). `WHITELABEL_*` constants override them.
- **Output:** the brand name reaches inline CSS and an inline script only after escaping
  (`json_encode` with `JSON_HEX_*`, CSS string escaping).
- **Secrets:** YOOtheme puts the API key in the customizer data it sends to the browser; for clients,
  the plugin removes it before the page is printed. The plugin never logs or exports the key; the guard
  copies the stored value back without inspecting it. It sets no cookies and makes no external
  requests.
