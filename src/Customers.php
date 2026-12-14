<?php
declare(strict_types=1);

namespace App;

/** A customer is a verified (email, mobile) pair. Mobile alone is never unique or an identity. */
final class Customers
{
    public static function findOrCreate(string $mobile, string $email): int
    {
        $mh = Crypto::mobileHash($mobile);
        $eh = Crypto::emailHash($email);
        $row = Db::one('SELECT id FROM customers WHERE mobile_hmac = ? AND email_hmac = ? ORDER BY id DESC LIMIT 1', [$mh, $eh]);
        if ($row) {
            Db::run('UPDATE customers SET email_verified_at = NOW() WHERE id = ?', [$row['id']]);
            return (int) $row['id'];
        }
        return Db::insert(
            'INSERT INTO customers (mobile_enc, mobile_hmac, email_enc, email_hmac, email_verified_at, purge_after) VALUES (?,?,?,?,NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))',
            [Crypto::encrypt($mobile), $mh, Crypto::encrypt($email), $eh, (int) Config::get('RETENTION_DRAFT_DAYS', '7')]
        );
    }

    /** @return array{mobile: ?string, email: ?string} */
    public static function contact(int $customerId): array
    {
        $row = Db::one('SELECT mobile_enc, email_enc FROM customers WHERE id = ?', [$customerId]) ?? [];
        return [
            'mobile' => isset($row['mobile_enc']) ? Crypto::decrypt($row['mobile_enc']) : null,
            'email' => isset($row['email_enc']) ? Crypto::decrypt($row['email_enc']) : null,
        ];
    }

    /** Admin-only lookup. @return int[] */
    public static function idsByMobile(string $mobile): array
    {
        $normalized = Crypto::normalizeMobile($mobile);
        return $normalized === null ? [] : array_map('intval', array_column(Db::all('SELECT id FROM customers WHERE mobile_hmac = ?', [Crypto::mobileHash($normalized)]), 'id'));
    }
}
