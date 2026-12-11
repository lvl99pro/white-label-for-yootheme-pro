<?php

// e2e fixtures, run with `wp eval-file` inside the sandbox (no declare(strict_types): eval-file
// rejects it). First argument:
//   reset    - back up the theme config once, remove plugin settings, files and the test client
//   client   - (re)create the test client (editor + edit_theme_options); prints {"user","password"}
//   sentinel - write known values for protected keys (one owned by the e2e third-party field)
//   state    - print the protected sentinels and the last legitimate change from the theme config
//   locale   - set the test client's locale to de_DE
//   media    - import the e2e logo, icon and screenshot (copied to ABSPATH by run.sh); prints their IDs
//   cleanup  - restore the theme config from the backup, remove settings, files and the test client
//
// The sandbox is shared with other sessions: only the plugin's own option, its uploads folder, the
// user `whitelabel_e2e_client`, the e2e media items (file names `whitelabel-e2e-*`) and the theme
// config (restored byte for byte) are touched.

const WL_E2E_USER = 'whitelabel_e2e_client';
const WL_E2E_BACKUP = 'whitelabel_e2e_config_backup';

require_once ABSPATH . 'wp-admin/includes/user.php';

$mode = $args[0] ?? 'reset';

$deleteClient = static function (): void {
    $user = get_user_by('login', WL_E2E_USER);
    if ($user) {
        wp_delete_user($user->ID);
    }
};

$clearPlugin = static function (): void {
    delete_option('whitelabel');
    $dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
    foreach (glob($dir . '/*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($dir)) {
        rmdir($dir);
    }
};

$deleteMedia = static function (): void {
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
        'meta_query' => [['key' => '_wp_attached_file', 'value' => 'whitelabel-e2e-', 'compare' => 'LIKE']]]);
    foreach ($ids as $id) {
        wp_delete_attachment($id, true);
    }
};

$config = static function (): array {
    $c = json_decode((string) get_theme_mod('config', '{}'), true);

    return is_array($c) ? $c : [];
};

switch ($mode) {
    case 'reset':
        if (get_option(WL_E2E_BACKUP) === false) {
            add_option(WL_E2E_BACKUP, ['config' => get_theme_mod('config', null)], '', false);
        }
        $clearPlugin();
        $deleteClient();
        $deleteMedia();
        echo json_encode(['ok' => true]);
        break;

    case 'media':
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $deleteMedia();
        $ids = [];
        foreach (['logo', 'icon', 'screenshot'] as $name) {
            // media_handle_sideload moves the file: hand it a copy.
            $tmp = wp_tempnam("whitelabel-e2e-{$name}.png");
            copy(ABSPATH . "whitelabel-e2e-{$name}.png", $tmp);
            $id = media_handle_sideload(['name' => "whitelabel-e2e-{$name}.png", 'tmp_name' => $tmp], 0);
            $ids[$name] = is_wp_error($id) ? $id->get_error_message() : $id;
        }
        echo json_encode($ids);
        break;

    case 'client':
        $deleteClient();
        $password = wp_generate_password(24, false);
        $id = wp_insert_user(['user_login' => WL_E2E_USER, 'user_pass' => $password, 'role' => 'editor', 'user_email' => 'whitelabel-e2e@example.invalid']);
        if (is_wp_error($id)) {
            echo json_encode(['error' => $id->get_error_message()]);
            break;
        }
        (new WP_User($id))->add_cap('edit_theme_options');
        echo json_encode(['user' => WL_E2E_USER, 'password' => $password]);
        break;

    case 'sentinel':
        $c = $config();
        $c['yootheme_apikey'] = 'E2E-SENTINEL';
        $c['webp'] = false;
        $c['whitelabel_e2e_field'] = 'E2E-SENTINEL';
        set_theme_mod('config', json_encode($c, JSON_UNESCAPED_SLASHES));
        echo json_encode(['ok' => true]);
        break;

    case 'state':
        $c = $config();
        echo json_encode(['apikey' => $c['yootheme_apikey'] ?? null, 'webp' => $c['webp'] ?? null, 'cmonitor' => $c['cmonitor_api'] ?? null, 'thirdparty' => $c['whitelabel_e2e_field'] ?? null]);
        break;

    case 'locale':
        $user = get_user_by('login', WL_E2E_USER);
        echo json_encode(['ok' => $user && update_user_meta($user->ID, 'locale', 'de_DE') !== false]);
        break;

    case 'leftovers':
        // After `wp plugin uninstall`: the plugin's option and generated files must be gone.
        $dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
        $storage = json_decode((string) get_option('yootheme', ''), true);
        echo json_encode(['option' => get_option('whitelabel') !== false, 'dir' => is_dir($dir), 'storage' => is_array($storage) && array_key_exists('whitelabel_protected_keys', $storage), 'storage_size' => is_array($storage) ? count($storage) : -1]);
        break;

    case 'cleanup':
        $backup = get_option(WL_E2E_BACKUP);
        if (is_array($backup)) {
            if ($backup['config'] === null) {
                remove_theme_mod('config');
            } else {
                set_theme_mod('config', $backup['config']);
            }
            delete_option(WL_E2E_BACKUP);
        }
        $clearPlugin();
        $deleteClient();
        $deleteMedia();
        echo json_encode(['ok' => true]);
        break;
}
