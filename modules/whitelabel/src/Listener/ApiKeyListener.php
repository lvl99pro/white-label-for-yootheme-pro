<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\Platform;
use YOOtheme\Config;

/**
 * Removes the YOOtheme API key from the customizer data a client's browser receives. YOOtheme adds
 * it after `customizer.init` (WordPress: the whole theme config; Joomla: the update-site key), so
 * this runs right before the data is printed: WordPress `admin_footer` / `wp_footer`, Joomla
 * `onBeforeCompileHead`. The save guard does not need the value in the page.
 */
final class ApiKeyListener
{
    private const PATH = 'customizer.config.yootheme_apikey';

    public function __construct(
        private readonly Config $config,
        private readonly Platform $platform,
    ) {}

    public function handle(): void
    {
        if ($this->config->get(self::PATH) === null) {
            return;
        }

        if ($this->platform->settings()->hideTechnical && $this->platform->isClient()) {
            $this->config->del(self::PATH);
        }
    }
}
