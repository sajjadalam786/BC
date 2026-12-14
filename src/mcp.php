<?php
// Minimal MCP server (Streamable HTTP, stateless, JSON responses).
require_once __DIR__ . '/declaration.php';
require_once __DIR__ . '/forms.php';

const MCP_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

function mcp_new_token(string $name, string $scope): string
{
    $token = 'bc_' . bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO mcp_connections (name, token_hash, token_prefix, scope) VALUES (?, ?, ?, ?)')
        ->execute([$name, hash('sha256', $token), substr($token, 0, 10), $scope]);
    return $token;
}

/** Returns the token row, or null if missing/revoked. */
function mcp_auth(string $token): ?array
{
    if ($token === '') return null;
    $st = db()->prepare('SELECT * FROM mcp_connections WHERE token_hash = ? AND revoked_at IS NULL');
    $st->execute([hash('sha256', $token)]);
    $t = $st->fetch();
    if ($t) db()->prepare('UPDATE mcp_connections SET last_used_at = NOW() WHERE id = ?')->execute([$t['id']]);
    return $t ?: null;
}

function mcp_field_schema(): array
{
    $desc = [
        'applicant_name' => "Applicant's full name (अर्जदाराचे पुर्ण नांव)",
        'applicant_address' => "Applicant's address (पत्ता)",
        'application_date' => 'Application date, YYYY-MM-DD (दिनांक)',
        'title' => 'Applicant title: one of श्री, श्रीमती, कु',
        'relation' => 'Relation to the child, e.g. आई / वडील (बाळाशी नाते)',
        'birth_place' => 'Hospital name or "घरी" (रुग्णालयाचे नांव/घरी)',
        'child_name_mr' => 'Child name in Marathi',
        'child_name_en' => 'Child name in English (stored uppercase)',
        'birth_date' => 'Birth date, YYYY-MM-DD',
        'birth_date_words' => 'Birth date in Marathi words (अक्षरी)',
        'mother_name_mr' => "Mother's full name in Marathi",
        'mother_name_en' => "Mother's full name in English",
        'mother_aadhaar' => "Mother's 12-digit Aadhaar (optional)",
        'father_name_mr' => "Father's full name in Marathi",
        'father_name_en' => "Father's full name in English",
        'father_aadhaar' => "Father's 12-digit Aadhaar (optional)",
        'address_at_birth' => "Parents' address at time of birth",
        'permanent_address' => "Parents' permanent address",
    ];
    $props = [];
    foreach (FIELDS as $f) $props[$f] = ['type' => 'string', 'description' => $desc[$f]] + (isset(LIMITS[$f]) ? ['maxLength' => LIMITS[$f]] : []);
    $props['title']['enum'] = ['श्री', 'श्रीमती', 'कु'];
    return $props;
}

function mcp_tools(string $scope): array
{
    $fields = mcp_field_schema();
    $tools = [
        ['name' => 'list_declarations', 'description' => 'List saved birth-name declaration forms, newest first. Optional search by applicant or child name.',
            'inputSchema' => ['type' => 'object', 'properties' => [
                'search' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]]]],
        ['name' => 'get_declaration', 'description' => 'Get one declaration form by id, with all fields and its print URL.',
            'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
    ];
    if ($scope === 'write') {
        $tools[] = ['name' => 'create_declaration', 'description' => 'Fill and save a new जन्म नोंदणी (birth registration) child-name declaration form. Returns the new id and print URL.',
            'inputSchema' => ['type' => 'object', 'properties' => $fields, 'required' => array_values(array_diff(FIELDS, OPTIONAL))]];
        $tools[] = ['name' => 'update_declaration', 'description' => 'Update an existing declaration. Send id plus only the fields to change.',
            'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']] + $fields, 'required' => ['id']]];
        $tools[] = ['name' => 'delete_declaration', 'description' => 'Permanently delete a declaration. Ask the user first; pass confirm=true.',
            'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'confirm' => ['type' => 'boolean']], 'required' => ['id', 'confirm']],
            'annotations' => ['destructiveHint' => true]];
    }
    return array_merge($tools, array_values(array_map(fn($t) => $t['def'], array_filter(mcp_form_tools(), fn($t) => $scope === 'write' || !$t['write']))));
}

