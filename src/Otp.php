<?php
declare(strict_types=1);

namespace App;

/** 6-digit email codes: 10-minute expiry, 5 attempts, single use. Only a keyed hash of the code is stored. */
final class Otp
{
    public static function send(string $email, string $purpose = 'login'): void
    {
        $code = (string) random_int(100000, 999999);
        Db::run(
            'INSERT INTO otp_codes (email_hmac, code_hash, purpose, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
            [Crypto::emailHash($email), Crypto::hmac("otp:$purpose:$code"), $purpose]
        );
        $name = Config::get('BUSINESS_NAME', 'Birth Declaration Form Help');
        if (!Mailer::send($email, "Your verification code: $code", "Your $name verification code is $code\n\nIt expires in 10 minutes. If you did not request it, ignore this email.")) {
            Log::error('OTP email could not be sent');
            throw new UserError('We could not send the email right now. Please check the address or try again shortly.', 502);
        }
    }

    public static function verify(string $email, string $code, string $purpose = 'login'): bool
    {
        $row = Db::one(
            'SELECT id, code_hash, attempts FROM otp_codes WHERE email_hmac = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [Crypto::emailHash($email), $purpose]
        );
        if (!$row || $row['attempts'] >= 5) {
            return false;
        }
        Db::run('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
        if (!hash_equals($row['code_hash'], Crypto::hmac("otp:$purpose:" . trim($code)))) {
            return false;
        }
        return Db::run('UPDATE otp_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$row['id']])->rowCount() === 1;
    }
}
