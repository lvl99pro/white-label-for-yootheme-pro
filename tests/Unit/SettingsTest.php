<?php

declare(strict_types=1);

use WhiteLabel\Settings;

it('defaults to no brand, both client options on, manage_options as agency', function () {
    $s = Settings::from([]);

    expect($s->hasBrand())->toBeFalse()
        ->and($s->helpUrl)->toBe('')
        ->and($s->hideTechnical)->toBeTrue()
        ->and($s->hideHelp)->toBeTrue()
        ->and($s->agencyCapability)->toBe('manage_options')
        ->and($s->locked)->toBe([]);
});

it('keeps valid stored values', function () {
    $s = Settings::from(['brand' => '  Acme Studio ', 'help_url' => 'https://help.acme.example/docs', 'hide_technical' => false, 'hide_help' => '0']);

    expect($s->brand)->toBe('Acme Studio')
        ->and($s->helpUrl)->toBe('https://help.acme.example/docs')
        ->and($s->hideTechnical)->toBeFalse()
        ->and($s->hideHelp)->toBeFalse();
});

it('lets server locks win over stored values and reports them as locked', function () {
    $s = Settings::from(['brand' => 'Stored', 'hide_help' => true], ['brand' => 'Locked', 'hide_help' => false, 'not_a_field' => 1]);

    expect($s->brand)->toBe('Locked')
        ->and($s->hideHelp)->toBeFalse()
        ->and($s->locked)->toBe(['brand', 'hide_help'])
        ->and($s->isLocked('brand'))->toBeTrue()
        ->and($s->isLocked('help_url'))->toBeFalse();
});

it('rejects invalid values field by field', function (array $input, string $field) {
    $result = Settings::validate($input);

    expect($result['errors'])->toBe([$field]);
})->with([
    'brand too long' => [['brand' => str_repeat('a', 61)], 'brand'],
    'brand with markup' => [['brand' => 'Acme <b>'], 'brand'],
    'brand with control char' => [['brand' => "Acme\x07"], 'brand'],
    'http url' => [['help_url' => 'http://help.acme.example/'], 'help_url'],
    'javascript url' => [['help_url' => 'javascript:alert(1)'], 'help_url'],
    'relative url' => [['help_url' => '/help'], 'help_url'],
    'capability with spaces' => [['agency_capability' => 'manage options'], 'agency_capability'],
    'capability uppercase' => [['agency_capability' => 'Manage_Options'], 'agency_capability'],
    'capability starting with a dot' => [['agency_capability' => '.admin'], 'agency_capability'],
    'logo as a URL' => [['logo' => 'https://cdn.example/logo.png'], 'logo'],
    'logo as a protocol-relative URL' => [['logo' => '//cdn.example/logo.png'], 'logo'],
    'logo outside images/' => [['logo' => 'administrator/logo.png'], 'logo'],
    'logo escaping images/' => [['logo' => 'images/../configuration.php'], 'logo'],
    'logo in a hidden folder' => [['logo' => 'images/.git/logo.png'], 'logo'],
    'logo not an image' => [['logo' => 'images/logo.php'], 'logo'],
    'logo with a quote' => [['logo' => 'images/a").png'], 'logo'],
    'icon id zero' => [['icon' => '0'], 'icon'],
    'icon negative id' => [['icon' => '-3'], 'icon'],
    'author with markup' => [['theme_author' => 'Acme <script>'], 'theme_author'],
    'author with a line break' => [['theme_author' => "Acme\nTemplate: evil"], 'theme_author'],
    'author too long' => [['theme_author' => str_repeat('a', 101)], 'theme_author'],
    'theme URI over http' => [['theme_uri' => 'http://acme.example/'], 'theme_uri'],
    'screenshot as a URL' => [['theme_screenshot' => 'https://x.example/s.png'], 'theme_screenshot'],
]);

it('accepts media references and drops the Joomla media suffix', function (mixed $input, string $clean) {
    expect(Settings::from(['logo' => $input])->logo)->toBe($clean);
})->with([
    'empty' => ['', ''],
    'WordPress attachment ID' => ['17', '17'],
    'WordPress attachment ID as int' => [17, '17'],
    'Joomla path' => ['images/acme/logo.png', 'images/acme/logo.png'],
    'Joomla media field value' => ['images/acme/logo.webp#joomlaImage://local-images/acme/logo.webp?width=200&height=40', 'images/acme/logo.webp'],
    'spaces and dots in names' => ['images/My Brand/logo.v2.SVG', 'images/My Brand/logo.v2.SVG'],
]);

it('locks the images with constants', function () {
    $s = Settings::from(['logo' => '5', 'icon' => '6'], ['logo' => '9']);

    expect($s->logo)->toBe('9')->and($s->icon)->toBe('6')->and($s->isLocked('logo'))->toBeTrue()->and($s->isLocked('icon'))->toBeFalse();
});

it('falls back to defaults for invalid values', function () {
    $s = Settings::from(['brand' => str_repeat('a', 61), 'help_url' => 'ftp://x', 'agency_capability' => 'bad cap']);

    expect($s->brand)->toBe('')->and($s->helpUrl)->toBe('')->and($s->agencyCapability)->toBe('manage_options');
});

it('accepts a 60-character multibyte brand', function () {
    $brand = str_repeat('é', 60);

    expect(Settings::from(['brand' => $brand])->brand)->toBe($brand);
});

it('round-trips through toArray', function () {
    $values = ['brand' => 'Acme', 'help_url' => 'https://a.example/', 'hide_technical' => false, 'hide_help' => true, 'agency_capability' => 'edit_users', 'logo' => '42', 'icon' => 'images/acme/icon.svg', 'theme_author' => 'Acme Studio GmbH', 'theme_uri' => 'https://acme.example/', 'theme_screenshot' => '7'];

    expect(Settings::from($values)->toArray())->toBe($values);
});

it('accepts a Joomla ACL action as agency capability', function () {
    expect(Settings::from(['agency_capability' => 'core.admin'])->agencyCapability)->toBe('core.admin');
});
