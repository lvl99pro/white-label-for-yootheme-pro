<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\Platform;
use YOOtheme\Config;

/** Renames the WordPress admin menu entry and the admin bar button, which read config `theme.name`. */
final class ThemeName
{
    public function __construct(
        private readonly Config $config,
        private readonly Platform $platform,
    ) {}

    public function handle(): void
    {
        $settings = $this->platform->settings();

        if ($settings->hasBrand()) {
            $this->config->set('theme.name', $settings->brand);
        }
    }
}
