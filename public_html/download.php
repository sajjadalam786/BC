<?php
declare(strict_types=1);

// Streams the PDF for a signed, 10-minute link. Generated in memory each time; never written to disk.
require dirname(__DIR__) . '/src/bootstrap.php';

use App\{Audit, Forms, Fulfilment, UserError};

$ref = (string) ($_GET['ref'] ?? '');
$record = Fulfilment::linkValid($ref, (int) ($_GET['exp'] ?? 0), (string) ($_GET['sig'] ?? '')) ? Forms::byRef($ref) : null;
if ($record === null) {
    http_response_code(403);
    exit('This download link has expired. Please go back and open the form again.');
}
try {
    $pdf = Fulfilment::generate($record, 'customer');
} catch (UserError $e) {
    http_response_code($e->getCode() ?: 400);
    exit(htmlspecialchars($e->getMessage()));
}
Audit::log('customer', (int) $record['customer_id'], 'pdf.download', 'record', $record['public_ref']);
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . Fulfilment::filename($record) . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
echo $pdf;
