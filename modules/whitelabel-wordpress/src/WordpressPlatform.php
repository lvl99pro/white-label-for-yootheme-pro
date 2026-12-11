<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\Platform;
use WhiteLabel\Settings;

final class WordpressPlatform implements Platform
{
    public const OPTION = 'whitelabel';

    /** Constants that lock a field from wp-config.php, keyed by constant name. */
    public const LOCKS = [
        'WHITELABEL_NAME' => Settings::BRAND,
        'WHITELABEL_HELP_URL' => Settings::HELP_URL,
        'WHITELABEL_HIDE_TECHNICAL' => Settings::HIDE_TECHNICAL,
        'WHITELABEL_HIDE_HELP' => Settings::HIDE_HELP,
        'WHITELABEL_AGENCY_CAP' => Settings::AGENCY_CAPABILITY,
        'WHITELABEL_LOGO' => Settings::LOGO,
        'WHITELABEL_ICON' => Settings::ICON,
        'WHITELABEL_THEME_AUTHOR' => Settings::THEME_AUTHOR,
        'WHITELABEL_THEME_URI' => Settings::THEME_URI,
        'WHITELABEL_THEME_SCREENSHOT' => Settings::THEME_SCREENSHOT,
    ];

    private ?Settings $settings = null;

    public function settings(): Settings
    {
        if ($this->settings === null) {
            $stored = get_option(self::OPTION, []);
            $this->settings = Settings::from(is_array($stored) ? $stored : [], self::locks());
        }

        return $this->settings;
    }

    /** Forgets the memoized settings (after the settings form saved). */
    public function refresh(): void
    {
        $this->settings = null;
    }

    public function isClient(): bool
    {
        // edit_theme_options is the capability YOOtheme checks to open the customizer.
        return current_user_can('edit_theme_options') && !current_user_can($this->settings()->agencyCapability);
    }

    public function storedThemeConfig(): array
    {
        $stored = json_decode((string) get_theme_mod('config', '{}'), true);

        return is_array($stored) ? $stored : [];
    }

    public function imageUrl(string $ref): string
    {
        // An attachment ID (Settings::validate); SVG is not an image to WordPress, nor uploadable by default.
        if (preg_match('/^[1-9][0-9]*$/', $ref) !== 1 || !wp_attachment_is_image((int) $ref)) {
            return '';
        }
        $url = wp_get_attachment_url((int) $ref);

        return is_string($url) ? $url : '';
    }

    public function cacheDir(): string
    {
        return rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/whitelabel';
    }

    /** @return array<string, mixed> */
    public static function locks(): array
    {
        $locks = [];
        foreach (self::LOCKS as $constant => $field) {
            if (defined($constant)) {
                $locks[$field] = constant($constant);
            }
        }

        return $locks;
    }
}
