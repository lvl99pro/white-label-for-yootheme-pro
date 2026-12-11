<?php

declare(strict_types=1);

use WhiteLabel\Joomla\BrandLanguage;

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
