<?php

declare(strict_types=1);

use WhiteLabel\Css;
use WhiteLabel\CustomizerPruner;
use WhiteLabel\IconAssets;
use WhiteLabel\LogoAssets;
use WhiteLabel\ProtectedKeys;
use WhiteLabel\SaveGuard;
use WhiteLabel\Strings;

function customizerFixture(): array
{
    $items = array_fill_keys(['favicon', 'css', 'scripts', 'consent', 'external-services', 'api-key', 'advanced', 'systemcheck', 'about'], 'x');
    $panels = array_fill_keys(['favicon', 'css', 'scripts', 'external-services', 'api-key', 'advanced', 'systemcheck', 'about', 'image-quality', 'script-custom', 'third-party'], ['title' => 'x']);
    $panels['about']['fields']['_more'] = ['type' => 'button-panel', 'panel' => 'third-party'];
    $panels['css']['help'] = [['title' => 'video']];

    return [
        'name' => 'YOOtheme',
        'help' => 'https://yootheme.com',
        'sections' => [
            'layout' => ['help' => [['title' => 'Using the Sidebar']]],
            'builder' => ['help' => ['Builder' => [['title' => 'Parallax']]]],
            'settings' => ['fields' => ['settings' => ['items' => $items]]],
        ],
        'panels' => $panels,
    ];
}

it('removes technical menu items and panels, keeps the rest', function () {
    $out = CustomizerPruner::prune(customizerFixture(), true, false);

    expect(array_keys($out['sections']['settings']['fields']['settings']['items']))
        ->toBe(['favicon', 'css', 'scripts', 'consent', 'external-services'])
        ->and(array_keys($out['panels']))->toBe(['favicon', 'css', 'scripts', 'external-services', 'script-custom'])
        ->and($out['sections']['layout']['help'])->not->toBeEmpty();
});

it('removes every help list but keeps the help URL string', function () {
    $out = CustomizerPruner::prune(customizerFixture(), false, true);

    expect($out['sections']['layout'])->not->toHaveKey('help')
        ->and($out['sections']['builder'])->not->toHaveKey('help')
        ->and($out['panels']['css'])->not->toHaveKey('help')
        ->and($out['help'])->toBe('https://yootheme.com')
        ->and($out['panels'])->toHaveKey('api-key');
});

it('changes nothing when both options are off', function () {
    expect(CustomizerPruner::prune(customizerFixture(), false, false))->toBe(customizerFixture());
});

it('resets stored protected keys and drops unstored ones', function () {
    $stored = ['yootheme_apikey' => 'STORED', 'webp' => false, 'style' => 'fuse'];
    $posted = ['yootheme_apikey' => 'ATTACK', 'webp' => true, 'avif' => true, 'style' => 'horizon', 'cmonitor_api' => 'new'];

    $result = SaveGuard::apply($posted, $stored);

    expect($result['values'])->toBe(['yootheme_apikey' => 'STORED', 'webp' => false, 'style' => 'horizon', 'cmonitor_api' => 'new'])
        ->and($result['reset'])->toBe(['yootheme_apikey', 'webp']);
});

it('restores a stored protected key the request omitted', function () {
    $result = SaveGuard::apply(['style' => 'fuse'], ['highlight' => 'github']);

    expect($result['values'])->toBe(['style' => 'fuse', 'highlight' => 'github'])->and($result['reset'])->toBe([]);
});

it('reports nothing when protected keys are unchanged', function () {
    $stored = ['webp' => true, 'image_quality_jpg' => 80];

    expect(SaveGuard::apply($stored + ['style' => 'x'], $stored)['reset'])->toBe([]);
});

it('protects only keys owned by hidden panels', function () {
    expect(ProtectedKeys::CONFIG_KEYS)->not->toContain('style', 'custom_js', 'cmonitor_api')
        ->and(ProtectedKeys::PANELS)->toContain('image-quality');
});

it('builds the translator resource from the brand', function () {
    expect(Strings::resource('Acme Studio'))->toBe(['YOOtheme Help' => 'Acme Studio Help', 'YOOtheme' => 'Acme Studio']);
});

