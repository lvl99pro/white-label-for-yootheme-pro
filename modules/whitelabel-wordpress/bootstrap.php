<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\Platform;

return [
    'services' => [
        Platform::class => WordpressPlatform::class,
    ],

    'actions' => [
        // Before admin_menu and admin_bar_menu, where YOOtheme reads theme.name for its buttons.
        'init' => [ThemeName::class => ['@handle', 0]],
        'admin_menu' => [SettingsPage::class => '@addMenu'],
        'admin_post_whitelabel_save' => [SettingsPage::class => '@save'],
    ],
];
