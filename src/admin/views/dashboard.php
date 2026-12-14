<?php
$count = fn(string $where = '1') => (int)db()->query("SELECT COUNT(*) FROM declarations WHERE $where")->fetchColumn();
$stats = [
    'Total forms' => $count(),
    'This month' => $count("created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    'Today' => $count('created_at >= CURDATE()'),
    'Active MCP connections' => (int)db()->query('SELECT COUNT(*) FROM mcp_connections WHERE revoked_at IS NULL')->fetchColumn(),
];
$recent = db()->query('SELECT id, applicant_name, child_name_mr, child_name_en, birth_date, created_at FROM declarations ORDER BY id DESC LIMIT 8')->fetchAll();
$activity = db()->query('SELECT name, scope, last_used_at FROM mcp_connections WHERE revoked_at IS NULL AND last_used_at IS NOT NULL ORDER BY last_used_at DESC LIMIT 5')->fetchAll();
$pending = migrations_pending();
$siteUrl = site_url();
?>
<?php if ($pending): ?>
    <div class="alert warn"><?= count($pending) ?> database update(s) pending. <a href="./?page=system">Sync now</a></div>
<?php endif ?>
<?php if (str_starts_with($siteUrl, 'http://') && !preg_match('#^http://(localhost|127\.0\.0\.1)#', $siteUrl)): ?>
    <div class="alert warn">Site URL uses http://, so MCP tokens travel unencrypted. <a href="./?page=settings">Set an https Site URL</a></div>
<?php endif ?>

<section class="stats">
    <?php foreach ($stats as $label => $n): ?>
        <div class="card stat"><span class="muted"><?= e($label) ?></span><strong><?= number_format($n) ?></strong></div>
    <?php endforeach ?>
</section>

<section class="grid-2">
    <div class="card">
        <div class="card-head"><h2>Recent forms</h2><a href="./?page=forms">View all</a></div>
        <table class="table">
            <thead><tr><th>#</th><th>Applicant</th><th>Child</th><th>Submitted</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
                <tr>
                    <td><a href="../index.php?id=<?= $r['id'] ?>"><?= $r['id'] ?></a></td>
                    <td><?= e($r['applicant_name']) ?></td>
                    <td><?= e($r['child_name_en']) ?></td>
                    <td class="muted"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                </tr>
            <?php endforeach ?>
            <?php if (!$recent): ?><tr><td colspan="4" class="empty">No forms yet. <a href="../">Fill the first one</a></td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
    <div class="card">
        <div class="card-head"><h2>MCP activity</h2><a href="./?page=connections">Manage</a></div>
        <table class="table">
            <thead><tr><th>Connection</th><th>Access</th><th>Last used</th></tr></thead>
            <tbody>
            <?php foreach ($activity as $a): ?>
                <tr><td><?= e($a['name']) ?></td><td><span class="badge <?= $a['scope'] ?>"><?= $a['scope'] === 'write' ? 'Full' : 'Read' ?></span></td><td class="muted"><?= e($a['last_used_at']) ?></td></tr>
            <?php endforeach ?>
            <?php if (!$activity): ?><tr><td colspan="3" class="empty">No MCP calls yet.</td></tr><?php endif ?>
            </tbody>
        </table>
        <p class="muted small">MCP URL: <code><?= e($siteUrl) ?>/mcp.php</code></p>
    </div>
</section>
