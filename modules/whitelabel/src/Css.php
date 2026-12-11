<?php

declare(strict_types=1);

namespace WhiteLabel;

/** Builds CSS values from settings without letting them break out of their string. */
final class Css
{
    /** Escapes every character outside [A-Za-z0-9 _-] as a CSS hex escape, for use inside "…". */
    public static function string(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            $out .= preg_match('/^[A-Za-z0-9 _-]$/', $char) === 1 ? $char : sprintf('\\%x ', mb_ord($char));
        }

        return $out;
    }

    public static function url(string $url): string
    {
        return 'url("' . self::string($url) . '")';
    }
}
