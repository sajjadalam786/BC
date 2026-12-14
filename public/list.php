<?php
require __DIR__ . '/../src/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    db()->prepare('DELETE FROM declarations WHERE id = ?')->execute([(int)$_POST['delete']]);
    header('Location: list.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$st = db()->prepare('SELECT id, applicant_name, child_name_en, child_name_mr, birth_date, created_at FROM declarations
    WHERE ? = "" OR applicant_name LIKE ? OR child_name_en LIKE ? OR child_name_mr LIKE ? ORDER BY id DESC LIMIT 200');
$like = "%$q%";
$st->execute([$q, $like, $like, $like]);
$rows = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="mr">
<head>
<meta charset="utf-8">
<title>सर्व अर्ज</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="toolbar">
    <a href="index.php">+ New Form</a>
    <form method="get"><input name="q" value="<?= e($q) ?>" placeholder="नाव शोधा / Search"> <button>Search</button></form>
</nav>
<div class="paper">
    <table class="list">
        <tr><th>#</th><th>अर्जदार</th><th>बालकाचे नाव</th><th>जन्म दिनांक</th><th>अर्ज दिनांक</th><th></th></tr>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= $r['id'] ?></td>
                <td><?= e($r['applicant_name']) ?></td>
                <td><?= e($r['child_name_mr']) ?> / <?= e($r['child_name_en']) ?></td>
                <td><?= date('d/m/Y', strtotime($r['birth_date'])) ?></td>
                <td><?= date('d/m/Y', strtotime($r['created_at'])) ?></td>
                <td>
                    <a href="index.php?id=<?= $r['id'] ?>">View / Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete #<?= $r['id'] ?>?')">
                        <button name="delete" value="<?= $r['id'] ?>">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?><tr><td colspan="6">कोणतेही अर्ज नाहीत (No records)</td></tr><?php endif ?>
    </table>
</div>
</body>
</html>
