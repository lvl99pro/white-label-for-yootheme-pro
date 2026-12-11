<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Customizer entries hidden from clients and the theme config keys they own, from YOOtheme Pro
 * 5.0.x `theme-settings/config/customizer.php`. Re-check on every YOOtheme release.
 */
final class ProtectedKeys
{
    /** Items of the Settings menu (`customizer.sections.settings.fields.settings.items.*`). */
    public const MENU_ITEMS = ['api-key', 'advanced', 'systemcheck', 'about'];

    /** Panels (`customizer.panels.*`), including sub-panels reachable only from a hidden panel. */
    public const PANELS = ['api-key', 'advanced', 'systemcheck', 'about', 'image-quality'];

    /** Theme config keys edited only through the hidden panels. */
    public const CONFIG_KEYS = [
        'yootheme_apikey',
        'webp',
        'avif',
        'image_urls',
        'highlight',
        'image_quality_jpg',
        'image_quality_png_webp',
        'image_quality_jpg_webp',
        'image_quality_png_avif',
        'image_quality_jpg_avif',
    ];
}
