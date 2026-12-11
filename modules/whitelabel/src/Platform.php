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

    /**
     * URL of a media item named by an image setting (logo, icon), or '' when it is not an image of
     * this site. The URL is used inside CSS `url("…")`.
     */
    public function imageUrl(string $ref): string;

    /** Writable directory for generated files (translator resources), without trailing slash. */
    public function cacheDir(): string;
}
