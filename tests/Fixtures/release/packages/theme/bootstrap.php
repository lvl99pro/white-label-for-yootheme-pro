<?php

// Synthetic stand-in for a YOOtheme module bootstrap (only the listener blocks matter).
return [
    'events' => [
        'customizer.init' => [
            Listener\LoadCustomizerData::class => '@handle',
            Listener\LoadConfigData::class => ['@handle', -20],
        ],
        'config.save' => [Listener\SaveBuilderLayouts::class => '@handle'],
    ],
];
