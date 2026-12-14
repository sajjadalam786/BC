<?php
// Local XAMPP (localhost or CLI) uses these; any other host loads config.production.php.
$local = in_array(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0], ['localhost', '127.0.0.1'], true);
if (!$local) return require __DIR__ . '/config.production.php';

return [
    'db_host' => '127.0.0.1',
    'db_name' => 'birth_declaration',
    'db_user' => 'root',
    'db_pass' => '',
];
