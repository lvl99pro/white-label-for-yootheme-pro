<?php

declare(strict_types=1);

namespace WhiteLabel;

return [
    'events' => [
        'customizer.init' => [Listener\CustomizerListener::class => ['@handle', -15]],
        'config.save' => [Listener\SaveListener::class => ['@handle', 10]],
    ],
];
