<?php
declare(strict_types=1);

namespace App;

/** Append-only audit trail. Callers pass ids and codes only, never names, contacts or form values. */
final class Audit
{
    public static function log(string $actorType, ?int $actorId, string $action, ?string $targetType = null, ?string $targetId = null, string $result = 'ok', array $meta = []): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        Db::run(
            'INSERT INTO audit_logs (actor_type, actor_id, action, target_type, target_id, result, meta, ip_hmac) VALUES (?,?,?,?,?,?,?,?)',
            [$actorType, $actorId, $action, $targetType, $targetId, $result, $meta ? json_encode($meta) : null, $ip ? Crypto::hmac('ip:' . $ip) : null]
        );
    }
}
