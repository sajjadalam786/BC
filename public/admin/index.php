<?php
require __DIR__ . '/../../src/db.php';
require __DIR__ . '/../../src/mcp.php';
require __DIR__ . '/../../src/auth.php';
require __DIR__ . '/../../src/migrate.php';

$installed = db_installed();
$msg = '';
$newToken = null;
$syncResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'install' && !$installed) {
        // Open without login only while the DB is empty: it creates the tables and the first admin.
        [$applied, $err] = migrations_run();
        if (!$err) {
            header('Location: ./');
            exit;
        }
        $msg = $err;
    } elseif ($action === 'login') {
        if (admin_login($_POST['email'] ?? '', (string)($_POST['password'] ?? ''))) {
            header('Location: ./');
            exit;
        }
        $msg = 'Invalid email or password.';
    } elseif ($action === 'logout') {
        session_destroy();
        header('Location: ./');
        exit;
    } elseif (admin_id()) {
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '') ?: 'Untitled';
            $scope = ($_POST['scope'] ?? '') === 'read' ? 'read' : 'write';
            $newToken = ['name' => $name, 'scope' => $scope, 'token' => mcp_new_token(mb_substr($name, 0, 100), $scope)];
        } elseif ($action === 'revoke') {
            db()->prepare('UPDATE mcp_connections SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL')->execute([(int)$_POST['id']]);
            header('Location: ./');
            exit;
        } elseif ($action === 'sync') {
            $syncResult = migrations_run();
        }
    }
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = preg_replace('#/public$#', '', rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/'));
$mcpUrl = "$scheme://{$_SERVER['HTTP_HOST']}$base/mcp.php";
$pending = $installed ? migrations_pending() : [];
$tokens = admin_id() ? db()->query('SELECT * FROM mcp_connections ORDER BY revoked_at IS NOT NULL, id DESC')->fetchAll() : [];
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin · MCP Connections</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<?php if (!$installed): ?>
    <form method="post" class="paper admin-box">
        <h2>Install Database</h2>
        <p>Database is empty. This creates all tables and the admin account from <code>migrations/</code>.</p>
        <?php if ($msg): ?><p class="err"><?= e($msg) ?></p><?php endif ?>
        <?= $csrf ?>
        <button name="action" value="install">Install</button>
    </form>
<?php elseif (!admin_id()): ?>
    <form method="post" class="paper admin-box">
        <h2>Admin Login</h2>
        <?php if ($msg): ?><p class="err"><?= e($msg) ?></p><?php endif ?>
        <?= $csrf ?>
        <input type="hidden" name="action" value="login">
        <label>Email <input type="email" name="email" required autocomplete="username"></label>
        <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
        <button>Login</button>
    </form>
<?php else: ?>
    <nav class="toolbar">
        <a href="../">+ New Form</a>
        <a href="../list.php">All Forms</a>
        <form method="post"><?= $csrf ?><button name="action" value="logout">Logout</button></form>
    </nav>
    <div class="paper admin">
        <h2>Database Sync</h2>
        <?php if ($syncResult): [$applied, $err] = $syncResult; ?>
            <?php if ($applied): ?><p class="ok">Applied: <?= e(implode(', ', $applied)) ?></p><?php endif ?>
            <?php if ($err): ?><p class="err">Failed at <?= e($err) ?></p><?php elseif (!$applied): ?><p class="ok">Already up to date.</p><?php endif ?>
        <?php endif ?>
        <form method="post" class="create"><?= $csrf ?>
            <span><?= $pending ? count($pending) . ' pending: <code>' . e(implode(', ', $pending)) . '</code>' : 'Database is up to date.' ?></span>
            <button name="action" value="sync" <?= $pending ? '' : 'disabled' ?>>Sync database</button>
        </form>

        <h2>MCP Connections</h2>
        <p>Server URL: <code><?= e($mcpUrl) ?></code></p>

        <?php if ($newToken): $t = $newToken['token']; $slug = 'birth-form'; ?>
            <div class="newtoken">
                <p><strong>Token for “<?= e($newToken['name']) ?>” (<?= $newToken['scope'] ?>)</strong>. Copy it now, it won't be shown again.</p>
                <pre><?= e($t) ?></pre>

                <h4>Claude Code</h4>
                <pre>claude mcp add --transport http <?= $slug ?> <?= e($mcpUrl) ?> --header "Authorization: Bearer <?= e($t) ?>"</pre>

                <h4>Claude Desktop / Cursor / any stdio client (claude_desktop_config.json, mcp.json)</h4>
                <pre><?= e(json_encode(['mcpServers' => [$slug => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $mcpUrl, '--header', "Authorization: Bearer $t"]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>

                <h4>URL-only clients (no custom headers)</h4>
                <pre><?= e("$mcpUrl?key=$t") ?></pre>
            </div>
        <?php endif ?>

        <form method="post" class="create">
            <?= $csrf ?>
            <input name="name" placeholder="Connection name, e.g. My Claude" required maxlength="100">
            <select name="scope">
                <option value="write">Read + fill forms</option>
                <option value="read">Read only</option>
            </select>
            <button name="action" value="create">Generate connection</button>
        </form>

        <table class="list">
            <tr><th>Name</th><th>Token</th><th>Access</th><th>Created</th><th>Last used</th><th></th></tr>
            <?php foreach ($tokens as $tk): ?>
                <tr class="<?= $tk['revoked_at'] ? 'revoked' : '' ?>">
                    <td><?= e($tk['name']) ?></td>
                    <td><code><?= e($tk['token_prefix']) ?>…</code></td>
                    <td><?= $tk['scope'] ?></td>
                    <td><?= e($tk['created_at']) ?></td>
                    <td><?= e($tk['last_used_at'] ?? '—') ?></td>
                    <td><?php if ($tk['revoked_at']): ?>Revoked<?php else: ?>
                        <form method="post" onsubmit="return confirm('Revoke this connection?')"><?= $csrf ?>
                            <input type="hidden" name="id" value="<?= $tk['id'] ?>"><button name="action" value="revoke">Revoke</button></form>
                    <?php endif ?></td>
                </tr>
            <?php endforeach ?>
            <?php if (!$tokens): ?><tr><td colspan="6">No connections yet.</td></tr><?php endif ?>
        </table>
    </div>
<?php endif ?>
</body>
</html>
