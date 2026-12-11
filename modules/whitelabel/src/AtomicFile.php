<?php

declare(strict_types=1);

namespace WhiteLabel;

/** Writes generated files once, atomically (temp file + rename), so readers never see a partial file. */
final class AtomicFile
{
    public static function writeOnce(string $path, string $content): void
    {
        if (!is_file($path)) {
            self::replace($path, $content);
        }
    }

    /** Writes or overwrites `$path`; the rename is atomic on the same filesystem. */
    public static function replace(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0o755, true) && !is_dir($dir)) {
            throw new \RuntimeException("whitelabel: cannot create {$dir}");
        }

        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException("whitelabel: cannot write {$path}");
        }
    }

    /** Short content hash for file names: a changed content always gets a new name. */
    public static function hash(string $content): string
    {
        return substr(hash('sha256', $content), 0, 16);
    }
}