/** Tools generated from FORM_TYPES entries that carry an 'mcp' block: name => [def, write, action, type]. */
function mcp_form_tools(): array
{
    $out = [];
    foreach (FORM_TYPES as $key => $t) {
        if (!isset($t['mcp'])) continue;
        $m = $t['mcp'];
        $n = $m['tool'];
        $props = [];
        foreach ($m['fields'] as $f) {
            $props[$f] = ['type' => 'string', 'description' => $m['desc'][$f] ?? $f]
                + (isset($m['limits'][$f]) ? ['maxLength' => $m['limits'][$f]] : [])
                + (isset($m['enums'][$f]) ? ['enum' => $m['enums'][$f]] : []);
        }
        $id = ['id' => ['type' => 'integer']];
        $add = function (string $name, bool $write, string $action, string $desc, array $schema, array $extra = []) use (&$out, $key) {
            $out[$name] = ['def' => ['name' => $name, 'description' => $desc, 'inputSchema' => ['type' => 'object'] + $schema] + $extra, 'write' => $write, 'action' => $action, 'type' => $key];
        };
        $add("list_{$n}s", false, 'list', "List saved forms: {$m['label']} Newest first, optional search by name.",
            ['properties' => ['search' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]]]);
        $add("get_{$n}", false, 'get', "Get one form by id with all fields and its print URL: {$m['label']}", ['properties' => $id, 'required' => ['id']]);
        $add("create_{$n}", true, 'create', "Fill and save a new form: {$m['label']} Returns the new id and print URL.", ['properties' => $props, 'required' => $m['required']]);
        $add("update_{$n}", true, 'update', "Update a saved form ({$t['title']}). Send id plus only the fields to change.", ['properties' => $id + $props, 'required' => ['id']]);
        $add("delete_{$n}", true, 'delete', "Permanently delete a form ({$t['title']}). Ask the user first; pass confirm=true.",
            ['properties' => $id + ['confirm' => ['type' => 'boolean']], 'required' => ['id', 'confirm']], ['annotations' => ['destructiveHint' => true]]);
    }
    return $out;
}

function mcp_call_form(array $tool, array $args, string $baseUrl): array
{
    $t = FORM_TYPES[$tool['type']];
    $m = $t['mcp'];
    $json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $url = fn($id) => "$baseUrl/{$t['page']}?id=$id";
    $id = (int)($args['id'] ?? 0);

    switch ($tool['action']) {
        case 'list':
            $q = trim((string)($args['search'] ?? ''));
            $limit = max(1, min(100, (int)($args['limit'] ?? 20)));
            $where = "? = ''" . implode('', array_map(fn($c) => " OR $c LIKE ?", $t['search']));
            $st = db()->prepare('SELECT id, ' . implode(', ', array_keys($t['cols'])) . ", created_at FROM {$t['table']} WHERE $where ORDER BY id DESC LIMIT $limit");
            $st->execute(array_merge([$q], array_fill(0, count($t['search']), "%$q%")));
            return mcp_text($json($st->fetchAll()));
        case 'get':
            $row = $m['find']($id);
            return $row ? mcp_text($json($row + ['url' => $url($id)])) : mcp_text('Not found', true);
        case 'delete':
            if (($args['confirm'] ?? false) !== true) return mcp_text('Not deleted: pass confirm=true after the user agrees.', true);
            $st = db()->prepare("DELETE FROM {$t['table']} WHERE id = ?");
            $st->execute([$id]);
            return $st->rowCount() ? mcp_text("Deleted #$id") : mcp_text('Not found', true);
        case 'create':
        case 'update':
            $in = $args;
            if ($tool['action'] === 'update') {
                $existing = $m['find']($id);
                if (!$existing) return mcp_text('Not found', true);
                $in = array_intersect_key($args, array_flip($m['fields'])) + $existing;
            } else {
                $id = 0;
            }
            [$d, $err] = $m['validate']($in);
            if ($err) return mcp_text("Validation failed:\n" . $json($err), true);
            $id = $m['save']($d, $id);
            return mcp_text($json(['id' => $id, 'url' => $url($id)]));
    }
    return mcp_text('Unknown tool', true);
}

