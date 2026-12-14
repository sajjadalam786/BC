<?php
declare(strict_types=1);

namespace App;

/**
 * Application-layer encryption (AES-256-GCM via OpenSSL, available on every Hostinger/XAMPP PHP) and keyed HMAC lookups.
 * ENC_KEY and HMAC_KEY live in .env outside the web root and must differ.
 * Ciphertext is stored as "v1:<base64>" so keys can be rotated later by adding v2.
 */
final class Crypto
{
    private static function key(string $name): string
    {
        $key = base64_decode(Config::get($name), true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException("$name must be 32 random bytes, base64-encoded");
        }
        if ($name === 'HMAC_KEY' && Config::get('HMAC_KEY') === Config::get('ENC_KEY')) {
            throw new \RuntimeException('HMAC_KEY must be different from ENC_KEY');
        }
        return $key;
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key('ENC_KEY'), OPENSSL_RAW_DATA, $iv, $tag, 'v1', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $stored): string
    {
        $raw = str_starts_with($stored, 'v1:') ? base64_decode(substr($stored, 3), true) : false;
        $plain = $raw === false || strlen($raw) < 28 ? false
            : openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key('ENC_KEY'), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'v1');
        if ($plain === false) {
            throw new \RuntimeException('Decryption failed');
        }
        return $plain;
    }

    public static function encryptJson(array $data): string
    {
        return self::encrypt(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public static function decryptJson(string $stored): array
    {
        return json_decode(self::decrypt($stored), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Keyed hash, hex. Callers prefix a purpose ("mobile:", "email:", "otp:") so hashes never collide across uses. */
    public static function hmac(string $value): string
    {
        return hash_hmac('sha256', $value, self::key('HMAC_KEY'));
    }

    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Indian mobile in any common format -> +91XXXXXXXXXX, or null if invalid. */
    public static function normalizeMobile(string $mobile): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', $mobile) ?? '';
        return preg_match('/^(?:\+?91|0)?([6-9]\d{9})$/', $digits, $m) ? '+91' . $m[1] : null;
    }

    public static function mobileHash(string $normalized): string
    {
        return self::hmac('mobile:' . $normalized);
    }

    public static function emailHash(string $email): string
    {
        return self::hmac('email:' . strtolower(trim($email)));
    }

    public static function maskEmail(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return substr($user, 0, 1) . '***@' . substr($domain, 0, 1) . '***' . (strrchr($domain, '.') ?: '');
    }

    public static function maskMobile(string $mobile): string
    {
        return substr($mobile, 0, 3) . '******' . substr($mobile, -4);
    }
}
