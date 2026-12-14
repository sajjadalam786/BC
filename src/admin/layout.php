<?php
/** @var string $view @var string $page @var ?array $flash @var string $csrf @var string $error */
$bare = in_array($view, ['install', 'login'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($bare ? 'Admin' : PAGES[$page]) ?> · Birth Declaration Admin</title>
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if ($bare): ?>
    <main class="auth-card">
        <div class="brand">BC Admin</div>
        <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif ?>
        <?php require __DIR__ . "/views/$view.php"; ?>
    </main>
<?php else: ?>
    <aside class="sidebar">
        <div class="brand">BC Admin</div>
        <nav>
            <?php foreach (PAGES as $key => $label): ?>
                <a href="./?page=<?= $key ?>" class="<?= $key === $page ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach ?>
            <a href="../" class="sep">+ New form</a>
        </nav>
        <form method="post" class="logout"><?= $csrf ?><button name="action" value="logout" class="btn ghost">Log out</button></form>
    </aside>
    <main class="content">
        <header class="topbar"><h1><?= e(PAGES[$page]) ?></h1></header>
        <?php if ($flash): ?><div class="alert <?= $flash['type'] === 'err' ? 'err' : 'ok' ?>"><?= e($flash['text']) ?></div><?php endif ?>
        <?php require __DIR__ . "/views/$view.php"; ?>
    </main>
<?php endif ?>
</body>
</html>
