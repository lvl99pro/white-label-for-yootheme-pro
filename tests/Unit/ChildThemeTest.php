<?php

declare(strict_types=1);

use WhiteLabel\Wordpress\ChildTheme;

it('derives the folder name from the brand', function (string $brand, string $slug) {
    expect(ChildTheme::slug($brand))->toBe($slug);
})->with([
    'words' => ['Acme Studio', 'acme-studio'],
    'symbols collapse' => ['  Acme -- Studio & Co.  ', 'acme-studio-co'],
    'nothing usable' => ['***', ''],
    'parent name refused' => ['YOOtheme', ''],
    'path tricks removed' => ['../../wp-config', 'wp-config'],
    'long brands cut to 40, no trailing dash' => [str_repeat('abc ', 20), implode('-', array_fill(0, 10, 'abc'))],
]);

it('writes a child theme header for YOOtheme', function () {
    $css = ChildTheme::files('Acme Studio', 'Acme GmbH', 'https://acme.example/', null)['style.css'];

    expect($css)->toStartWith("/**\n")->toEndWith(" */\n")
        ->toContain(" * Theme Name: Acme Studio\n")
        ->toContain(" * Template: yootheme\n")
        ->toContain(" * Author: Acme GmbH\n")
        ->toContain(" * Theme URI: https://acme.example/\n")
        ->toContain(" * Author URI: https://acme.example/\n")
        ->toContain(" * Update URI: false\n")
        ->not->toContain('YOOtheme');
});

it('leaves out empty author and URI', function () {
    $css = ChildTheme::files('Acme', '', '', null)['style.css'];

    expect($css)->not->toContain('Author')->not->toContain('Theme URI');
});

it('keeps every value on its own header line inside the comment', function () {
    $css = ChildTheme::files("Acme */ body{} /* \n Template: evil", "x\r\nVersion: 9", '', null)['style.css'];

    expect(substr_count($css, '*/'))->toBe(1)
        ->and(substr_count($css, "\n"))->toBe(8)
        ->and($css)->toContain(' * Template: yootheme')
        ->and(preg_match('/^ \* Template: evil$/m', $css))->toBe(0)
        ->and(preg_match('/^ \* Version: 9$/m', $css))->toBe(0);
});

it('adds a screenshot of an allowed type only', function () {
    expect(ChildTheme::files('Acme', '', '', ['ext' => 'png', 'bytes' => 'PNG']))->toHaveKey('screenshot.png')
        ->and(ChildTheme::files('Acme', '', '', ['ext' => 'php', 'bytes' => '<?php']))->not->toHaveKey('screenshot.php')
        ->and(ChildTheme::files('Acme', '', '', null))->toHaveKeys(['style.css', 'functions.php']);
});

it('zips the theme inside its folder', function () {
    $path = sys_get_temp_dir() . '/whitelabel-child-' . bin2hex(random_bytes(4)) . '.zip';
    ChildTheme::zip('acme', ChildTheme::files('Acme', '', '', ['ext' => 'png', 'bytes' => 'PNG']), $path);

    $zip = new ZipArchive();
    $zip->open($path);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $css = $zip->getFromName('acme/style.css');
    $zip->close();
    unlink($path);

    expect($names)->toBe(['acme/style.css', 'acme/functions.php', 'acme/screenshot.png'])
        ->and($css)->toContain('Theme Name: Acme');
});

it('fails loudly when the zip cannot be written', function () {
    $path = sys_get_temp_dir() . '/whitelabel-missing-' . bin2hex(random_bytes(4)) . '/acme.zip';

    expect(fn() => ChildTheme::zip('acme', ChildTheme::files('Acme', '', '', null), $path))
        ->toThrow(RuntimeException::class);
});
