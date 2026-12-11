<?php

declare(strict_types=1);

namespace WhiteLabel;

/** Resets protected keys in a theme config save to their stored values. */
final class SaveGuard
{
    /**
     * @param array<mixed> $values config posted to the save endpoint
     * @param array<mixed> $stored config as stored before the save
     * @return array{values: array<mixed>, reset: list<string>} reset = stored keys the request tried to
     *         change. Keys that were never stored are dropped silently: the customizer posts the whole
     *         config, defaults included, so their presence says nothing about intent.
     */
    public static function apply(array $values, array $stored): array
    {
        $reset = [];

        foreach (ProtectedKeys::CONFIG_KEYS as $key) {
            $had = array_key_exists($key, $stored);

            if ($had && array_key_exists($key, $values) && $values[$key] !== $stored[$key]) {
                $reset[] = $key;
            }

            if ($had) {
                $values[$key] = $stored[$key];
            } else {
                unset($values[$key]);
            }
        }

        return ['values' => $values, 'reset' => $reset];
    }
}
