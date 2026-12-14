<?php $custom = setting_get('site_url'); ?>
<div class="card">
    <h2>Site URL</h2>
    <p class="muted">Used for the MCP server URL and the form links MCP returns. Leave blank to auto-detect from the current request.</p>
    <form method="post" class="inline"><?= $csrf ?>
        <input type="hidden" name="page" value="settings">
        <input type="url" name="site_url" value="<?= e($custom ?? '') ?>" placeholder="<?= e(site_url_detected()) ?>">
        <button name="action" value="site_url" class="btn primary">Save</button>
    </form>
    <p class="small">Now using: <code><?= e(site_url()) ?></code> <span class="badge <?= $custom ? 'write' : 'read' ?>"><?= $custom ? 'Custom' : 'Auto' ?></span></p>
</div>

<div class="card">
    <h2>Change password</h2>
    <form method="post" class="stack narrow"><?= $csrf ?>
        <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
        <label>New password <input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
        <label>Confirm new password <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
        <button name="action" value="change_password" class="btn primary">Update password</button>
    </form>
</div>
