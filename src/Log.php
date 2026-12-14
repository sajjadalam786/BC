<?php
declare(strict_types=1);

namespace App;

/** Error logging with personal data stripped: emails and long digit runs (mobile, Aadhaar) are masked. */
final class Log
{
    public static function redact(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text) ?? '';
        return preg_replace('/\d{6,}/', '[number]', $text) ?? '';
    }

    public static function error(string $message, array $context = []): void
    {
        error_log('[app] ' . self::redact($message . ($context ? ' ' . json_encode($context) : '')));
    }

    public static function uncaught(\Throwable $e): void
    {
        $ref = bin2hex(random_bytes(4));
        self::error(sprintf('%s ref=%s %s:%d %s', $e::class, $ref, $e->getFile(), $e->getLine(), $e->getMessage()));
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Error ref $ref: " . $e->getMessage() . "\n");
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => "Something went wrong. Reference: $ref"]);
    }
}
