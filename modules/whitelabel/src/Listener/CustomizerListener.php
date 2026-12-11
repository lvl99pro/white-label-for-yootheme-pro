<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\CustomizerPruner;
use WhiteLabel\Log;
use WhiteLabel\LogoAssets;
use WhiteLabel\PanelFields;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Strings;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Translator;

/**
 * `customizer.init` at -15: after YOOtheme loads its strings and sets `customizer.name` (0) and after
 * extensions add their fields (commonly -10, e.g. YOOedge Images), before YOOtheme exports the
 * config and translator resources to JavaScript (-20). `bin/audit` checks these priorities.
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
            $this->metadata->set('script:whitelabel-logo', LogoAssets::script($settings->brand));

            try {
                $localized = Strings::localized($this->translator->trans(...));
                $this->translator->addResource(Strings::file($settings->brand, $this->platform->cacheDir(), $localized));
            } catch (\RuntimeException $e) {
                // Degraded: the name and logo are still rebranded, only translated strings are not.
                Log::write('WARN', 'strings_unavailable', ['reason' => $e->getMessage()]);
            }
        }

        if ($settings->helpUrl !== '') {
            $this->config->set('customizer.help', $settings->helpUrl);
        }

        $customizer = $this->config->get('customizer');
        if (!is_array($customizer)) {
            return;
        }

        if ($settings->hideTechnical) {
            // Before pruning: the save request needs the keys of the panels about to be removed.
            try {
                ProtectedKeyStore::save($this->platform->cacheDir(), PanelFields::keys($customizer));
            } catch (\RuntimeException $e) {
                // Degraded: the guard falls back to ProtectedKeys::CONFIG_KEYS.
                Log::write('WARN', 'protected_keys_unavailable', ['reason' => $e->getMessage()]);
            }
        }

        if ($this->platform->isClient() && ($settings->hideTechnical || $settings->hideHelp)) {
            $this->config->set('customizer', CustomizerPruner::prune($customizer, $settings->hideTechnical, $settings->hideHelp));
        }
    }
}
