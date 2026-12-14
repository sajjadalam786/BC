<?php
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/mcp.php';

header('Content-Type: application/json');

function reply(int $code, $body = null): never
{
    http_response_code($code);
    if ($body !== null) echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    reply(405, ['error' => 'Use POST (MCP Streamable HTTP)']);
}

// Bearer header, or ?key= for clients that can only take a URL (key then sits in logs/history).
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? (getallheaders()['Authorization'] ?? '');
$key = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string)($_GET['key'] ?? '');
$token = mcp_auth($key);
if (!$token) {
    header('WWW-Authenticate: Bearer');
    reply(401, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Invalid or revoked token']]);
}

$msg = json_decode(file_get_contents('php://input'), true);
if (!is_array($msg) || array_is_list($msg)) {
    reply(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Expected one JSON-RPC object']]);
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$baseUrl = preg_replace('#/public$#', '', $baseUrl); // root .htaccess hides /public

try {
    $res = mcp_handle($msg, $token, $baseUrl);
} catch (Throwable $e) {
    error_log('MCP: ' . $e);
    reply(500, ['jsonrpc' => '2.0', 'id' => $msg['id'] ?? null, 'error' => ['code' => -32603, 'message' => 'Internal error']]);
}
$res === null ? reply(202) : reply(200, $res);