it('writes the resource once, named by content hash', function () {
    $dir = sys_get_temp_dir() . '/whitelabel-test-' . bin2hex(random_bytes(4));

    $a = Strings::file('Acme', $dir);
    $mtime = filemtime($a);
    $again = Strings::file('Acme', $dir);
    $b = Strings::file('Other', $dir);

    expect($again)->toBe($a)
        ->and(filemtime($again))->toBe($mtime)
        ->and($b)->not->toBe($a)
        ->and(json_decode((string) file_get_contents($a), true))->toBe(Strings::resource('Acme'))
        ->and(glob($dir . '/*.tmp'))->toBe([]);

    array_map('unlink', glob($dir . '/*') ?: []);
    rmdir($dir);
});

it('escapes the brand in the logo CSS', function () {
    $css = LogoAssets::css('Acme "}</style><script>');

    expect($css)->not->toContain('</style')
        ->and($css)->not->toContain('"}')
        ->and($css)->toContain('content:"Acme \\22 \\7d \\3c \\2f style\\3e \\3c script\\3e "');
});

it('escapes the brand in the logo script', function () {
    $js = LogoAssets::script("Acme</script><b>'\"&");

    expect($js)->not->toContain('</script')
        ->and($js)->not->toContain("'")
        ->and($js)->toContain('const b="Acme\\u003C\\/script\\u003E\\u003Cb\\u003E\\u0027\\u0022\\u0026"');
});

it('ships the escaped logo CSS inside the script', function () {
    $js = LogoAssets::script('Acme</style>');

    expect($js)->not->toContain('</style')
        ->and($js)->toContain('s.textContent=".yo-sidebar-logo{font-size:0!important}')
        ->and($js)->toContain('document.head.appendChild(s)');
});

it('keeps non-ASCII brands readable in the script and escaped in CSS', function () {
    expect(LogoAssets::script('Ação'))->toContain('const b="Ação"')
        ->and(LogoAssets::css('Ação'))->toContain('content:"A\\e7 \\e3 o"');
});

it('draws the logo image instead of the brand text when a logo is set', function () {
    $css = LogoAssets::css('Acme', 'https://site.example/wp-content/uploads/logo.png');

    expect($css)->toContain('.yo-sidebar-logo{font-size:0!important}')
        ->and($css)->toContain('content:"";display:block;height:40px;background:url("https\\3a \\2f \\2f site\\2e example\\2f ')
        ->and($css)->toContain('center/contain no-repeat')
        ->and($css)->not->toContain('Acme');
});

it('keeps the logo URL inside its CSS string', function () {
    $css = LogoAssets::css('', '/images/a");}body{display:none}</style>.png');

    expect($css)->not->toContain('</style>')->not->toContain('}body')->toEndWith('png") center/contain no-repeat}')
        ->and(substr_count($css, '"'))->toBe(4);
});

it('names the logo only when a brand is set', function () {
    expect(LogoAssets::script('', '/images/logo.png'))->toContain('const b="",')->toContain('if(!b)return;')
        ->and(LogoAssets::script('Acme', '/images/logo.png'))->toContain('const b="Acme"');
});

it('escapes URLs as CSS strings', function () {
    expect(Css::url('/images/My Logo(1).png'))->toBe('url("\\2f images\\2f My Logo\\28 1\\29 \\2e png")');
});

it('masks the WordPress menu and admin bar icons with the agency icon', function () {
    $css = IconAssets::wordpress('https://site.example/icon.png');

    expect($css)->toContain('#adminmenu #toplevel_page_admin-ajax-action-yootheme-yootheme-customizer div.wp-menu-image:before{content:"";background-color:currentColor;')
        ->and($css)->toContain('#wpadminbar #wp-admin-bar-yootheme .ab-icon:before{')
        ->and(substr_count($css, 'mask:url("https\\3a \\2f \\2f site\\2e example\\2f icon\\2e png") center/20px 20px no-repeat'))->toBe(4);
});

it('overrides the Joomla quick link masks with the agency icon', function () {
    $css = IconAssets::joomla('/images/icon.svg');

    expect($css)->toContain('.yo-quicklink-menu.yo-quicklink-menu{-webkit-mask-image:url(')
        ->and($css)->toContain('.yo-quicklink-cpanel.yo-quicklink-cpanel{background-color:currentColor;-webkit-mask:url(')
        ->and($css)->toContain('center/contain no-repeat');
});
