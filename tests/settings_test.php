<?php
// Run: php -d zend.assertions=1 -d assert.exception=1 tests/settings_test.php
require __DIR__ . '/../src/settings.php';

assert(normalise_site_url(' https://x.com/forms/ ') === 'https://x.com/forms');
assert(normalise_site_url('') === '', 'blank = auto');
assert(normalise_site_url('ftp://x.com') === null);
assert(normalise_site_url('x.com') === null);
assert(normalise_site_url('https://x.com/?a=1') === null);

$_SERVER = ['HTTP_HOST' => 'site.test', 'SCRIPT_NAME' => '/BC/public/admin/index.php', 'HTTP_X_FORWARDED_PROTO' => 'https'];
assert(site_url_detected() === 'https://site.test/BC', 'admin page, subfolder, behind proxy');
$_SERVER = ['HTTP_HOST' => 'site.test', 'SCRIPT_NAME' => '/public/mcp.php'];
assert(site_url_detected() === 'http://site.test', 'domain root');
echo "OK\n";
