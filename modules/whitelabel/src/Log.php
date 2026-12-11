<?php

declare(strict_types=1);

namespace WhiteLabel;

/** One JSON line per event on the PHP error log. Never pass secrets or config values here. */
final class Log
{
    /** @param array<string, scalar|list<string>|null> $fields */
    public static function write(string $level, string $event, array $fields = []): void
    {
        error_log((string) json_encode(['plugin' => 'whitelabel', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES));
    }
}
