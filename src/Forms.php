<?php
declare(strict_types=1);

namespace App;

/**
 * Draft lifecycle. A record's data is one encrypted JSON document:
 *   values:    field => exact value (or null)
 *   meta:      field => {origin: manual|ai_mapped|mcp|admin, confidence, needs_review, reason, confirmed}
 *   conflicts: field => [{value, source}, ...] awaiting the customer's choice
 */
final class Forms
{
    private const EDITABLE = ['draft', 'confirmed'];

    public static function create(int $customerId, array $consents, string $actorType = 'customer'): array
    {
        if (empty($consents['processing'])) {
            throw new UserError('Please agree to the processing of your details to continue.');
        }
        $ref = bin2hex(random_bytes(13));
        $id = Db::insert(
            'INSERT INTO birth_form_records (public_ref, customer_id, template_version, status, data_enc, purge_after) VALUES (?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? DAY))',
            [$ref, $customerId, FormSchema::TEMPLATE_VERSION, 'draft', Crypto::encryptJson(['values' => [], 'meta' => [], 'conflicts' => []]), (int) Config::get('RETENTION_DRAFT_DAYS', '7')]
        );
        foreach (['processing', 'ai_upload', 'email_copy'] as $purpose) {
            if (!empty($consents[$purpose])) {
                Consent::grant($customerId, $id, $purpose);
            }
        }
        Audit::log($actorType, $customerId, 'form.create', 'record', $ref);
        return self::byId($id);
    }

    /** Ownership check: a customer can only ever load their own records. */
    public static function find(int $customerId, string $ref): array
    {
        $row = preg_match('/^[a-f0-9]{26}$/', $ref) ? Db::one('SELECT * FROM birth_form_records WHERE public_ref = ? AND customer_id = ?', [$ref, $customerId]) : null;
        return $row ?? throw new UserError('Form not found.', 404);
    }

    public static function byId(int $id): array
    {
        return Db::one('SELECT * FROM birth_form_records WHERE id = ?', [$id]) ?? throw new UserError('Form not found.', 404);
    }

    public static function byRef(string $ref): ?array
    {
        return preg_match('/^[a-f0-9]{26}$/', $ref) ? Db::one('SELECT * FROM birth_form_records WHERE public_ref = ?', [$ref]) : null;
    }

    public static function listForCustomer(int $customerId): array
    {
        $rows = Db::all('SELECT * FROM birth_form_records WHERE customer_id = ? AND status <> "cancelled" ORDER BY id DESC LIMIT 20', [$customerId]);
        return array_map(fn ($r) => [
            'ref' => $r['public_ref'],
            'status' => $r['status'],
            'created_at' => $r['created_at'],
            'child_name' => $r['data_enc'] ? (self::data($r)['values']['child_name'] ?? null) : null,
        ], $rows);
    }

    public static function data(array $record): array
    {
        if ($record['data_enc'] === null) {
            throw new UserError('The details of this form were deleted under the retention policy.', 410);
        }
        return Crypto::decryptJson($record['data_enc']);
    }

    /** Customer edits are allowed until payment, and also after payment if the details were never confirmed (payment raced an edit). */
    private static function assertEditable(array $record): void
    {
        $paidUnconfirmed = $record['status'] === 'paid' && $record['confirmed_hash'] === null;
        if (!in_array($record['status'], self::EDITABLE, true) && !$paidUnconfirmed) {
            throw new UserError('This form is paid and locked. Please contact support for corrections.', 409);
        }
    }

