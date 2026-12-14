<?php
$pending = migrations_pending();
$applied = db()->query('SELECT name, applied_at FROM app_migrations ORDER BY name DESC')->fetchAll();
$env = [
    'PHP' => PHP_VERSION,
    'Database' => db()->query('SELECT VERSION()')->fetchColumn(),
    'Site URL' => site_url(),
    'Server time' => date('Y-m-d H:i:s T'),
    'OPcache' => function_exists('opcache_get_status') && @opcache_get_status(false) ? 'On (cleared on every sync)' : 'Off',
];
?>
<div class="card">
    <div class="card-head">
        <h2>Database sync</h2>
        <form method="post"><?= $csrf ?><button name="action" value="sync" class="btn primary" <?= $pending ? '' : 'disabled' ?>>Sync database</button></form>
    </div>
    <?php if ($pending): ?>
        <p><span class="badge warn"><?= count($pending) ?> pending</span> <code><?= e(implode(', ', $pending)) ?></code></p>
    <?php else: ?>
        <p><span class="badge on">Up to date</span></p>
    <?php endif ?>
    <p class="muted small">After uploading new code, add any DB change as a new <code>migrations/NNN_name.sql</code> file, then click Sync. Never edit a file that is already applied.</p>
    <table class="table">
        <thead><tr><th>Applied migration</th><th>When</th></tr></thead>
        <tbody>
        <?php foreach ($applied as $m): ?><tr><td><code><?= e($m['name']) ?></code></td><td class="muted"><?= e($m['applied_at']) ?></td></tr><?php endforeach ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Environment</h2>
    <dl class="kv">
        <?php foreach ($env as $k => $v): ?><dt><?= e($k) ?></dt><dd><code><?= e((string)$v) ?></code></dd><?php endforeach ?>
    </dl>
</div>
