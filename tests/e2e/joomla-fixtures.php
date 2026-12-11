<?php

// Joomla e2e fixtures, run inside the Joomla container: php joomla-fixtures.php <mode>
//   reset    - back up the YOOtheme style params and update-site key once; clear plugin params and
//              cache files; enable the plugin. Prints {"theme_id", "extension_id"}.
//   sentinel - webp=false and the e2e third-party field in the style config; a marker key on the
//              YOOtheme update site
//   state    - print webp, the last legitimate change and the update-site key
//   quickicon_on  - publish YOOtheme's quick icon module (mod_yootheme_link, unpublished by default) in
//                   the dashboard position `icon`; the original row is backed up once
//   quickicon_off - restore that module row from its backup
//   cleanup  - restore params and update-site key from the backup; clear and disable the plugin;
//              restore the quick icon module if it is still published by quickicon_on
//
// On Joomla, YOOtheme keeps the API key on the update site (#__update_sites.extra_query), not in
// the style config: SaveInstallerApiKey moves it there on save. That is where the key sentinel lives.

require '/var/www/html/configuration.php';

$mode = $argv[1] ?? 'reset';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p = $c->dbprefix;
$backupFile = '/tmp/whitelabel-e2e-backup.json';
$quickiconBackup = '/tmp/whitelabel-e2e-quickicon.json';

$themeId = (int) $db->query("SELECT id FROM {$p}template_styles WHERE client_id = 0 AND template = 'yootheme' ORDER BY home DESC, id LIMIT 1")->fetch_row()[0];
// Same lookup as YOOtheme's ApiKey: the update site of the package pkg_yootheme.
$siteId = (int) ($db->query("SELECT us.update_site_id FROM {$p}update_sites us JOIN {$p}update_sites_extensions use_ ON use_.update_site_id = us.update_site_id JOIN {$p}extensions e ON e.extension_id = use_.extension_id WHERE e.type = 'package' AND e.element = 'pkg_yootheme' LIMIT 1")->fetch_row()[0] ?? 0);
if ($themeId === 0 || $siteId === 0) {
    // Never continue without both: a save test would change data that cannot be restored.
    fwrite(STDERR, "whitelabel e2e: YOOtheme style or update site not found\n");
    exit(2);
}
$extensionId = (int) ($db->query("SELECT extension_id FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'whitelabel'")->fetch_row()[0] ?? 0);

$one = static function (string $sql, string $types = '', ...$args) use ($db) {
    $stmt = $db->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$args);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    return $res ? ($res->fetch_row()[0] ?? null) : null;
};

$clearPlugin = static function (int $enabled) use ($one, $p): void {
    $one("UPDATE {$p}extensions SET params = '{}', enabled = ?, checked_out = NULL, checked_out_time = NULL WHERE type = 'plugin' AND folder = 'system' AND element = 'whitelabel'", 'i', $enabled);
    foreach (glob('/var/www/html/cache/whitelabel/{*,*/*,*/*/*}', GLOB_BRACE) ?: [] as $f) {
        if (is_file($f)) {
            unlink($f);
        }
    }
    foreach (['/language/*/', '/language/', '/'] as $sub) {
        foreach (glob('/var/www/html/cache/whitelabel' . $sub, GLOB_ONLYDIR) ?: [] as $d) {
            @rmdir($d);
        }
    }
};

// The YOOtheme Link module instance that is not the menu one (the menu one is published in `menu`).
$quickiconId = static fn() => (int) ($one("SELECT id FROM {$p}modules WHERE module = 'mod_yootheme_link' AND client_id = 1 AND position <> 'menu' ORDER BY id LIMIT 1") ?? 0);
$quickiconRestore = static function () use ($one, $p, $quickiconBackup): void {
    if (!is_file($quickiconBackup)) {
        return;
    }
    $b = json_decode((string) file_get_contents($quickiconBackup), true);
    $one("UPDATE {$p}modules SET position = ?, published = ? WHERE id = ?", 'sii', (string) $b['position'], (int) $b['published'], (int) $b['id']);
    if (!$b['menu']) {
        $one("DELETE FROM {$p}modules_menu WHERE moduleid = ? AND menuid = 0", 'i', (int) $b['id']);
    }
    unlink($quickiconBackup);
};

