<?php
declare(strict_types=1);

// Razorpay webhook endpoint. Configure in the Razorpay dashboard with events:
// payment.captured, payment.failed, refund.processed, payment.dispute.created
require dirname(__DIR__) . '/src/bootstrap.php';

use App\Payments;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$status = Payments::handleWebhook(
    (string) file_get_contents('php://input'),
    (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''),
    isset($_SERVER['HTTP_X_RAZORPAY_EVENT_ID']) ? substr((string) $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'], 0, 64) : null
);
http_response_code($status);
header('Content-Type: application/json');
echo json_encode(['ok' => $status === 200]);
