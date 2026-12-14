<?php
require __DIR__ . '/../../src/db.php';
require __DIR__ . '/../../src/mcp.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/migrate.php';
require __DIR__ . '/../../src/settings.php';
require_once __DIR__ . '/../../src/forms.php';

const PAGES = ['dashboard' => 'Dashboard', 'forms' => 'Forms', 'connections' => 'MCP Connections', 'settings' => 'Settings', 'system' => 'System'];

/** Post/redirect/get with a one-time message. */
function go(string $page, string $type = '', string $text = '', array $extra = []): never
{
    if ($text !== '') $_SESSION['flash'] = ['type' => $type, 'text' => $text] + $extra;
    header('Location: ?page=' . urlencode($page));
    exit;
}

$installed = db_installed();
$page = array_key_exists($_GET['page'] ?? '', PAGES) ? $_GET['page'] : 'dashboard';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $back = array_key_exists($_POST['page'] ?? '', PAGES) ? $_POST['page'] : 'dashboard';

    if ($action === 'install' && !$installed) {
        // Open without login only while the DB is empty: it creates the tables and the first admin.
        [, $err] = migrations_run();
        if (!$err) go('dashboard');
        $error = $err;
    } elseif ($action === 'login') {
        if (admin_login($_POST['email'] ?? '', (string)($_POST['password'] ?? ''))) go('dashboard');
        $error = 'Invalid email or password.';
    } elseif ($action === 'logout') {
        session_destroy();
        header('Location: ./');
        exit;
    } elseif (admin_id()) {
        switch ($action) {
            case 'create_connection':
                $name = mb_substr(trim($_POST['name'] ?? '') ?: 'Untitled', 0, 100);
                $scope = ($_POST['scope'] ?? '') === 'read' ? 'read' : 'write';
                go('connections', 'ok', "Connection “{$name}” created.", ['token' => mcp_new_token($name, $scope), 'scope' => $scope]);
            case 'revoke_connection':
                db()->prepare('UPDATE mcp_connections SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL')->execute([(int)$_POST['id']]);
                go('connections', 'ok', 'Connection revoked.');
            case 'delete_form':
                $type = FORM_TYPES[$_POST['type'] ?? ''] ?? FORM_TYPES['birth_declaration'];
                db()->prepare("DELETE FROM {$type['table']} WHERE id = ?")->execute([(int)$_POST['id']]);
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Form #' . (int)$_POST['id'] . ' deleted.'];
                header('Location: ?page=forms&type=' . urlencode($_POST['type'] ?? ''));
                exit;
            case 'sync':
                [$applied, $err] = migrations_run();
                if ($err) go('system', 'err', "Sync stopped at $err" . ($applied ? ' (applied: ' . implode(', ', $applied) . ')' : ''));
                go('system', 'ok', $applied ? 'Applied: ' . implode(', ', $applied) : 'Already up to date.');
            case 'site_url':
                $url = normalise_site_url((string)($_POST['site_url'] ?? ''));
                if ($url === null) go('settings', 'err', 'Site URL must look like https://example.com or https://example.com/folder');
                setting_set('site_url', $url);
                go('settings', 'ok', $url === '' ? 'Site URL set to auto-detect.' : 'Site URL saved.');
            case 'change_password':
                $st = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
                $st->execute([admin_id()]);
                $new = (string)($_POST['new_password'] ?? '');
                if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$st->fetchColumn())) go('settings', 'err', 'Current password is wrong.');
                if (strlen($new) < 8) go('settings', 'err', 'New password must be at least 8 characters.');
                if ($new !== ($_POST['confirm_password'] ?? '')) go('settings', 'err', 'New passwords do not match.');
                db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), admin_id()]);
                go('settings', 'ok', 'Password changed.');
        }
        go($back);
    }
}

// CSV export streams directly, no layout.
if (admin_id() && $installed && ($_GET['export'] ?? '') === 'forms') {
    $key = isset(FORM_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : 'birth_declaration';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $key . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads Marathi correctly
    $st = db()->query('SELECT * FROM ' . FORM_TYPES[$key]['table'] . ' ORDER BY id');
    $first = true;
    while ($r = $st->fetch()) {
        if ($first) fputcsv($out, array_keys($r));
        $first = false;
        fputcsv($out, $r);
    }
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';

$view = !$installed ? 'install' : (!admin_id() ? 'login' : $page);
require __DIR__ . '/../../src/admin/layout.php';
