<?php
// Removes the plugin's own data: its option and generated files (translator strings, protected keys).
// Theme config is untouched.

defined('WP_UNINSTALL_PLUGIN') || exit();

delete_option('whitelabel');

$dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
foreach (array_merge(glob($dir . '/strings-*.json') ?: [], glob($dir . '/protected-keys.json') ?: []) as $file) {
    unlink($file);
}
if (is_dir($dir)) {
    @rmdir($dir);
}
