<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\IconAssets;

/**
 * `admin_bar_init` (wp-admin and the front end when the admin bar shows): the agency icon on
 * YOOtheme's admin menu item and admin bar node. YOOtheme attaches its own icon CSS to the same
 * `admin-bar` style.
 */
final class AdminIcon
{
    public function __construct(private readonly WordpressPlatform $platform) {}

    public function handle(): void
    {
        $icon = $this->platform->settings()->icon;
        $url = $icon !== '' ? $this->platform->imageUrl($icon) : '';

        if ($url !== '') {
            wp_add_inline_style('admin-bar', IconAssets::wordpress($url));
        }
    }
}