    /**
     * Validates every input value (all or nothing). Unchanged values keep their provenance and review flags,
     * so re-saving the whole form never silently clears an AI review flag. $reviewed lists fields the customer ticked as checked.
     * @return array the updated record
     */
    public static function save(array $record, array $input, string $origin, array $reviewed = []): array
    {
        self::assertEditable($record);
        $data = self::data($record);
        $errors = [];
        foreach ($input as $key => $raw) {
            [$value, $error] = FormSchema::check((string) $key, $raw);
            if ($error !== null) {
                $errors[$key] = $error;
                continue;
            }
            if (array_key_exists($key, $data['values']) && $data['values'][$key] === $value) {
                continue;
            }
            $data['values'][$key] = $value;
            $data['meta'][$key] = [
                'origin' => $origin,
                'confidence' => 1.0,
                'needs_review' => $origin === 'mcp' && $value !== null,
                'reason' => $origin === 'mcp' && $value !== null ? 'Entered by an AI assistant. Please check the spelling.' : null,
                'confirmed' => false,
            ];
        }
        if ($errors) {
            throw new UserError('Please correct the highlighted fields.', 422, $errors);
        }
        foreach ($reviewed as $key) {
            if (isset($data['meta'][$key])) {
                $data['meta'][$key]['needs_review'] = false;
            }
            unset($data['conflicts'][$key]);
        }
        return self::store($record, $data);
    }

    /** Merges sanitized extraction output. Never overwrites a customer's value: a difference becomes a conflict to resolve. */
    public static function applyExtraction(array $record, array $result): array
    {
        self::assertEditable($record);
        $data = self::data($record);
        foreach ($result['fields'] as $key => $r) {
            $current = $data['values'][$key] ?? null;
            if ($r['value'] === null) {
                if ($current === null && $r['needs_review']) {
                    $data['meta'][$key] = ['origin' => 'ai_mapped', 'confidence' => 0.0, 'needs_review' => true, 'reason' => $r['reason'], 'confirmed' => false];
                }
                continue;
            }
            if ($current === null) {
                $data['values'][$key] = $r['value'];
                $data['meta'][$key] = ['origin' => 'ai_mapped', 'confidence' => $r['confidence'], 'needs_review' => $r['needs_review'], 'reason' => $r['reason'], 'confirmed' => false];
            } elseif ($current !== $r['value']) {
                $data['conflicts'][$key] = [['value' => $current, 'source' => 'entered earlier'], ['value' => $r['value'], 'source' => 'uploaded document']];
                $data['meta'][$key]['needs_review'] = true;
            }
        }
        foreach ($result['conflicts'] as $key => $candidates) {
            $current = $data['values'][$key] ?? null;
            if ($current !== null && !in_array($current, array_column($candidates, 'value'), true)) {
                $candidates[] = ['value' => $current, 'source' => 'entered earlier'];
            }
            $data['conflicts'][$key] = $candidates;
            $data['meta'][$key] = ['origin' => 'ai_mapped', 'confidence' => 0.0, 'needs_review' => true, 'reason' => 'Documents disagree. Please choose the correct value.', 'confirmed' => false];
        }
        return self::store($record, $data);
    }

    public static function issues(array $data): array
    {
        $review = array_keys(array_filter($data['meta'], fn ($m) => !empty($m['needs_review'])));
        $missing = FormSchema::missing($data['values']);
        $conflicts = array_keys($data['conflicts']);
        return ['missing' => $missing, 'needs_review' => $review, 'conflicts' => $conflicts, 'ready' => !$missing && !$review && !$conflicts];
    }

