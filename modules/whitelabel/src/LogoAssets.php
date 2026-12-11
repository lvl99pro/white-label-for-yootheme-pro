<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * The customizer sidebar logo text is hard-coded in YOOtheme's JavaScript, outside i18n. CSS draws
 * the brand; a script gives the element the same accessible name.
 */
final class LogoAssets
{
    public static function css(string $brand): string
    {
        return '.yo-sidebar-logo{font-size:0!important}'
            . '.yo-sidebar-logo::after{content:"' . self::cssString($brand) . '";font-size:1.5rem}';
    }

    public static function script(string $brand): string
    {
        $value = (string) json_encode($brand, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

        // The sidebar renders after this script runs, so watch the DOM until the logo exists.
        return '(()=>{const b=' . $value . ',f=()=>{const h=document.querySelector(".yo-sidebar-logo");'
            . 'if(h&&h.getAttribute("aria-label")!==b){h.setAttribute("aria-label",b);h.title=b}};'
            . 'new MutationObserver(f).observe(document.documentElement,{childList:true,subtree:true});f()})()';
    }

    /** Escapes every character outside [A-Za-z0-9 _-] as a CSS hex escape. */
    private static function cssString(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            $out .= preg_match('/^[A-Za-z0-9 _-]$/', $char) === 1 ? $char : sprintf('\\%x ', mb_ord($char));
        }

        return $out;
    }
}
