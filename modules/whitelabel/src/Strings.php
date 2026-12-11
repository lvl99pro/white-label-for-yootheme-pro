<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Translator overrides for brand-bearing strings a client can see. Keys are YOOtheme's English
 * source strings; `%s` is the brand. Strings shown only in panels hidden from clients (API Key,
 * System Check) and vendor statements ("requires YOOtheme Pro x.y") are left alone.
 */
final class Strings
{
    private const TEMPLATES = [
        'YOOtheme Help' => '%s Help',
        'YOOtheme' => '%s',
    ];

    /** @return array<string, string> */
    public static function resource(string $brand): array
    {
        return array_map(static fn(string $template): string => sprintf($template, $brand), self::TEMPLATES);
    }

    /**
     * Writes the resource as JSON (YOOtheme's Translator only reads files) and returns its path.
     * The name carries a content hash, so a changed brand never reads a stale file.
     */
    public static function file(string $brand, string $dir): string
    {
        $json = (string) json_encode(self::resource($brand), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = $dir . '/strings-' . AtomicFile::hash($json) . '.json';
        AtomicFile::writeOnce($path, $json);

        return $path;
    }
}
