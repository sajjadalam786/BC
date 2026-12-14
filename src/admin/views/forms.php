<?php
const PER_PAGE = 25;
$q = trim($_GET['q'] ?? '');
$p = max(1, (int)($_GET['p'] ?? 1));
$where = "? = '' OR applicant_name LIKE ? OR child_name_en LIKE ? OR child_name_mr LIKE ? OR id = ?";
$args = [$q, "%$q%", "%$q%", "%$q%", ctype_digit($q) ? (int)$q : 0];

$st = db()->prepare("SELECT COUNT(*) FROM declarations WHERE $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE));
$p = min($p, $pages);

$st = db()->prepare("SELECT id, applicant_name, child_name_mr, child_name_en, birth_date, created_at FROM declarations
    WHERE $where ORDER BY id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($p - 1) * PER_PAGE));
$st->execute($args);
$rows = $st->fetchAll();
$link = fn(int $n) => './?' . http_build_query(['page' => 'forms', 'q' => $q, 'p' => $n]);
?>
<div class="toolbar">
    <form method="get" class="search">
        <input type="hidden" name="page" value="forms">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name or #id">
        <button class="btn">Search</button>
    </form>
    <div class="actions">
        <a class="btn" href="./?export=forms">Export CSV</a>
        <a class="btn primary" href="../">+ New form</a>
    </div>
</div>

<div class="card flush">
    <table class="table">
        <thead><tr><th>#</th><th>Applicant</th><th>Child (Marathi)</th><th>Child (English)</th><th>Birth date</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= $r['id'] ?></td>
                <td><?= e($r['applicant_name']) ?></td>
                <td><?= e($r['child_name_mr']) ?></td>
                <td><?= e($r['child_name_en']) ?></td>
                <td><?= date('d/m/Y', strtotime($r['birth_date'])) ?></td>
                <td class="muted"><?= date('d M Y, H:i', strtotime($r['created_at'])) ?></td>
                <td class="row-actions">
                    <a class="btn sm" href="../index.php?id=<?= $r['id'] ?>">Open</a>
                    <form method="post" onsubmit="return confirm('Delete form #<?= $r['id'] ?>? This cannot be undone.')"><?= $csrf ?>
                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                        <button name="action" value="delete_form" class="btn sm danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty"><?= $q !== '' ? 'No forms match your search.' : 'No forms yet.' ?></td></tr><?php endif ?>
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
