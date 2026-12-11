<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * The agency's choices. Built from stored values and server locks (constants); a locked field always
 * wins and cannot be changed from the settings form.
 */
final class Settings
{
    public const BRAND = 'brand';
    public const HELP_URL = 'help_url';
    public const HIDE_TECHNICAL = 'hide_technical';
    public const HIDE_HELP = 'hide_help';
    public const AGENCY_CAPABILITY = 'agency_capability';
    public const LOGO = 'logo';
    public const ICON = 'icon';
    public const THEME_AUTHOR = 'theme_author';
    public const THEME_URI = 'theme_uri';
    public const THEME_SCREENSHOT = 'theme_screenshot';

    public const MAX_BRAND = 60;
    public const MAX_URL = 2048;
    public const MAX_AUTHOR = 100;
    public const DEFAULT_AGENCY_CAPABILITY = 'manage_options';

    /**
     * A media item of the site: a WordPress attachment ID, or a Joomla path under `images/` (the
     * `media` field's `#joomlaImage://…` suffix is dropped). Never a URL: no third-party request.
     */
    private const IMAGE_ID = '/^[1-9][0-9]{0,19}$/';
    private const IMAGE_PATH = '#^images/(?:[A-Za-z0-9_\- ][A-Za-z0-9_.\- ]*/)*[A-Za-z0-9_\- ][A-Za-z0-9_.\- ]*\.(?:png|jpe?g|gif|webp|avif|svg)$#i';

    /** @param list<string> $locked */
    public function __construct(
        public readonly string $brand = '',
        public readonly string $helpUrl = '',
        public readonly bool $hideTechnical = true,
        public readonly bool $hideHelp = true,
        public readonly string $agencyCapability = self::DEFAULT_AGENCY_CAPABILITY,
        public readonly string $logo = '',
        public readonly string $icon = '',
        public readonly string $themeAuthor = '',
        public readonly string $themeUri = '',
        public readonly string $themeScreenshot = '',
        public readonly array $locked = [],
    ) {}

    /**
     * @param array<mixed> $stored values saved by the settings form
     * @param array<string, mixed> $locks values from server config, keyed like the fields
     */
    public static function from(array $stored, array $locks = []): self
    {
        $values = array_replace($stored, $locks);
        $clean = self::validate($values)['values'];

        return new self(
            $clean[self::BRAND],
            $clean[self::HELP_URL],
            $clean[self::HIDE_TECHNICAL],
            $clean[self::HIDE_HELP],
            $clean[self::AGENCY_CAPABILITY],
            $clean[self::LOGO],
            $clean[self::ICON],
            $clean[self::THEME_AUTHOR],
            $clean[self::THEME_URI],
            $clean[self::THEME_SCREENSHOT],
            array_values(array_intersect(array_keys($locks), self::fields())),
        );
    }

