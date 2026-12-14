<?php
declare(strict_types=1);

// Creates a staff account. Usage: php bin/create-admin.php <username> <operator|admin|super_admin>
// Prompts for the password, then prints the authenticator (TOTP) setup key once.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

use App\{AdminAuth, Config, Totp};

[, $username, $role] = $argv + [null, null, null];
if (!$username || !$role) {
    fwrite(STDERR, "Usage: php bin/create-admin.php <username> <operator|admin|super_admin>\n");
    exit(1);
}
echo 'Password (min 12 chars): ';
system('stty -echo');
$password = trim((string) fgets(STDIN));
system('stty echo');
echo "\n";

$secret = AdminAuth::create($username, $password, $role);
echo "Created $role '$username'.\n";
echo "Add this key to an authenticator app (Google Authenticator, Authy, 1Password):\n  $secret\n";
echo 'Or open this URI: ' . Totp::uri($secret, $username, Config::get('BUSINESS_NAME', 'Birth Declaration Admin')) . "\n";
