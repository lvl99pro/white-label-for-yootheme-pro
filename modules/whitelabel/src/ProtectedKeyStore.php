<?php

declare(strict_types=1);

namespace WhiteLabel;

use YOOtheme\Storage;

/**
 * Carries the keys derived by `PanelFields` from the customizer request (where panels are known) to
 * the save requests (where they are not). Kept in YOOtheme's Storage, which lives in the database
 * (WordPress option `yootheme`, Joomla `#__extensions.custom_data`), so clearing a cache cannot
 * drop it. `ProtectedKeys::CONFIG_KEYS` stays the floor when nothing is stored.
 */
final class ProtectedKeyStore
{
    public const STORAGE_KEY = 'whitelabel_protected_keys';

    /** @param list<string> $keys */
    public static function save(Storage $storage, array $keys): void
    {
        if ($storage->get(self::STORAGE_KEY) !== $keys) {
            $storage->set(self::STORAGE_KEY, $keys);
        }
    }

    /** @return list<string> */
    public static function load(Storage $storage): array
    {
        return self::merge($storage->get(self::STORAGE_KEY));
    }

    /** @return list<string> the floor plus the valid stored keys, sorted and unique */
    public static function merge(mixed $stored): array
    {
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
