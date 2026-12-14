<?php
declare(strict_types=1);

// Retention and temp cleanup. Run every 15 minutes: php cron/cleanup.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

use App\Db;

$removed = 0;
foreach (glob(ROOT . '/storage/tmp/*') ?: [] as $file) {
    // Uploads and PDFs are never written here by the app; this is a backstop for anything left behind.
    if (is_file($file) && basename($file) !== '.gitkeep' && filemtime($file) < time() - 3600 && unlink($file)) {
        $removed++;
    }
}

$purged = Db::run('UPDATE birth_form_records SET data_enc = NULL, status = IF(status IN ("draft","confirmed"), "cancelled", status) WHERE purge_after < NOW() AND data_enc IS NOT NULL')->rowCount();
Db::run('DELETE v FROM birth_form_record_versions v JOIN birth_form_records r ON r.id = v.record_id WHERE r.data_enc IS NULL');
$customers = Db::run(
    'UPDATE customers c SET mobile_enc = NULL, mobile_hmac = NULL, email_enc = NULL, email_hmac = NULL
     WHERE c.purge_after < NOW() AND c.email_enc IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM birth_form_records r WHERE r.customer_id = c.id AND r.data_enc IS NOT NULL)'
)->rowCount();
Db::run('DELETE FROM otp_codes WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
Db::run('DELETE FROM mcp_tokens WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY) OR revoked_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
Db::run('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);

echo date('c') . " cleanup: temp files $removed, records purged $purged, customers purged $customers\n";
