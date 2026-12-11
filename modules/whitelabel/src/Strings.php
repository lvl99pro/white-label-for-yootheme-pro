<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Translator overrides for brand-bearing strings a client can see. Keys are YOOtheme's English
 * source strings; `%s` is the brand. In other locales the brand replaces "YOOtheme" inside
 * YOOtheme's own translation, so the rest of the sentence stays translated.
 */
final class Strings
{
    public const TEMPLATES = [
        'YOOtheme Help' => '%s Help',
        'YOOtheme' => '%s',
    ];

    /**
     * Brand-bearing keys in YOOtheme's language files that are reviewed and left alone: shown only in
     * panels hidden from clients (API Key, System Check), only in help lists (removed for clients),
     * vendor statements, or unused. `bin/audit` fails on any brand-bearing key in neither list.
     */
    public const LEFT_ALONE = [
        'Enter the API key to enable 1-click updates for YOOtheme Pro and to access the layout library as well as the Unsplash image library. You can create an API Key for this website in your <a href="https://yootheme.com/shop/my-account/websites/" target="_blank">Account settings</a>.',
        'The YOOtheme API key, which enables <span class="uk-text-nowrap">1-click</span> updates and access to the layout library, is missing. Create an API Key in your <a href="https://yootheme.com/shop/my-account/websites/" target="_blank">Account settings</a>.',
        'The YOOtheme Pro theme folder was renamed breaking essential functionality. Rename the theme folder back to <code>yootheme</code>.',
        'This folder stores images that you download when using layouts from the YOOtheme Pro library. It\'s located inside the Joomla images folder.',
        'Updating YOOtheme Pro',
        'YOOtheme API Key',
        'YOOtheme Pro is fully operational and ready to take off.',
        'YOOtheme Pro is not operational. All critical issues need to be fixed.',
        'YOOtheme Pro is operational, but there are issues which need to be fixed to unlock features and improve performance.',
    ];

    /** Translators spell the vendor as "YOOtheme", "Yootheme", or "YOOtheme Pro". */
    private const VENDOR = '/YOOtheme(?:\s+Pro)?/iu';

    /**
     * The current locale's translations of the template keys, through the translator's `trans`.
     *
     * @param callable(string): string $trans
     * @return array<string, string> only keys that have a translation
     */
    public static function localized(callable $trans): array
    {
        $out = [];
        foreach (array_keys(self::TEMPLATES) as $key) {
            $value = $trans($key);
            if ($value !== $key) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $localized current-locale translations of the template keys
     * @return array<string, string>
     */
    public static function resource(string $brand, array $localized = []): array
    {
        $out = [];
        foreach (self::TEMPLATES as $key => $template) {
            $translated = $localized[$key] ?? '';
            // A translation without the vendor name (e.g. transliterated) falls back to English.
            $out[$key] = preg_match(self::VENDOR, $translated) === 1
                ? (string) preg_replace_callback(self::VENDOR, static fn(): string => $brand, $translated)
                : sprintf($template, $brand);
        }

        return $out;
    }

    /**
     * Writes the resource as JSON (YOOtheme's Translator only reads files) and returns its path.
     * The name carries a content hash, so a changed brand or locale never reads a stale file.
     *
     * @param array<string, string> $localized
     */
    public static function file(string $brand, string $dir, array $localized = []): string
    {
        $json = (string) json_encode(self::resource($brand, $localized), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = $dir . '/strings-' . AtomicFile::hash($json) . '.json';
        AtomicFile::writeOnce($path, $json);

        return $path;
    }
}
