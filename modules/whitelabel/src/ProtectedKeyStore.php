<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Carries the keys derived by `PanelFields` from the customizer request (where panels are known) to
 * the save request (where they are not). A client must open the customizer before saving, so the
 * file is refreshed by the same session that saves. `ProtectedKeys::CONFIG_KEYS` stays the floor
 * when the file is missing or unreadable.
 */
final class ProtectedKeyStore
{
    private const FILE = 'protected-keys.json';

    /** @param list<string> $keys */
    public static function save(string $dir, array $keys): void
    {
        $json = (string) json_encode($keys, JSON_UNESCAPED_SLASHES);
        $path = $dir . '/' . self::FILE;

        if (!is_file($path) || file_get_contents($path) !== $json) {
            AtomicFile::replace($path, $json);
        }
    }

    /** @return list<string> the floor plus the stored keys, sorted and unique */
    public static function load(string $dir): array
    {
        $path = $dir . '/' . self::FILE;
        $raw = is_file($path) ? file_get_contents($path) : false;
        $stored = is_string($raw) ? json_decode($raw, true) : null;
        $keys = ProtectedKeys::CONFIG_KEYS;

        foreach (is_array($stored) ? $stored : [] as $key) {
            if (is_string($key) && PanelFields::isKey($key)) {
                $keys[] = $key;
            }
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }
}
