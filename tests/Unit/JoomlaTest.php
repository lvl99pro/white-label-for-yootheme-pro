<?php

declare(strict_types=1);

use WhiteLabel\Joomla\BrandLanguage;
use WhiteLabel\Joomla\JoomlaPlatform;

it('maps the literal names Joomla translates to the brand', function () {
    expect(BrandLanguage::strings('Acme Studio'))->toBe([
        'YOOTHEME' => 'Acme Studio',
        'SYSTEM - YOOTHEME FRAMEWORK' => 'System - Acme Studio Framework',
    ]);
});

it('writes an INI that parses back to the same strings in Joomla RAW mode', function (string $brand) {
    $ini = BrandLanguage::ini($brand);
    // Joomla: parse_ini_string(..., INI_SCANNER_RAW), then str_replace('\"', '"').
    $parsed = str_replace('\\"', '"', parse_ini_string($ini, false, INI_SCANNER_RAW) ?: []);

    expect($parsed)->toBe(BrandLanguage::strings($brand));
})->with(['Acme Studio', 'Ação & Cia', 'Say "hi"', 'Semi; colon = equals']);

it('resolves media paths only to files inside images/', function () {
    $root = sys_get_temp_dir() . '/whitelabel-images-' . bin2hex(random_bytes(4));
    mkdir($root . '/images/acme', 0o777, true);
    file_put_contents($root . '/images/acme/logo.png', 'x');
    file_put_contents($root . '/secret.png', 'x');
    symlink($root . '/secret.png', $root . '/images/link.png');

    try {
        expect(JoomlaPlatform::imagePath('images/acme/logo.png', $root))->toBe(realpath($root . '/images/acme/logo.png'))
            ->and(JoomlaPlatform::imagePath('images/acme/missing.png', $root))->toBeNull()
            ->and(JoomlaPlatform::imagePath('images/acme', $root))->toBeNull()
            ->and(JoomlaPlatform::imagePath('images/link.png', $root))->toBeNull()
            ->and(JoomlaPlatform::imagePath('secret.png', $root))->toBeNull();
    } finally {
        unlink($root . '/images/link.png');
        unlink($root . '/images/acme/logo.png');
        unlink($root . '/secret.png');
        rmdir($root . '/images/acme');
        rmdir($root . '/images');
        rmdir($root);
    }
});
