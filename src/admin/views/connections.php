<?php
$mcpUrl = site_url() . '/mcp.php';
$tokens = db()->query('SELECT * FROM mcp_connections ORDER BY revoked_at IS NOT NULL, id DESC')->fetchAll();
$new = $flash['token'] ?? null;
$slug = 'birth-form';
?>
<?php if ($new): ?>
    <div class="card highlight">
        <h2>Your new token</h2>
        <p class="muted">Copy it now. It is stored hashed and will not be shown again.</p>
        <div class="copy"><code id="tok"><?= e($new) ?></code><button class="btn sm" onclick="navigator.clipboard.writeText(document.getElementById('tok').textContent);this.textContent='Copied'">Copy</button></div>

        <h3>Claude Code</h3>
        <pre>claude mcp add --transport http <?= $slug ?> <?= e($mcpUrl) ?> --header "Authorization: Bearer <?= e($new) ?>"</pre>
        <h3>Claude Desktop / Cursor (config JSON)</h3>
        <pre><?= e(json_encode(['mcpServers' => [$slug => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $mcpUrl, '--header', "Authorization: Bearer $new"]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
        <h3>URL-only clients</h3>
        <pre><?= e("$mcpUrl?key=$new") ?></pre>
    </div>
<?php endif ?>

<div class="card">
    <div class="card-head"><h2>New connection</h2><span class="muted small">Server: <code><?= e($mcpUrl) ?></code> · <a href="./?page=settings">change</a></span></div>
    <form method="post" class="inline"><?= $csrf ?>
        <input name="name" placeholder="Name, e.g. Sajjad's Claude" required maxlength="100">
        <select name="scope">
            <option value="write">Full: fill, read, update, delete</option>
            <option value="read">Read only</option>
        </select>
        <button name="action" value="create_connection" class="btn primary">Generate</button>
    </form>
</div>

<div class="card flush">
    <table class="table">
        <thead><tr><th>Name</th><th>Token</th><th>Access</th><th>Created</th><th>Last used</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tokens as $t): ?>
            <tr class="<?= $t['revoked_at'] ? 'dim' : '' ?>">
                <td><?= e($t['name']) ?></td>
                <td><code><?= e($t['token_prefix']) ?>…</code></td>
                <td><span class="badge <?= $t['scope'] ?>"><?= $t['scope'] === 'write' ? 'Full' : 'Read' ?></span></td>
                <td class="muted"><?= e($t['created_at']) ?></td>
                <td class="muted"><?= e($t['last_used_at'] ?? 'Never') ?></td>
                <td><span class="badge <?= $t['revoked_at'] ? 'off' : 'on' ?>"><?= $t['revoked_at'] ? 'Revoked' : 'Active' ?></span></td>
                <td class="row-actions"><?php if (!$t['revoked_at']): ?>
                    <form method="post" onsubmit="return confirm('Revoke “<?= e(addslashes($t['name'])) ?>”? Clients using it stop working immediately.')"><?= $csrf ?>
                        <input type="hidden" name="id" value="<?= $t['id'] ?>">
                        <button name="action" value="revoke_connection" class="btn sm danger">Revoke</button>
                    </form>
                <?php endif ?></td>
            </tr>
        <?php endforeach ?>
        <?php if (!$tokens): ?><tr><td colspan="7" class="empty">No connections yet.</td></tr><?php endif ?>
        </tbody>
    </table>
</div>
