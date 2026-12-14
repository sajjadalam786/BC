<?php
// Run: php -d zend.assertions=1 -d assert.exception=1 tests/mcp_test.php
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/mcp.php';

$ro = ['scope' => 'read'];
$rw = ['scope' => 'write'];
$names = fn($t) => array_column(mcp_handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $t, '')['result']['tools'], 'name');

assert(!in_array('create_declaration', $names($ro), true), 'read scope hides write tools');
assert(in_array('create_declaration', $names($rw), true), 'write scope has write tools');
$r = mcp_handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'update_declaration', 'arguments' => ['id' => 1]]], $ro, '');
assert($r['result']['isError'] === true, 'read scope cannot call write tool');
assert(mcp_handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $rw, '') === null, 'notifications get no reply');
assert(mcp_handle(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'nope'], $rw, '')['error']['code'] === -32601, 'unknown method');
$init = mcp_handle(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'initialize', 'params' => ['protocolVersion' => '1999-01-01']], $rw, '');
assert($init['result']['protocolVersion'] === MCP_VERSIONS[0], 'falls back to latest protocol');
assert(in_array('delete_declaration', $names($rw), true) && !in_array('delete_declaration', $names($ro), true), 'delete only on write');
$r = mcp_handle(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'delete_declaration', 'arguments' => ['id' => 1]]], $rw, '');
assert($r['result']['isError'] === true, 'delete needs confirm=true');
echo "OK\n";
