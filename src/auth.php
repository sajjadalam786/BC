<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();

function admin_id(): ?int
{
    return $_SESSION['admin_id'] ?? null;
}

function admin_login(string $email, string $pass): bool
{
    $st = db()->prepare('SELECT id, password_hash FROM admins WHERE email = ?');
    $st->execute([strtolower(trim($email))]);
    $a = $st->fetch();
    if (!$a || !password_verify($pass, $a['password_hash'])) return false;
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$a['id'];
    return true;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Bad CSRF token, reload the page.');
    }
}

/** Gate for form pages: sends guests to the admin login. */
function require_admin(): void
{
    if (admin_id()) return;
    header('Location: admin/');
    exit;
}
