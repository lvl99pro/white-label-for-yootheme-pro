<?php

declare(strict_types=1);

use WhiteLabel\PanelFields;
use WhiteLabel\ProtectedKeys;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\SaveGuard;
use WhiteLabel\Strings;

const RELEASE_FIXTURE = __DIR__ . '/../Fixtures/release';

function releaseCustomizer(): array
{
    return require RELEASE_FIXTURE . '/packages/theme-settings/config/customizer.php';
}

function tempDir(): string
{
    $dir = sys_get_temp_dir() . '/whitelabel-test-' . bin2hex(random_bytes(4));
    mkdir($dir);

    return $dir;
}

function removeTree(string $dir): void
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir((string) $f) : unlink((string) $f);
    }
    rmdir($dir);
}

/** @return array{int, list<array<string, mixed>>} */
function runAudit(string $dir): array
{
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../bin/audit') . ' ' . escapeshellarg($dir) . ' 2>/dev/null', $lines, $code);

    return [$code, array_map(static fn(string $l): array => json_decode($l, true), $lines)];
}

it('derives exactly the fixed key list from the panel definitions', function () {
    expect(PanelFields::keys(releaseCustomizer()))->toBe(collect_sorted(ProtectedKeys::CONFIG_KEYS))
        ->and(PanelFields::hiddenPanels(releaseCustomizer()))->toBe(ProtectedKeys::PANELS);
});

it('covers a third-party field added to a hidden panel, and follows new sub-panels', function () {
    $c = releaseCustomizer();
    $c['panels']['advanced']['fields']['edge_images'] = ['type' => 'select'];
    $c['panels']['about']['fields']['_more'] = ['type' => 'button-panel', 'panel' => 'licence'];
    $c['panels']['licence']['fields']['grid'] = ['type' => 'grid', 'fields' => ['licence_seat' => [], 'x' => ['name' => 'licence.owner']]];

    expect(PanelFields::keys($c))->toContain('edge_images', 'licence_seat', 'licence.owner')
        ->not->toContain('favicon', '_more', 'grid', 'clear_cache', '_config', 'yootheme_apikey_warning');
});

it('accepts only plain or dotted config key names', function (string $name, bool $ok) {
    expect(PanelFields::isKey($name))->toBe($ok);
})->with([
    ['edge_images', true], ['a.b-c', true], ['_private', false], ['a..b', false], ['../x', false], ['', false], ['a b', false],
]);

it('merges stored derived keys over the fixed floor and ignores junk', function () {
    $floor = collect_sorted(ProtectedKeys::CONFIG_KEYS);

    expect(ProtectedKeyStore::merge(null))->toBe($floor)
        ->and(ProtectedKeyStore::merge('not a list'))->toBe($floor)
        ->and(ProtectedKeyStore::merge(['edge_images', 'webp']))->toContain('edge_images', 'yootheme_apikey')
        ->and(ProtectedKeyStore::merge(['ok_key', '../evil', 5, null, '_x']))->toContain('ok_key')->not->toContain('../evil', '_x');
});

it('drops a literal top-level dotted key that shadows a protected path', function () {
    $result = SaveGuard::apply(['licence.owner' => 'Client', 'licence' => ['owner' => 'Client']], ['licence' => ['owner' => 'Agency']], ['licence.owner']);

    expect($result['values'])->toBe(['licence' => ['owner' => 'Agency']]);
});

it('guards dotted keys and leaves sibling values alone', function () {
    $stored = ['licence' => ['owner' => 'Agency', 'note' => 'n']];
    $posted = ['licence' => ['owner' => 'Client', 'note' => 'changed'], 'extra' => ['secret' => 's']];

    $result = SaveGuard::apply($posted, $stored, ['licence.owner', 'extra.secret']);

    expect($result['values'])->toBe(['licence' => ['owner' => 'Agency', 'note' => 'changed'], 'extra' => []])
        ->and($result['reset'])->toBe(['licence.owner']);
});

it('puts the brand into the current locale translation', function (array $localized, string $help) {
    expect(Strings::resource('Acme $1 \\0', $localized)['YOOtheme Help'])->toBe($help);
})->with([
    'de' => [['YOOtheme Help' => 'YOOtheme Hilfe'], 'Acme $1 \\0 Hilfe'],
    'es, other case' => [['YOOtheme Help' => 'Ayuda de Yootheme'], 'Ayuda de Acme $1 \\0'],
    'with Pro' => [['YOOtheme Help' => 'Aide YOOtheme Pro'], 'Aide Acme $1 \\0'],
    'no vendor name' => [['YOOtheme Help' => 'راهنمای یوتم پرو'], 'Acme $1 \\0 Help'],
    'English' => [[], 'Acme $1 \\0 Help'],
]);

