<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\{CustomerApi, Http, RateLimit, UserError};

Http::startSession('bc_s');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new UserError('Method not allowed.', 405);
    }
    Http::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    $multipart = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
    $input = $multipart ? $_POST : json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        throw new UserError('Invalid request.');
    }
    RateLimit::enforce('api', Http::ip(), 120, 60);
    Http::json(['ok' => true] + CustomerApi::handle((string) ($input['action'] ?? ''), $input));
} catch (UserError $e) {
    Http::json(['ok' => false, 'error' => $e->getMessage(), 'fields' => (object) $e->fields], $e->getCode() ?: 400);
}
