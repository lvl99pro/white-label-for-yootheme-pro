<?php

declare(strict_types=1);

namespace WhiteLabel\Joomla;

use WhiteLabel\Listener\ApiKeyListener;
use WhiteLabel\Platform;

return [
    'services' => [
        Platform::class => JoomlaPlatform::class,
    ],

    // Joomla events go under `actions` (YOOtheme's ActionLoader registers them on Joomla's dispatcher).
    'actions' => [
        // Before YOOtheme prints the customizer data (LoadCustomizerData, priority 0).
        'onBeforeCompileHead' => [ApiKeyListener::class => ['@handle', 10]],
    ],
];
