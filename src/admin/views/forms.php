<?php
const PER_PAGE = 25;
$key = isset(FORM_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : array_key_first(FORM_TYPES);
$type = FORM_TYPES[$key];
$q = trim($_GET['q'] ?? '');
$p = max(1, (int)($_GET['p'] ?? 1));

$where = "? = '' OR id = ?" . implode('', array_map(fn($c) => " OR $c LIKE ?", $type['search']));
$args = array_merge([$q, ctype_digit($q) ? (int)$q : 0], array_fill(0, count($type['search']), "%$q%"));

$st = db()->prepare("SELECT COUNT(*) FROM {$type['table']} WHERE $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE));
$p = min($p, $pages);

$st = db()->prepare('SELECT id, ' . implode(', ', array_keys($type['cols'])) . ", created_at FROM {$type['table']}
    WHERE $where ORDER BY id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($p - 1) * PER_PAGE));
$st->execute($args);
$rows = $st->fetchAll();
$link = fn(int $n) => './?' . http_build_query(['page' => 'forms', 'type' => $key, 'q' => $q, 'p' => $n]);
$categories = [];
foreach (FORM_TYPES as $k => $t) $categories[$t['category']][$k] = $t;
?>
<div class="tabs">
    <?php foreach ($categories as $cat => $types): ?>
        <div class="tab-group">
            <span class="muted small"><?= e($cat) ?></span>
            <?php foreach ($types as $k => $t): ?>
                <a href="./?page=forms&type=<?= $k ?>" class="tab <?= $k === $key ? 'active' : '' ?>"><?= e($t['title']) ?></a>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</div>

<div class="toolbar">
    <form method="get" class="search">
        <input type="hidden" name="page" value="forms">
        <input type="hidden" name="type" value="<?= e($key) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name or #id">
        <button class="btn">Search</button>
    </form>
    <div class="actions">
        <a class="btn" href="./?export=forms&type=<?= $key ?>">Export CSV</a>
        <a class="btn primary" href="../<?= $type['page'] ?>">+ New form</a>
    </div>
</div>

<div class="card flush">
    <table class="table">
        <thead><tr><th>#</th><?php foreach ($type['cols'] as $label): ?><th><?= e($label) ?></th><?php endforeach ?><th>Submitted</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= $r['id'] ?></td>
                <?php foreach (array_keys($type['cols']) as $c): ?>
                    <td><?= str_ends_with($c, '_date') && $r[$c] ? date('d/m/Y', strtotime($r[$c])) : e($r[$c] ?? '—') ?></td>
                <?php endforeach ?>
                <td class="muted"><?= date('d M Y, H:i', strtotime($r['created_at'])) ?></td>
                <td class="row-actions">
                    <a class="btn sm" href="../<?= $type['page'] ?>?id=<?= $r['id'] ?>">Open</a>
                    <form method="post" onsubmit="return confirm('Delete form #<?= $r['id'] ?>? This cannot be undone.')"><?= $csrf ?>
                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                        <input type="hidden" name="type" value="<?= e($key) ?>">
                        <button name="action" value="delete_form" class="btn sm danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?><tr><td colspan="<?= count($type['cols']) + 3 ?>" class="empty"><?= $q !== '' ? 'No forms match your search.' : 'No forms yet.' ?></td></tr><?php endif ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span class="muted"><?= number_format($total) ?> form(s)</span>
    <?php if ($pages > 1): ?>
        <span>
            <?php if ($p > 1): ?><a class="btn sm" href="<?= e($link($p - 1)) ?>">← Prev</a><?php endif ?>
            Page <?= $p ?> of <?= $pages ?>
            <?php if ($p < $pages): ?><a class="btn sm" href="<?= e($link($p + 1)) ?>">Next →</a><?php endif ?>
        </span>
    <?php endif ?>
</div>
