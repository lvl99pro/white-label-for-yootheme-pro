<?php

// Synthetic stand-in for YOOtheme's theme-settings/config/customizer.php: same shape, made-up labels.
return [
    'sections' => [
        'settings' => [
            'fields' => [
                'settings' => [
                    'type' => 'menu',
                    'items' => ['favicon' => 'a', 'api-key' => 'b', 'advanced' => 'c', 'systemcheck' => 'd', 'about' => 'e'],
                ],
            ],
        ],
    ],
    'panels' => [
        'api-key' => [
            'fields' => [
                'yootheme_apikey' => ['label' => 'k'],
                'yootheme_apikey_warning' => ['type' => 'description'],
            ],
        ],
        'advanced' => [
            'fields' => [
                'webp' => ['type' => 'checkbox'],
                'avif' => ['type' => 'checkbox'],
                '_image_quality' => ['type' => 'button-panel', 'panel' => 'image-quality'],
                'image_urls' => ['type' => 'checkbox'],
                'highlight' => ['type' => 'select'],
                'clear_cache' => ['type' => 'cache'],
                '_config' => ['type' => 'config'],
            ],
        ],
        'systemcheck' => [],
        'about' => [],
        'image-quality' => [
            'fields' => [
                '_description' => ['type' => 'description'],
                'image_quality_jpg' => [],
                'image_quality_png_webp' => [],
                'image_quality_jpg_webp' => [],
                'image_quality_png_avif' => [],
                'image_quality_jpg_avif' => [],
            ],
        ],
        'favicon' => ['fields' => ['favicon' => []]],
    ],
];
