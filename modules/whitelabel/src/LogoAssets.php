<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * The customizer sidebar logo text is hard-coded in YOOtheme's JavaScript, outside i18n. CSS hides
 * it and draws the agency logo image, or else the brand name; a script gives the element the brand
 * as its accessible name.
 *
 * Both travel in one inline script: YOOtheme's Joomla metadata manager drops inline `style:` values
 * (it only passes `link` entries to Joomla's asset manager), while inline scripts work everywhere.
 */
final class LogoAssets
{
    /** Height of the logo box: about the height of the sidebar's text logo. */
    public const LOGO_HEIGHT = '40px';

    /** @param string $logoUrl URL of the agency logo; '' draws the brand name instead */
    public static function css(string $brand, string $logoUrl = ''): string
    {
        $after = $logoUrl !== ''
            ? 'content:"";display:block;height:' . self::LOGO_HEIGHT . ';background:' . Css::url($logoUrl) . ' center/contain no-repeat'
            : 'content:"' . Css::string($brand) . '";font-size:1.5rem';

        return '.yo-sidebar-logo{font-size:0!important}.yo-sidebar-logo::after{' . $after . '}';
    }

    public static function script(string $brand, string $logoUrl = ''): string
    {
        $value = self::js($brand);
        $css = self::js(self::css($brand, $logoUrl));

        // Runs in <head>: the style is in place before the sidebar renders. The sidebar renders
        // after this script, so watch the DOM until the logo exists to set its accessible name.
        return '(()=>{const b=' . $value . ',s=document.createElement("style");s.id="whitelabel-logo";s.textContent=' . $css . ';'
            . 'document.head.appendChild(s);if(!b)return;const f=()=>{const h=document.querySelector(".yo-sidebar-logo");'
            . 'if(h&&h.getAttribute("aria-label")!==b){h.setAttribute("aria-label",b);h.title=b}};'
            . 'new MutationObserver(f).observe(document.documentElement,{childList:true,subtree:true});f()})()';
    }

    private static function js(string $text): string
    {
        return (string) json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
}
