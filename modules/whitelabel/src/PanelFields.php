<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Derives what a client must not reach from the live customizer config, so fields that other
 * extensions add to a hidden panel (e.g. YOOedge Images' `edge_images` in Advanced) are covered too.
 */
final class PanelFields
{
    /** Field types that hold no theme config value. */
    private const NO_VALUE = ['description', 'cache', 'config', 'button-panel'];

    /**
     * Hidden panels: `ProtectedKeys::PANELS` plus every sub-panel opened from one of them through a
     * `button-panel` field (Advanced → Image Quality), followed transitively.
     *
     * @param array<mixed> $customizer value of config `customizer`, or YOOtheme's `customizer.php`
     * @return list<string>
     */
    public static function hiddenPanels(array $customizer): array
    {
        $panels = is_array($customizer['panels'] ?? null) ? $customizer['panels'] : [];
        $hidden = ProtectedKeys::PANELS;

        for ($i = 0; $i < count($hidden); $i++) {
            $fields = $panels[$hidden[$i]]['fields'] ?? null;
            foreach (self::flatten(is_array($fields) ? $fields : []) as $field) {
                $target = $field['panel'] ?? null;
                if (($field['type'] ?? null) === 'button-panel' && is_string($target) && !in_array($target, $hidden, true)) {
                    $hidden[] = $target;
                }
            }
        }

        return $hidden;
    }

    /**
     * Theme config keys edited through the hidden panels.
     *
     * @param array<mixed> $customizer
     * @return list<string> sorted, unique
     */
    public static function keys(array $customizer): array
    {
        $panels = is_array($customizer['panels'] ?? null) ? $customizer['panels'] : [];
        $keys = [];

        foreach (self::hiddenPanels($customizer) as $panel) {
            $fields = $panels[$panel]['fields'] ?? null;
            foreach (self::flatten(is_array($fields) ? $fields : []) as $name => $field) {
                if (!in_array($field['type'] ?? null, self::NO_VALUE, true) && self::isKey($name)) {
                    $keys[$name] = true;
                }
            }
        }

        $keys = array_keys($keys);
        sort($keys);

        return $keys;
    }

    /** Config key names the guard accepts: YOOtheme style names, dotted paths, no leading `_`. */
    public static function isKey(string $name): bool
    {
        return preg_match('/^[A-Za-z][A-Za-z0-9_\-]*(\.[A-Za-z0-9_\-]+)*$/', $name) === 1;
    }

    /**
     * Fields by effective name (`name` overrides the array key); containers (`fields`) are expanded.
     *
     * @param array<mixed> $fields
     * @return array<string, array<mixed>>
     */
    private static function flatten(array $fields): array
    {
        $out = [];

        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            if (is_array($field['fields'] ?? null)) {
                $out += self::flatten($field['fields']);
                continue;
            }
            $name = $field['name'] ?? $key;
            if (is_string($name) || is_int($name)) {
                $out[(string) $name] = $field;
            }
        }

        return $out;
    }
}
