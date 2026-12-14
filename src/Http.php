<?php
declare(strict_types=1);

namespace App;

final class Http
{
    public static function startSession(string $name): void
    {
        session_name($name);
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => self::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
        // 30-minute idle timeout.
        if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 1800) {
            session_unset();
            session_regenerate_id(true);
        }
        $_SESSION['last_seen'] = time();
    }

    public static function isHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf'] ??= Crypto::token();
    }

    public static function checkCsrf(mixed $token): void
    {
        if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
            throw new UserError('Your session expired. Please reload the page.', 403);
        }
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'cli';
    }

    public static function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    public static function securityHeaders(string $csp): void
    {
        header("Content-Security-Policy: $csp");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: DENY');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
