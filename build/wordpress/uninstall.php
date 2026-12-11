<?php
// Removes the plugin's own data: its option and generated translator files. Theme config is untouched.

defined('WP_UNINSTALL_PLUGIN') || exit();

delete_option('whitelabel');

$dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
foreach (glob($dir . '/strings-*.json') ?: [] as $file) {
    unlink($file);
}
if (is_dir($dir)) {
    @rmdir($dir);
}
