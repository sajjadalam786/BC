<?php
declare(strict_types=1);

// MCP endpoint (Streamable HTTP, stateless). See docs/MCP-SETUP.md.
require dirname(__DIR__) . '/src/bootstrap.php';

use App\{Config, Mcp, UserError};

header('Cache-Control: no-store');
$reply = function (int $status, ?array $body = null): never {
    http_response_code($status);
    if ($body !== null) {
        header('Content-Type: application/json');
        echo json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $reply(405);
}
// Block browser pages on other sites from calling this endpoint (DNS-rebinding protection required by the MCP spec).
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
if ($origin !== null && !in_array($origin, array_filter(explode(',', Config::get('MCP_ALLOWED_ORIGINS', ''))), true)) {
    $reply(403, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Origin not allowed']]);
}
try {
    $token = Mcp::authenticate($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
} catch (UserError) {
    header('WWW-Authenticate: Bearer realm="birth-declaration-form"');
    $reply(401, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Unauthorized: create an access token on the website.']]);
}
$request = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($request) || array_is_list($request)) {
    $reply(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid request (batches are not supported)']]);
}
$response = Mcp::handle($request, $token);
$response === null ? $reply(202) : $reply(200, $response);
