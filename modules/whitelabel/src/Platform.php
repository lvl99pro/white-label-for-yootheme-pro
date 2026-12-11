<?php

declare(strict_types=1);

namespace WhiteLabel;

/** What the core needs from the CMS. */
interface Platform
{
    public function settings(): Settings;

    /** Client = may open the YOOtheme customizer but is not the agency. */
    public function isClient(): bool;

    /** @return array<string, mixed> the theme config as stored before the current save */
    public function storedThemeConfig(): array;

    /** Writable directory for generated files (translator resources), without trailing slash. */
    public function cacheDir(): string;
}
