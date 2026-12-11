<?php

// e2e only: stands in for a third-party extension (like YOOedge Images) that adds a field to the
// Advanced panel on `customizer.init` at -10. run.sh copies it into the installed plugin's modules/
// for the test run; it never ships in a build.

declare(strict_types=1);

namespace WhiteLabelE2E;

use YOOtheme\Config;

final class ThirdPartyField
{
    public function __construct(private readonly Config $config) {}

    public function handle(): void
    {
        $this->config->set('customizer.panels.advanced.fields.whitelabel_e2e_field', [
            'label' => 'E2E third-party field',
            'description' => 'Added by the White Label e2e suite.',
        ]);
    }
}

return [
    'events' => [
        'customizer.init' => [ThirdPartyField::class => ['@handle', -10]],
    ],
];
