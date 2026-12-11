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
]);

it('falls back to defaults for invalid values', function () {
    $s = Settings::from(['brand' => str_repeat('a', 61), 'help_url' => 'ftp://x', 'agency_capability' => 'bad cap']);

    expect($s->brand)->toBe('')->and($s->helpUrl)->toBe('')->and($s->agencyCapability)->toBe('manage_options');
});

it('accepts a 60-character multibyte brand', function () {
    $brand = str_repeat('é', 60);

    expect(Settings::from(['brand' => $brand])->brand)->toBe($brand);
});

it('round-trips through toArray', function () {
    $values = ['brand' => 'Acme', 'help_url' => 'https://a.example/', 'hide_technical' => false, 'hide_help' => true, 'agency_capability' => 'edit_users'];

    expect(Settings::from($values)->toArray())->toBe($values);
});

it('accepts a Joomla ACL action as agency capability', function () {
    expect(Settings::from(['agency_capability' => 'core.admin'])->agencyCapability)->toBe('core.admin');
});