it('reads translations through trans() and keeps only translated keys', function () {
    $trans = static fn(string $id): string => $id === 'YOOtheme Help' ? 'YOOtheme Hilfe' : $id;

    expect(Strings::localized($trans))->toBe(['YOOtheme Help' => 'YOOtheme Hilfe']);
});

it('audits a release without drift', function () {
    [$code, $checks] = runAudit(RELEASE_FIXTURE);

    expect($code)->toBe(0)->and(array_column($checks, 'status'))->each->toBe('ok')->and($checks)->toHaveCount(7)
        ->and(end($checks))->toMatchArray(['check' => 'selectors', 'platform' => 'joomla']);
});

it('reports drift in fields, strings and priorities', function () {
    $dir = tempDir();
    exec('cp -r ' . escapeshellarg(RELEASE_FIXTURE . '/packages') . ' ' . escapeshellarg($dir));
    $cfg = $dir . '/packages/theme-settings/config/customizer.php';
    file_put_contents($cfg, str_replace("'image_urls' =>", "'new_secret' => [], 'image_urls' =>", (string) file_get_contents($cfg)));
    $boot = $dir . '/packages/theme/bootstrap.php';
    file_put_contents($boot, str_replace(
        ["['@handle', -20]", "SaveBuilderLayouts::class => '@handle'"],
        ["['@handle', -12]", "SaveBuilderLayouts::class => ['@handle', 20]"],
        (string) file_get_contents($boot),
    ));
    file_put_contents($dir . '/packages/theme/languages/fr_FR.json', '{"Powered by YOOtheme":"x"}');
    file_put_contents($dir . '/packages/theme/assets/admin/js/customizer.js', 'h("h1", {class: "uk-logo yo-logo"})');

    [$code, $checks] = runAudit($dir);
    $status = array_column($checks, 'status', 'check');

    expect($code)->toBe(1)
        ->and($status)->toMatchArray([
            'config_keys' => 'drift', 'strings' => 'drift',
            'customizer_init_priorities' => 'drift', 'config_save_priorities' => 'drift', 'menu_items' => 'ok', 'selectors' => 'drift',
        ]);

    removeTree($dir);
});

it('refuses a directory that is not a release', function () {
    $dir = tempDir();
    [$code] = runAudit($dir);
    expect($code)->toBe(2);
    removeTree($dir);
});

/** @param list<string> $keys */
function collect_sorted(array $keys): array
{
    sort($keys);

    return $keys;
}

it('checks the WordPress markup and the child-theme config copy', function () {
    $dir = tempDir();
    exec('cp -r ' . escapeshellarg(RELEASE_FIXTURE . '/packages') . ' ' . escapeshellarg($dir));
    removeTree($dir . '/packages/mod_yootheme_link');
    $wp = [
        'theme-wordpress/src/Listener/AddAdminMenuButton.php' => "Url::route('customizer') div.wp-menu-image:before",
        'theme-wordpress/src/Listener/AddAdminBarButton.php' => "'id' => 'yootheme' class=\"ab-icon\" #wp-admin-bar-yootheme .ab-icon:before",
        'platform-wordpress/src/Router.php' => "ROUTE_NAME = 'yootheme' admin_url('admin-ajax.php') ['action' => static::ROUTE_NAME, static::ROUTE_NAME => \$pattern",
        'theme-wordpress/bootstrap.php' => "<?php return ['actions' => ['after_switch_theme' => [Listener\\CopyThemeConfig::class => 'handle']]];",
        'theme-wordpress/src/Listener/CopyThemeConfig.php' => 'is_child_theme() theme_mods_{$theme->get_template()} theme_mods_{$theme->get_stylesheet()}',
    ];
    foreach ($wp as $file => $contents) {
        if (!is_dir(dirname($dir . '/packages/' . $file))) {
            mkdir(dirname($dir . '/packages/' . $file), 0o777, true);
        }
        file_put_contents($dir . '/packages/' . $file, $contents);
    }

    [$code, $checks] = runAudit($dir);
    $byCheck = array_column($checks, null, 'check');
    expect($code)->toBe(0)
        ->and($byCheck['selectors'])->toMatchArray(['status' => 'ok', 'platform' => 'wordpress'])
        ->and($byCheck['child_theme']['status'])->toBe('ok');

    file_put_contents($dir . '/packages/theme-wordpress/src/Listener/CopyThemeConfig.php', 'is_child_theme()');
    [$code, $checks] = runAudit($dir);
    expect($code)->toBe(1)->and(array_column($checks, 'status', 'check')['child_theme'])->toBe('drift');

    removeTree($dir);
});
