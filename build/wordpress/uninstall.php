<?php
// Removes the plugin's own data: its option, its generated translator files and its key in YOOtheme's
// storage. Theme config is untouched.

defined('WP_UNINSTALL_PLUGIN') || exit();

delete_option('whitelabel');

// The derived protected keys live in YOOtheme's storage (option `yootheme`, JSON).
$storage = json_decode((string) get_option('yootheme', ''), true);
if (is_array($storage) && array_key_exists('whitelabel_protected_keys', $storage)) {
    unset($storage['whitelabel_protected_keys']);
    update_option('yootheme', json_encode($storage, JSON_UNESCAPED_SLASHES), false);
}

$dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
foreach (glob($dir . '/strings-*.json') ?: [] as $file) {
    unlink($file);
}
if (is_dir($dir)) {
    @rmdir($dir);
}