$params = static fn() => json_decode((string) $one("SELECT params FROM {$p}template_styles WHERE id = ?", 'i', $themeId), true) ?: [];
$config = static fn() => json_decode((string) ($params()['config'] ?? ''), true) ?: [];

switch ($mode) {
    case 'reset':
        if (!is_file($backupFile)) {
            file_put_contents($backupFile, json_encode([
                'params' => $one("SELECT params FROM {$p}template_styles WHERE id = ?", 'i', $themeId),
                'extra_query' => $one("SELECT extra_query FROM {$p}update_sites WHERE update_site_id = ?", 'i', $siteId),
            ]));
            chmod($backupFile, 0o600);
        }
        $clearPlugin(1);
        echo json_encode(['theme_id' => $themeId, 'extension_id' => $extensionId, 'update_site_id' => $siteId]);
        break;

    case 'sentinel':
        $pa = $params();
        $co = $config();
        $co['webp'] = false;
        $co['whitelabel_e2e_field'] = 'E2E-SENTINEL';
        unset($co['yootheme_apikey']);
        $pa['config'] = json_encode($co, JSON_UNESCAPED_SLASHES);
        $one("UPDATE {$p}template_styles SET params = ? WHERE id = ?", 'si', json_encode($pa, JSON_UNESCAPED_SLASHES), $themeId);
        $one("UPDATE {$p}update_sites SET extra_query = 'key=E2E-MARKER' WHERE update_site_id = ?", 'i', $siteId);
        echo json_encode(['ok' => true]);
        break;

    case 'state':
        $co = $config();
        echo json_encode([
            'webp' => $co['webp'] ?? null,
            'cmonitor' => $co['cmonitor_api'] ?? null,
            'thirdparty' => $co['whitelabel_e2e_field'] ?? null,
            'hide_technical' => json_decode((string) $one("SELECT params FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'whitelabel'"), true)['hide_technical'] ?? null,
            'site_key' => $one("SELECT extra_query FROM {$p}update_sites WHERE update_site_id = ?", 'i', $siteId),
        ]);
        break;

    case 'storage':
        // YOOtheme's storage (custom_data of its system plugin): our key, and how many keys in total.
        $s = json_decode((string) $one("SELECT custom_data FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'yootheme'"), true);
        echo json_encode(['storage' => is_array($s) && array_key_exists('whitelabel_protected_keys', $s), 'storage_size' => is_array($s) ? count($s) : -1]);
        break;

    case 'quickicon_on':
        $id = $quickiconId();
        if ($id === 0) {
            echo json_encode(['error' => 'no YOOtheme Link quick icon module']);
            break;
        }
        if (!is_file($quickiconBackup)) {
            file_put_contents($quickiconBackup, json_encode([
                'id' => $id,
                'position' => $one("SELECT position FROM {$p}modules WHERE id = ?", 'i', $id),
                'published' => (int) $one("SELECT published FROM {$p}modules WHERE id = ?", 'i', $id),
                'menu' => $one("SELECT COUNT(*) FROM {$p}modules_menu WHERE moduleid = ? AND menuid = 0", 'i', $id) > 0,
            ]));
        }
        $one("UPDATE {$p}modules SET position = 'icon', published = 1 WHERE id = ?", 'i', $id);
        $one("INSERT IGNORE INTO {$p}modules_menu (moduleid, menuid) VALUES (?, 0)", 'i', $id);
        echo json_encode(['ok' => true, 'id' => $id]);
        break;

    case 'quickicon_off':
        $quickiconRestore();
        echo json_encode(['ok' => true]);
        break;

    case 'cleanup':
        $quickiconRestore();
        if (is_file($backupFile)) {
            $b = json_decode((string) file_get_contents($backupFile), true);
            $one("UPDATE {$p}template_styles SET params = ? WHERE id = ?", 'si', (string) $b['params'], $themeId);
            $one("UPDATE {$p}update_sites SET extra_query = ? WHERE update_site_id = ?", 'si', (string) $b['extra_query'], $siteId);
            unlink($backupFile);
        }
        $clearPlugin(0);
        echo json_encode(['ok' => true]);
        break;
}