function mcp_text(string $text, bool $isError = false): array
{
    return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
}

function mcp_call(string $name, array $args, string $scope, string $baseUrl): array
{
    $allowed = array_column(mcp_tools($scope), 'name');
    if (!in_array($name, $allowed, true)) return mcp_text("Tool '$name' not available for this connection.", true);
    $json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $generated = mcp_form_tools();
    if (isset($generated[$name])) return mcp_call_form($generated[$name], $args, $baseUrl);

    switch ($name) {
        case 'list_declarations':
            $q = trim((string)($args['search'] ?? ''));
            $limit = max(1, min(100, (int)($args['limit'] ?? 20)));
            $like = "%$q%";
            $st = db()->prepare("SELECT id, applicant_name, child_name_mr, child_name_en, birth_date, created_at FROM declarations
                WHERE ? = '' OR applicant_name LIKE ? OR child_name_en LIKE ? OR child_name_mr LIKE ? ORDER BY id DESC LIMIT $limit");
            $st->execute([$q, $like, $like, $like]);
            return mcp_text($json($st->fetchAll()));

        case 'get_declaration':
            $row = find_declaration((int)($args['id'] ?? 0));
            return $row ? mcp_text($json($row + ['url' => "$baseUrl/index.php?id={$row['id']}"])) : mcp_text('Not found', true);

        case 'delete_declaration':
            if (($args['confirm'] ?? false) !== true) return mcp_text('Not deleted: pass confirm=true after the user agrees.', true);
            $st = db()->prepare('DELETE FROM declarations WHERE id = ?');
            $st->execute([(int)($args['id'] ?? 0)]);
            return $st->rowCount() ? mcp_text('Deleted #' . (int)$args['id']) : mcp_text('Not found', true);

        case 'create_declaration':
        case 'update_declaration':
            $id = 0;
            $in = $args;
            if ($name === 'update_declaration') {
                $id = (int)($args['id'] ?? 0);
                $existing = find_declaration($id);
                if (!$existing) return mcp_text('Not found', true);
                $in = array_intersect_key($args, array_flip(FIELDS)) + $existing;
            }
            [$d, $err] = validate($in);
            if ($err) return mcp_text("Validation failed:\n" . $json($err), true);
            $id = save_declaration($d, $id);
            return mcp_text($json(['id' => $id, 'url' => "$baseUrl/index.php?id=$id"]));
    }
    return mcp_text('Unknown tool', true);
}

/** Handles one JSON-RPC message. Returns the response array, or null for notifications. */
function mcp_handle(array $msg, array $token, string $baseUrl): ?array
{
    $id = $msg['id'] ?? null;
    $method = $msg['method'] ?? '';
    if (!array_key_exists('id', $msg)) return null; // notification
    $ok = fn($result) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    $fail = fn($code, $m) => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $m]];

    switch ($method) {
        case 'initialize':
            $v = $msg['params']['protocolVersion'] ?? '';
            return $ok([
                'protocolVersion' => in_array($v, MCP_VERSIONS, true) ? $v : MCP_VERSIONS[0],
                'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'birth-declaration', 'version' => '1.0.0'],
                'instructions' => 'Fills the Marathi birth registration child-name declaration form (जन्म नोंदणी घोषणापत्र). Dates are YYYY-MM-DD.',
            ]);
        case 'ping':
            return $ok(new stdClass());
        case 'tools/list':
            return $ok(['tools' => mcp_tools($token['scope'])]);
        case 'tools/call':
            $p = $msg['params'] ?? [];
            return $ok(mcp_call((string)($p['name'] ?? ''), (array)($p['arguments'] ?? []), $token['scope'], $baseUrl));
    }
    return $fail(-32601, "Method not found: $method");
}
