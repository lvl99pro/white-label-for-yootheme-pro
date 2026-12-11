<?php

declare(strict_types=1);

namespace WhiteLabel\Joomla;

use WhiteLabel\Platform;

return [
    'services' => [
        Platform::class => JoomlaPlatform::class,
    ],
];
