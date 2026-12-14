<?php
declare(strict_types=1);

namespace App;

/** Staff login: password + TOTP for every account, 5 failures lock the account for 15 minutes. */
final class AdminAuth
{
    public const ROLES = ['operator' => 1, 'admin' => 2, 'super_admin' => 3];

    public static function create(string $username, string $password, string $role): string
    {
        if (!isset(self::ROLES[$role]) || !preg_match('/^[a-z0-9._-]{3,60}$/', $username) || strlen($password) < 12) {
            throw new UserError('Username: 3-60 lowercase letters/digits/._- ; password: at least 12 characters; role: operator, admin or super_admin.');
        }
        $secret = Totp::newSecret();
        Db::run(
            'INSERT INTO admin_users (username, password_hash, role, totp_secret_enc) VALUES (?,?,?,?)',
            [$username, password_hash($password, PASSWORD_DEFAULT), $role, Crypto::encrypt($secret)]
        );
        return $secret;
    }

    public static function login(string $username, string $password, string $code): array
    {
        RateLimit::enforce('admin_login', Http::ip(), 20, 900);
        $user = Db::one('SELECT * FROM admin_users WHERE username = ? AND status = "active"', [$username]);
        if ($user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
            throw new UserError('Account temporarily locked. Try again in 15 minutes.', 423);
        }
        $ok = $user && password_verify($password, $user['password_hash']) && Totp::verify(Crypto::decrypt($user['totp_secret_enc']), $code);
        if (!$ok) {
            if ($user) {
                Db::run('UPDATE admin_users SET failed_logins = failed_logins + 1, locked_until = IF(failed_logins + 1 >= 5, DATE_ADD(NOW(), INTERVAL 15 MINUTE), locked_until) WHERE id = ?', [$user['id']]);
            }
            Audit::log('admin', $user ? (int) $user['id'] : null, 'admin.login', null, null, 'rejected');
            throw new UserError('Wrong username, password or code.', 401);
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::run('UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        Db::run('UPDATE admin_users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$user['id']]);
        Audit::log('admin', (int) $user['id'], 'admin.login');
        return ['id' => (int) $user['id'], 'username' => $user['username'], 'role' => $user['role']];
    }

    public static function can(?array $admin, string $minRole): bool
    {
        return $admin !== null && self::ROLES[$admin['role']] >= self::ROLES[$minRole];
    }
}