    public static function hash(array $values): string
    {
        ksort($values);
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    /** The customer's explicit confirmation. Also dry-runs the PDF so overflowing text is caught before payment. */
    public static function confirm(array $record, string $actorType = 'customer', ?int $actorId = null): array
    {
        self::assertEditable($record);
        $data = self::data($record);
        $issues = self::issues($data);
        if (!$issues['ready']) {
            throw new UserError('Please complete and check every highlighted field before confirming.', 422, ['issues' => $issues]);
        }
        Pdf::render(FormSchema::printable($data['values']));
        foreach (array_keys($data['values']) as $key) {
            $data['meta'][$key]['confirmed'] = true;
        }
        Db::run(
            'UPDATE birth_form_records SET data_enc = ?, data_version = data_version + 1, confirmed_hash = ?, confirmed_at = NOW(), status = IF(status = "paid", "paid", "confirmed") WHERE id = ?',
            [Crypto::encryptJson($data), self::hash($data['values']), $record['id']]
        );
        Audit::log($actorType, $actorId ?? (int) $record['customer_id'], 'form.confirm', 'record', $record['public_ref']);
        return self::byId((int) $record['id']);
    }

    /** Post-payment correction by staff: keeps the previous version, needs a reason, re-confirms on the customer's behalf. */
    public static function adminCorrect(array $record, array $input, string $reason, int $adminId): array
    {
        if (trim($reason) === '') {
            throw new UserError('A reason is required for corrections.');
        }
        $data = self::data($record);
        $errors = [];
        $changed = [];
        foreach ($input as $key => $raw) {
            [$value, $error] = FormSchema::check((string) $key, $raw);
            if ($error !== null) {
                $errors[$key] = $error;
            } elseif (($data['values'][$key] ?? null) !== $value) {
                $data['values'][$key] = $value;
                $data['meta'][$key] = ['origin' => 'admin', 'confidence' => 1.0, 'needs_review' => false, 'reason' => null, 'confirmed' => true];
                $changed[] = $key;
            }
        }
        if ($errors) {
            throw new UserError('Please correct the highlighted fields.', 422, $errors);
        }
        if (FormSchema::missing($data['values'])) {
            throw new UserError('Required fields cannot be emptied.');
        }
        if (!$changed) {
            return $record;
        }
        Pdf::render(FormSchema::printable($data['values']));
        Db::tx(function () use ($record, $data, $reason, $adminId) {
            Db::run(
                'INSERT INTO birth_form_record_versions (record_id, data_version, data_enc, changed_by_type, changed_by_id, reason) VALUES (?,?,?,?,?,?)',
                [$record['id'], $record['data_version'], $record['data_enc'], 'admin', $adminId, mb_substr($reason, 0, 255)]
            );
            Db::run(
                'UPDATE birth_form_records SET data_enc = ?, data_version = data_version + 1, confirmed_hash = ?, confirmed_at = NOW() WHERE id = ?',
                [Crypto::encryptJson($data), self::hash($data['values']), $record['id']]
            );
        });
        Audit::log('admin', $adminId, 'form.correct', 'record', $record['public_ref'], 'ok', ['fields' => $changed]);
        return self::byId((int) $record['id']);
    }

    /** Deletes the form details now (customer for unpaid drafts, admin for any record). Payment and audit rows stay. */
    public static function purge(array $record, string $actorType, int $actorId): void
    {
        Db::run('DELETE FROM birth_form_record_versions WHERE record_id = ?', [$record['id']]);
        Db::run('UPDATE birth_form_records SET data_enc = NULL, status = IF(status IN ("draft","confirmed"), "cancelled", status) WHERE id = ?', [$record['id']]);
        Audit::log($actorType, $actorId, 'form.purge', 'record', $record['public_ref']);
    }

    /** What the website and MCP preview show. */
    public static function view(array $record): array
    {
        $data = self::data($record);
        $entitlement = Fulfilment::entitlement((int) $record['id']);
        $customerId = (int) $record['customer_id'];
        return [
            'ref' => $record['public_ref'],
            'status' => $record['status'],
            'confirmed' => $record['confirmed_hash'] !== null,
            'values' => (object) $data['values'],
            'meta' => (object) $data['meta'],
            'conflicts' => (object) $data['conflicts'],
            'issues' => self::issues($data),
            'printable' => (object) FormSchema::printable($data['values']),
            'paid' => ($entitlement['status'] ?? null) === 'active',
            'payment_restricted' => $entitlement !== null && $entitlement['status'] !== 'active',
            'price_paise' => Payments::price(),
            'consents' => [
                'ai_upload' => Consent::has($customerId, (int) $record['id'], 'ai_upload'),
                'email_copy' => Consent::has($customerId, (int) $record['id'], 'email_copy'),
            ],
        ];
    }

    private static function store(array $record, array $data): array
    {
        // Any change withdraws an earlier confirmation; a paid-but-unconfirmed record stays paid.
        Db::run(
            'UPDATE birth_form_records SET data_enc = ?, data_version = data_version + 1, confirmed_hash = NULL, confirmed_at = NULL, status = IF(status = "paid", "paid", "draft") WHERE id = ?',
            [Crypto::encryptJson($data), $record['id']]
        );
        return self::byId((int) $record['id']);
    }
}
