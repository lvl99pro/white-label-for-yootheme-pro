<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

/**
 * Builds a child theme of YOOtheme Pro named after the agency's brand, so Appearance → Themes shows
 * the brand instead of YOOtheme. Pure: callers pass validated settings and the screenshot bytes.
 *
 * YOOtheme's `CopyThemeConfig` copies the parent's theme mods (config, menus, widgets) to a child
 * whose config is empty on `after_switch_theme`, so activating the child keeps the site.
 */
final class ChildTheme
{
    public const PARENT = 'yootheme';
    public const VERSION = '1.0.0';
    public const SCREENSHOT_TYPES = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    private const MAX_SLUG = 40;

    /**
     * Folder name from the brand (already transliterated to ASCII by the caller): `[a-z0-9-]`.
     * '' when nothing usable is left or it would shadow the parent.
     */
    public static function slug(string $asciiBrand): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($asciiBrand)), '-');
        $slug = rtrim(substr($slug, 0, self::MAX_SLUG), '-');

        return $slug === self::PARENT ? '' : $slug;
    }

    /**
     * @param array{ext: string, bytes: string}|null $screenshot
     * @return array<string, string> path inside the theme folder => contents
     */
    public static function files(string $brand, string $author, string $uri, ?array $screenshot): array
    {
        $header = [
            'Theme Name' => $brand,
            'Template' => self::PARENT,
            'Description' => $brand . ' website theme.',
            'Version' => self::VERSION,
        ];
        if ($author !== '') {
            $header['Author'] = $author;
        }
        if ($uri !== '') {
            $header['Theme URI'] = $uri;
            $header['Author URI'] = $uri;
        }
        // Not a wordpress.org theme: never offer an update that would replace it.
        $header['Update URI'] = 'false';

        $css = "/**\n";
        foreach ($header as $name => $value) {
            $css .= ' * ' . $name . ': ' . self::headerValue($value) . "\n";
        }
        $css .= " */\n";

        $files = [
            'style.css' => $css,
            'functions.php' => "<?php\n\n// Child theme of the site's main theme. Site-specific code goes here.\n",
        ];

        if ($screenshot !== null && in_array($screenshot['ext'], self::SCREENSHOT_TYPES, true)) {
            $files['screenshot.' . $screenshot['ext']] = $screenshot['bytes'];
        }

        return $files;
    }

    /**
     * Writes the theme as `<slug>/<file>` entries, the layout Appearance → Themes → Upload expects.
     *
     * @param array<string, string> $files
     */
    public static function zip(string $slug, array $files, string $path): void
    {
        // ZipArchive only writes on close(), where a bad directory raises a PHP warning: check first.
        if (!is_dir(dirname($path)) || !is_writable(dirname($path))) {
            throw new \RuntimeException("cannot write zip at {$path}: directory missing or not writable");
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("cannot create zip at {$path}");
        }
        foreach ($files as $name => $contents) {
            $zip->addFromString($slug . '/' . $name, $contents);
        }
        if (!$zip->close()) {
            throw new \RuntimeException("cannot write zip at {$path}");
        }
    }

    /** One header line: no line breaks (validated upstream) and nothing that ends the CSS comment. */
    private static function headerValue(string $value): string
    {
        return str_replace('*/', '* /', (string) preg_replace('/[\r\n]+/', ' ', $value));
    }
}
