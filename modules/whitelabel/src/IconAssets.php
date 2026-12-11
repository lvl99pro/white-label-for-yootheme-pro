<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * The agency icon in place of YOOtheme's admin icons, as a CSS mask: the icon's shape painted in
 * the current text colour, so hover, active and admin colour schemes keep working. Only the image's
 * alpha channel matters. Selectors are stronger than YOOtheme's, so load order does not matter;
 * `bin/audit` checks that YOOtheme still renders them.
 */
final class IconAssets
{
    public const WP_MENU_ID = 'toplevel_page_admin-ajax-action-yootheme-yootheme-customizer';

    /**
     * WordPress: the admin menu item (`AddAdminMenuButton`, an icon font on the `<li>` whose id WordPress
     * derives from the customizer route `admin-ajax.php?action=yootheme&yootheme=customizer`) and the
     * front-end admin bar node (`AddAdminBarButton`).
     */
    public static function wordpress(string $iconUrl): string
    {
        $url = Css::url($iconUrl);

        return '#adminmenu #' . self::WP_MENU_ID . ' div.wp-menu-image:before{'
            . 'content:"";background-color:currentColor;' . self::mask($url, '20px 20px') . '}'
            . '#wpadminbar #wp-admin-bar-yootheme .ab-icon:before{'
            . 'content:"";display:block;width:20px;height:20px;background-color:currentColor;' . self::mask($url, '20px 20px') . '}';
    }

    /**
     * Joomla: the administrator menu item (`.yo-quicklink-menu`, already a mask of YOOtheme's icon) and
     * the control-panel quick icon (`.yo-quicklink-cpanel`), both from `mod_yootheme_link`.
     */
    public static function joomla(string $iconUrl): string
    {
        $url = Css::url($iconUrl);

        return '.yo-quicklink-menu.yo-quicklink-menu{-webkit-mask-image:' . $url . ';mask-image:' . $url . '}'
            . '.yo-quicklink-cpanel.yo-quicklink-cpanel{background-color:currentColor;' . self::mask($url, 'contain') . '}';
    }

    private static function mask(string $url, string $size): string
    {
        $mask = $url . ' center/' . $size . ' no-repeat';

        return '-webkit-mask:' . $mask . ';mask:' . $mask;
    }
}