    /**
     * Cleans raw values. Invalid values fall back to the default and are reported by field name.
     *
     * @param array<mixed> $input
     * @return array{values: array{brand: string, help_url: string, hide_technical: bool, hide_help: bool, agency_capability: string, logo: string, icon: string, theme_author: string, theme_uri: string, theme_screenshot: string}, errors: list<string>}
     */
    public static function validate(array $input): array
    {
        $errors = [];

        $brand = self::text($input[self::BRAND] ?? '');
        if ($brand !== '' && (mb_strlen($brand) > self::MAX_BRAND || preg_match('/[\x00-\x1F\x7F<>]/u', $brand) !== 0)) {
            $errors[] = self::BRAND;
            $brand = '';
        }

        $url = self::text($input[self::HELP_URL] ?? '');
        if ($url !== '' && !self::isHttpsUrl($url)) {
            $errors[] = self::HELP_URL;
            $url = '';
        }

        $author = self::text($input[self::THEME_AUTHOR] ?? '');
        if ($author !== '' && (mb_strlen($author) > self::MAX_AUTHOR || preg_match('/[\x00-\x1F\x7F<>]/u', $author) !== 0)) {
            $errors[] = self::THEME_AUTHOR;
            $author = '';
        }

        $themeUri = self::text($input[self::THEME_URI] ?? '');
        if ($themeUri !== '' && !self::isHttpsUrl($themeUri)) {
            $errors[] = self::THEME_URI;
            $themeUri = '';
        }

        $capability = self::text($input[self::AGENCY_CAPABILITY] ?? '');
        if ($capability === '') {
            $capability = self::DEFAULT_AGENCY_CAPABILITY;
        } elseif (preg_match('/^[a-z_][a-z_.]{0,63}$/', $capability) !== 1) {
            // WordPress capability (manage_options) or Joomla ACL action (core.admin).
            $errors[] = self::AGENCY_CAPABILITY;
            $capability = self::DEFAULT_AGENCY_CAPABILITY;
        }

        $images = [];
        foreach ([self::LOGO, self::ICON, self::THEME_SCREENSHOT] as $field) {
            $images[$field] = self::image($input[$field] ?? '');
            if ($images[$field] === null) {
                $errors[] = $field;
                $images[$field] = '';
            }
        }

        return [
            'values' => [
                self::BRAND => $brand,
                self::HELP_URL => $url,
                self::HIDE_TECHNICAL => self::flag($input[self::HIDE_TECHNICAL] ?? true),
                self::HIDE_HELP => self::flag($input[self::HIDE_HELP] ?? true),
                self::AGENCY_CAPABILITY => $capability,
                self::LOGO => $images[self::LOGO],
                self::ICON => $images[self::ICON],
                self::THEME_AUTHOR => $author,
                self::THEME_URI => $themeUri,
                self::THEME_SCREENSHOT => $images[self::THEME_SCREENSHOT],
            ],
            'errors' => $errors,
        ];
    }

    /** @return list<string> */
    public static function fields(): array
    {
        return [self::BRAND, self::HELP_URL, self::HIDE_TECHNICAL, self::HIDE_HELP, self::AGENCY_CAPABILITY, self::LOGO, self::ICON, self::THEME_AUTHOR, self::THEME_URI, self::THEME_SCREENSHOT];
    }

    public function hasBrand(): bool
    {
        return $this->brand !== '';
    }

    public function isLocked(string $field): bool
    {
        return in_array($field, $this->locked, true);
    }

    /** @return array{brand: string, help_url: string, hide_technical: bool, hide_help: bool, agency_capability: string, logo: string, icon: string, theme_author: string, theme_uri: string, theme_screenshot: string} */
    public function toArray(): array
    {
        return [
            self::BRAND => $this->brand,
            self::HELP_URL => $this->helpUrl,
            self::HIDE_TECHNICAL => $this->hideTechnical,
            self::HIDE_HELP => $this->hideHelp,
            self::AGENCY_CAPABILITY => $this->agencyCapability,
            self::LOGO => $this->logo,
            self::ICON => $this->icon,
            self::THEME_AUTHOR => $this->themeAuthor,
            self::THEME_URI => $this->themeUri,
            self::THEME_SCREENSHOT => $this->themeScreenshot,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return string|null the cleaned reference, '' for none, null when invalid */
    private static function image(mixed $value): ?string
    {
        $ref = self::text($value);
        if (str_starts_with($ref, 'images/') && str_contains($ref, '#')) {
            $ref = (string) strstr($ref, "#", true);
        }

        return $ref === '' || preg_match(self::IMAGE_ID, $ref) === 1 || preg_match(self::IMAGE_PATH, $ref) === 1 ? $ref : null;
    }

    private static function flag(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    private static function isHttpsUrl(string $url): bool
    {
        return strlen($url) <= self::MAX_URL
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
            && (string) parse_url($url, PHP_URL_HOST) !== '';
    }
}
