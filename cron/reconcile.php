<?php
declare(strict_types=1);

// Payment reconciliation with Razorpay and email retries. Run every 10 minutes: php cron/reconcile.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

use App\{Fulfilment, Payments};

$payments = Payments::reconcile();
$emails = Fulfilment::retryEmails();
echo date('c') . " reconcile: payments checked $payments, email retries $emails\n";
