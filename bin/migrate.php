<?php
declare(strict_types=1);

// Applies migrations/*.sql in order, once each. Usage: php bin/migrate.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Db;

Db::pdo()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$done = array_column(Db::all('SELECT name FROM schema_migrations'), 'name');

foreach (glob(ROOT . '/migrations/*.sql') as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) {
        continue;
    }
    $sql = preg_replace('/^--.*$/m', '', file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        Db::pdo()->exec($statement);
    }
    Db::run('INSERT INTO schema_migrations (name) VALUES (?)', [$name]);
    echo "Applied $name\n";
}
echo "Migrations up to date.\n";
