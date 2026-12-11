<?php
/**
 * Plugin Name: White Label for YOOtheme Pro
 * Description: Shows your agency's brand instead of YOOtheme in the admin and hides technical panels from clients. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * License: GPL-2.0-or-later
 * Text Domain: whitelabel
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('White Label for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'whitelabel'),
                );
            }
        });

        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
