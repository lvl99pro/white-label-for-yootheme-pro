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

    public const MAX_BRAND = 60;
    public const MAX_URL = 2048;
    public const DEFAULT_AGENCY_CAPABILITY = 'manage_options';

    /** @param list<string> $locked */
    public function __construct(
        public readonly string $brand = '',
        public readonly string $helpUrl = '',
        public readonly bool $hideTechnical = true,
        public readonly bool $hideHelp = true,
        public readonly string $agencyCapability = self::DEFAULT_AGENCY_CAPABILITY,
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
            array_values(array_intersect(array_keys($locks), self::fields())),
        );
    }

    /**
     * Cleans raw values. Invalid values fall back to the default and are reported by field name.
     *
     * @param array<mixed> $input
     * @return array{values: array{brand: string, help_url: string, hide_technical: bool, hide_help: bool, agency_capability: string}, errors: list<string>}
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

        $capability = self::text($input[self::AGENCY_CAPABILITY] ?? '');
        if ($capability === '') {
            $capability = self::DEFAULT_AGENCY_CAPABILITY;
        } elseif (preg_match('/^[a-z_][a-z_.]{0,63}$/', $capability) !== 1) {
            // WordPress capability (manage_options) or Joomla ACL action (core.admin).
            $errors[] = self::AGENCY_CAPABILITY;
            $capability = self::DEFAULT_AGENCY_CAPABILITY;
        }

        return [
            'values' => [
                self::BRAND => $brand,
                self::HELP_URL => $url,
                self::HIDE_TECHNICAL => self::flag($input[self::HIDE_TECHNICAL] ?? true),
                self::HIDE_HELP => self::flag($input[self::HIDE_HELP] ?? true),
                self::AGENCY_CAPABILITY => $capability,
            ],
            'errors' => $errors,
        ];
    }

    /** @return list<string> */
    public static function fields(): array
    {
        return [self::BRAND, self::HELP_URL, self::HIDE_TECHNICAL, self::HIDE_HELP, self::AGENCY_CAPABILITY];
    }

    public function hasBrand(): bool
    {
        return $this->brand !== '';
    }

    public function isLocked(string $field): bool
    {
        return in_array($field, $this->locked, true);
    }

    /** @return array{brand: string, help_url: string, hide_technical: bool, hide_help: bool, agency_capability: string} */
    public function toArray(): array
    {
        return [
            self::BRAND => $this->brand,
            self::HELP_URL => $this->helpUrl,
            self::HIDE_TECHNICAL => $this->hideTechnical,
            self::HIDE_HELP => $this->hideHelp,
            self::AGENCY_CAPABILITY => $this->agencyCapability,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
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
