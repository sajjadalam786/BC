<?php
declare(strict_types=1);

namespace App;

/**
 * MCP server (JSON-RPC 2.0 over the Streamable HTTP transport, stateless JSON responses: no SSE, no long-running process,
 * so it runs on ordinary PHP shared hosting).
 * Authentication: a bearer token the customer creates on the website (24 h, revocable), scoped to that customer.
 * The tools act only on that customer's drafts, through the same validator as the website. No SQL, search, delete or file access.
 * MCP can never confirm or pay: the customer reviews, confirms and pays on the website.
 */
final class Mcp
{
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-11-25', '2025-03-26'];

    public static function authenticate(?string $authorization): array
    {
        if (!$authorization || !preg_match('/^Bearer\s+([A-Za-z0-9_\-]{20,128})$/', $authorization, $m)) {
            throw new UserError('Unauthorized', 401);
        }
        $token = Db::one('SELECT * FROM mcp_tokens WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > NOW()', [hash('sha256', $m[1])]);
        if (!$token) {
            throw new UserError('Unauthorized', 401);
        }
        Db::run('UPDATE mcp_tokens SET last_used_at = NOW() WHERE id = ?', [$token['id']]);
        return $token;
    }

    /** @return array|null JSON-RPC response, or null for a notification (answered with HTTP 202). */
    public static function handle(array $request, array $token): ?array
    {
        if (!array_key_exists('id', $request)) {
            return null;
        }
        $id = $request['id'];
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];
        try {
            $result = match ($request['method'] ?? '') {
                'initialize' => [
                    'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOL_VERSIONS, true) ? $params['protocolVersion'] : self::PROTOCOL_VERSIONS[0],
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'birth-declaration-form', 'version' => '1.0.0'],
                    'instructions' => 'Prepares a Marathi birth registration declaration form. All values must be English (Latin script), copied exactly '
                        . 'as the customer or their documents give them: never translate, transliterate or correct spelling. Never send Marathi text. '
                        . 'If you only know a name in Marathi, leave it out and ask the customer for the English spelling. '
                        . 'The customer must review, confirm and pay on the website (request_checkout gives the link).',
                ],
                'ping' => new \stdClass(),
                'tools/list' => ['tools' => self::tools()],
                'tools/call' => self::call((string) ($params['name'] ?? ''), is_array($params['arguments'] ?? null) ? $params['arguments'] : [], $token),
                default => throw new \OutOfBoundsException('Method not found', -32601),
            };
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
        } catch (\OutOfBoundsException $e) {
            return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $e->getCode(), 'message' => $e->getMessage()]];
        }
    }

    private static function tools(): array
    {
        $ref = ['type' => 'object', 'properties' => ['ref' => ['type' => 'string', 'description' => 'Draft reference from create_birth_form_draft.']], 'required' => ['ref'], 'additionalProperties' => false];
        $none = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
        return [
            ['name' => 'get_birth_form_schema', 'description' => 'Field definitions and rules. Every value is English-only. Contains no customer data.', 'inputSchema' => $none, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'create_birth_form_draft', 'description' => 'Create a new empty draft for the signed-in customer. Returns its ref.', 'inputSchema' => $none],
            ['name' => 'update_birth_form_fields', 'description' => 'Set draft fields. Values must be English (Latin script) exactly as given by the customer or document: no translation, transliteration or spelling correction. null clears a field. Everything you set is flagged for the customer to check.',
                'inputSchema' => ['type' => 'object', 'properties' => ['ref' => ['type' => 'string'], 'fields' => [
                    'type' => 'object',
                    'properties' => array_map(fn ($f) => ['type' => ['string', 'null'], 'description' => $f['label'] . (isset($f['options']) ? ' (one of: ' . implode(', ', $f['options']) . ')' : '') . ($f['type'] === 'date' ? ' (DD-MM-YYYY)' : '')], FormSchema::FIELDS),
                    'additionalProperties' => false,
                ]], 'required' => ['ref', 'fields'], 'additionalProperties' => false]],
            ['name' => 'validate_birth_form', 'description' => 'List missing, flagged and conflicting fields of a draft.', 'inputSchema' => $ref, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'get_birth_form_preview', 'description' => 'Exactly what will be printed on the form, plus review flags.', 'inputSchema' => $ref, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'get_payment_status', 'description' => 'Payment status of this draft.', 'inputSchema' => $ref, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'request_checkout', 'description' => 'Get the website link where the customer reviews, confirms and pays. Payment never happens through this tool.', 'inputSchema' => $ref, 'annotations' => ['readOnlyHint' => true]],
            ['name' => 'request_pdf_generation', 'description' => 'For a paid form, get a download link for the PDF, valid for 10 minutes.', 'inputSchema' => $ref],
        ];
    }

    private static function call(string $name, array $args, array $token): array
    {
        $customerId = (int) $token['customer_id'];
        $record = function () use ($args, $customerId, $token): array {
            $r = Forms::find($customerId, (string) ($args['ref'] ?? ''));
            if ($token['record_id'] !== null && (int) $token['record_id'] !== (int) $r['id']) {
                throw new UserError('Form not found.', 404);
            }
            return $r;
        };
        try {
            RateLimit::enforce('mcp', (string) $token['id'], 60, 60);
            $data = match ($name) {
                'get_birth_form_schema' => ['english_only' => true, 'rules' => [
                    'Values are English (Latin script) only. Marathi text is rejected.',
                    'Names are stored exactly as given. Never translate, transliterate or correct spelling.',
                    'The Marathi rows of the printed form are always left blank.',
                    'Dates are DD-MM-YYYY. The date in words is generated by the server.',
                    'The customer must review, confirm and pay on the website.',
                ], 'fields' => array_map(fn ($f) => array_intersect_key($f, array_flip(['label', 'type', 'required', 'max', 'options', 'hint'])) + ['printed_in_capitals' => !empty($f['uppercase'])], FormSchema::FIELDS)],
                'create_birth_form_draft' => (function () use ($customerId) {
                    if (!Consent::has($customerId, null, 'mcp')) {
                        throw new UserError('The customer has not allowed AI assistant access.', 403);
                    }
                    return ['ref' => Forms::create($customerId, ['processing' => true], 'mcp')['public_ref']];
                })(),
                'update_birth_form_fields' => ['issues' => Forms::issues(Forms::data(Forms::save($record(), is_array($args['fields'] ?? null) ? $args['fields'] : [], 'mcp')))],
                'validate_birth_form' => Forms::issues(Forms::data($record())),
                'get_birth_form_preview' => (function () use ($record) {
                    $view = Forms::view($record());
                    return array_intersect_key($view, array_flip(['ref', 'status', 'printable', 'issues', 'meta']));
                })(),
                'get_payment_status' => (function () use ($record) {
                    $r = $record();
                    $payment = Db::one('SELECT status FROM payments WHERE record_id = ? ORDER BY FIELD(status, "captured","refunded","disputed","authorized","failed","created"), id DESC LIMIT 1', [$r['id']]);
                    $entitlement = Fulfilment::entitlement((int) $r['id']);
                    return ['ref' => $r['public_ref'], 'form_status' => $r['status'], 'payment_status' => $payment['status'] ?? 'none', 'pdf_available' => ($entitlement['status'] ?? null) === 'active'];
                })(),
                'request_checkout' => ['review_url' => rtrim(Config::get('APP_URL'), '/') . '/?ref=' . $record()['public_ref'], 'price_inr' => Payments::price() / 100,
                    'note' => 'Ask the customer to open this link, sign in with their email code, check every value, confirm and pay.'],
                'request_pdf_generation' => (function () use ($record) {
                    $r = $record();
                    Fulfilment::requireActive($r);
                    return ['download_url' => Fulfilment::link($r), 'expires_in_seconds' => 600];
                })(),
                default => throw new \OutOfBoundsException("Unknown tool: $name", -32602),
            };
            Audit::log('mcp', (int) $token['id'], "mcp.$name", 'record', isset($args['ref']) ? substr((string) $args['ref'], 0, 64) : null);
            return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES)]], 'structuredContent' => $data, 'isError' => false];
        } catch (UserError $e) {
            Audit::log('mcp', (int) $token['id'], "mcp.$name", null, null, 'rejected');
            $detail = $e->fields ? ' ' . json_encode($e->fields, JSON_UNESCAPED_SLASHES) : '';
            return ['content' => [['type' => 'text', 'text' => $e->getMessage() . $detail]], 'isError' => true];
        }
    }
}
