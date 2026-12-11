<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * The customizer sidebar logo text is hard-coded in YOOtheme's JavaScript, outside i18n. CSS draws
 * the brand; a script gives the element the same accessible name.
 *
 * Both travel in one inline script: YOOtheme's Joomla metadata manager drops inline `style:` values
 * (it only passes `link` entries to Joomla's asset manager), while inline scripts work everywhere.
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
        $value = self::js($brand);
        $css = self::js(self::css($brand));

        // Runs in <head>: the style is in place before the sidebar renders. The sidebar renders
        // after this script, so watch the DOM until the logo exists to set its accessible name.
        return '(()=>{const b=' . $value . ',s=document.createElement("style");s.id="whitelabel-logo";s.textContent=' . $css . ';'
            . 'document.head.appendChild(s);const f=()=>{const h=document.querySelector(".yo-sidebar-logo");'
            . 'if(h&&h.getAttribute("aria-label")!==b){h.setAttribute("aria-label",b);h.title=b}};'
            . 'new MutationObserver(f).observe(document.documentElement,{childList:true,subtree:true});f()})()';
    }

    private static function js(string $text): string
    {
        return (string) json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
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
