<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\Listener\ApiKeyListener;
use WhiteLabel\Platform;

return [
    'services' => [
        Platform::class => WordpressPlatform::class,
    ],

    'actions' => [
        // Before admin_menu and admin_bar_menu, where YOOtheme reads theme.name for its buttons.
        'init' => [ThemeName::class => ['@handle', 0]],
        'admin_menu' => [SettingsPage::class => '@addMenu'],
        'admin_enqueue_scripts' => [SettingsPage::class => '@enqueue'],
        'admin_bar_init' => [AdminIcon::class => '@handle'],
        'admin_post_whitelabel_save' => [SettingsPage::class => '@save'],
        'admin_post_whitelabel_child_theme' => [SettingsPage::class => '@downloadChildTheme'],
        // Before YOOtheme prints the customizer data (LoadCustomizerData: admin_footer 10, wp_footer 5).
        'admin_footer' => [ApiKeyListener::class => ['@handle', 9]],
        'wp_footer' => [ApiKeyListener::class => ['@handle', 4]],
    ],

    'filters' => [
        // options.php accepts any option from a manage_options user: keep the settings agency-only.
        'pre_update_option_whitelabel' => [SettingsPage::class => ['@guardOption', 10, 2]],
    ],
];
