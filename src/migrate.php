<?php
// One-click DB sync: runs migrations/NNN_*.sql files not yet in app_migrations, in name order.

const MIGRATIONS_DIR = __DIR__ . '/../migrations';

function db_installed(): bool
{
    return (bool)db()->query("SHOW TABLES LIKE 'app_migrations'")->fetch();
}

/** @return string[] file names not applied yet */
function migrations_pending(): array
{
    $files = array_map('basename', glob(MIGRATIONS_DIR . '/*.sql'));
    sort($files);
    $done = db_installed() ? db()->query('SELECT name FROM app_migrations')->fetchAll(PDO::FETCH_COLUMN) : [];
    return array_values(array_diff($files, $done));
}

/** Applies pending files; stops at the first failure. Returns [applied[], error|null]. */
function migrations_run(): array
{
    $pdo = db();
    if (!$pdo->query("SELECT GET_LOCK('bc_migrate', 10)")->fetchColumn()) return [[], 'Another sync is running.'];
    $applied = [];
    try {
        foreach (migrations_pending() as $file) {
            $sql = file_get_contents(MIGRATIONS_DIR . "/$file");
            // shortcut: splits on ";" at line end, so no such sequence inside string literals; use a real parser if needed.
            foreach (preg_split('/;\s*$/m', $sql) as $stmt) {
                if (trim(preg_replace('/^\s*--.*$/m', '', $stmt)) !== '') $pdo->exec($stmt);
            }
            $pdo->prepare('INSERT IGNORE INTO app_migrations (name) VALUES (?)')->execute([$file]);
            $applied[] = $file;
        }
    } catch (Throwable $e) {
        return [$applied, ($file ?? '?') . ': ' . $e->getMessage()];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('bc_migrate')");
    }
    if (function_exists('opcache_reset')) opcache_reset(); // pick up freshly uploaded PHP files
    return [$applied, null];
}
