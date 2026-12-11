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
- **Settings:** the settings page requires the agency capability (default `manage_options`) and a
  nonce. Values are validated (length, `https` URL). Constants in `wp-config.php` override them.
- **Output:** the brand name reaches inline CSS and an inline script only after escaping
  (`json_encode` with `JSON_HEX_*`, CSS string escaping).
- **Secrets:** the plugin never reads, logs or exports the YOOtheme API key; the guard copies the
  stored value back without inspecting it. It sets no cookies and makes no external requests.
