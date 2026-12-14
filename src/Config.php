<?php
declare(strict_types=1);

namespace App;

/** Reads KEY=VALUE lines from .env (kept outside the web root), falling back to real environment variables. */
final class Config
{
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new \RuntimeException("Cannot read $file: check its owner/permissions for the web server user");
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            // Inline comments need a space before '#', so values like passwords may contain '#'.
            $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
            self::$values[$key] = trim($value, "\"'");
        }
    }

    public static function get(string $key, ?string $default = null): string
    {
        $env = getenv($key);
        $value = self::$values[$key] ?? ($env !== false ? $env : $default);
        if ($value === null) {
            throw new \RuntimeException("Missing configuration value: $key");
        }
        return $value;
    }

    public static function set(string $key, string $value): void
    {
        self::$values[$key] = $value;
    }

    /** Unknown or missing APP_ENV is treated as production, the safe default. */
    public static function isProduction(): bool
    {
        return self::get('APP_ENV', 'production') === 'production';
    }
}
