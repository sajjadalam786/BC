<?php
declare(strict_types=1);

namespace App;

/** Fixed-window counters in MySQL (shared hosting has no Redis). */
final class RateLimit
{
    public static function hit(string $name, string $who, int $limit, int $windowSeconds): bool
    {
        $key = substr(Crypto::hmac("rl:$name:$who"), 0, 40);
        $start = intdiv(time(), $windowSeconds) * $windowSeconds;
        Db::run('INSERT INTO rate_limits (bucket_key, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$key, $start]);
        return (int) Db::one('SELECT hits FROM rate_limits WHERE bucket_key = ? AND window_start = ?', [$key, $start])['hits'] <= $limit;
    }

    public static function enforce(string $name, string $who, int $limit, int $windowSeconds): void
    {
        if (!self::hit($name, $who, $limit, $windowSeconds)) {
            throw new UserError('Too many attempts. Please wait a few minutes and try again.', 429);
        }
    }
}
