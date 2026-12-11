<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\CustomizerPruner;
use WhiteLabel\Log;
use WhiteLabel\LogoAssets;
use WhiteLabel\Platform;
use WhiteLabel\Strings;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Translator;

/**
 * `customizer.init` at -10: after YOOtheme loads its strings and sets `customizer.name` (0),
 * before it exports translator resources to JavaScript (-20).
 */
final class CustomizerListener
{
    public function __construct(
        private readonly Config $config,
        private readonly Translator $translator,
        private readonly Metadata $metadata,
        private readonly Platform $platform,
    ) {}

    public function handle(): void
    {
        $settings = $this->platform->settings();

        if ($settings->hasBrand()) {
            $this->config->set('customizer.name', $settings->brand);
            $this->metadata->set('style:whitelabel-logo', LogoAssets::css($settings->brand));
            $this->metadata->set('script:whitelabel-logo', LogoAssets::script($settings->brand));

            try {
                $this->translator->addResource(Strings::file($settings->brand, $this->platform->cacheDir()));
            } catch (\RuntimeException $e) {
                // Degraded: the name and logo are still rebranded, only translated strings are not.
                Log::write('WARN', 'strings_unavailable', ['reason' => $e->getMessage()]);
            }
        }

        if ($settings->helpUrl !== '') {
            $this->config->set('customizer.help', $settings->helpUrl);
        }

        if ($this->platform->isClient() && ($settings->hideTechnical || $settings->hideHelp)) {
            $customizer = $this->config->get('customizer');
            if (is_array($customizer)) {
                $this->config->set('customizer', CustomizerPruner::prune($customizer, $settings->hideTechnical, $settings->hideHelp));
            }
        }
    }
}
