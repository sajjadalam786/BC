<?php
declare(strict_types=1);

namespace App;

/** PDF generation, download links and email copies. All of them need an active paid entitlement. */
final class Fulfilment
{
    public static function entitlement(int $recordId): ?array
    {
        return Db::one('SELECT * FROM payment_entitlements WHERE record_id = ?', [$recordId]);
    }

    public static function requireActive(array $record): array
    {
        $entitlement = self::entitlement((int) $record['id']);
        if (!$entitlement || $entitlement['status'] !== 'active') {
            throw new UserError($entitlement ? 'Access to this form is on hold because the payment was refunded or disputed.' : 'Payment for this form has not been confirmed yet.', 403);
        }
        if ($record['confirmed_hash'] === null) {
            throw new UserError('Please review and confirm your details to finish.', 409);
        }
        return $entitlement;
    }

    /** Generates the PDF in memory (never stored). A failed attempt is logged and can be retried freely. */
    public static function generate(array $record, string $requestedBy): string
    {
        $entitlement = self::requireActive($record);
        $data = Forms::data($record);
        if (!hash_equals($record['confirmed_hash'], Forms::hash($data['values']))) {
            throw new \RuntimeException('Form data does not match the confirmed version');
        }
        $job = Db::insert(
            'INSERT INTO document_jobs (record_id, entitlement_id, template_version, requested_by, status) VALUES (?,?,?,?, "pending")',
            [$record['id'], $entitlement['id'], $record['template_version'], $requestedBy]
        );
        try {
            $pdf = Pdf::render(FormSchema::printable($data['values']), false, Pdf::template($record['template_version']));
        } catch (\Throwable $e) {
            Db::run('UPDATE document_jobs SET status = "failed", last_error_code = ? WHERE id = ?', [substr((new \ReflectionClass($e))->getShortName(), 0, 64), $job]);
            throw $e;
        }
        Db::run('UPDATE document_jobs SET status = "done", generated_at = NOW() WHERE id = ?', [$job]);
        Db::run('UPDATE birth_form_records SET status = "fulfilled" WHERE id = ? AND status = "paid"', [$record['id']]);
        return $pdf;
    }

    public static function filename(array $record): string
    {
        return 'birth-declaration-' . substr($record['public_ref'], 0, 8) . '.pdf';
    }

    /** Short-lived signed download link (10 minutes). */
    public static function link(array $record): string
    {
        $expires = time() + 600;
        return rtrim(Config::get('APP_URL'), '/') . '/download.php?' . http_build_query([
            'ref' => $record['public_ref'], 'exp' => $expires, 'sig' => Crypto::hmac("download:{$record['public_ref']}:$expires"),
        ]);
    }

    public static function linkValid(string $ref, int $expires, string $signature): bool
    {
        return $expires >= time() && hash_equals(Crypto::hmac("download:$ref:$expires"), $signature);
    }

    /** Emails the PDF if the customer opted in. Failures are logged for retry; payment state is never affected. */
    public static function emailCopy(array $record, ?int $logId = null): bool
    {
        $customerId = (int) $record['customer_id'];
        if (!Consent::has($customerId, (int) $record['id'], 'email_copy')) {
            return false;
        }
        $email = Customers::contact($customerId)['email'];
        if ($email === null) {
            return false;
        }
        $logId ??= Db::insert('INSERT INTO email_delivery_logs (record_id, destination_masked) VALUES (?,?)', [$record['id'], Crypto::maskEmail($email)]);
        $error = null;
        try {
            $sent = Mailer::send(
                $email,
                'Your birth registration declaration form',
                "Your filled declaration form is attached.\n\nPrint it at 100% (actual size) on A4 paper, sign it by hand and submit it to the registrar's office.\n\n"
                . "This service helps prepare the form only. It is not a government service and does not issue birth certificates.",
                ['name' => self::filename($record), 'type' => 'application/pdf', 'data' => self::generate($record, 'email')]
            );
        } catch (\Throwable $e) {
            $sent = false;
            $error = (new \ReflectionClass($e))->getShortName();
        }
        Db::run(
            'UPDATE email_delivery_logs SET status = ?, attempts = attempts + 1, error_code = ? WHERE id = ?',
            [$sent ? 'sent' : 'failed', $sent ? null : ($error ?? 'MailRejected'), $logId]
        );
        return $sent;
    }

    public static function afterCapture(int $recordId): void
    {
        $record = Forms::byId($recordId);
        if ($record['confirmed_hash'] !== null) {
            self::emailCopy($record);
        }
    }

    /** Cron: retry failed emails (max 3 attempts, last 2 days). */
    public static function retryEmails(): int
    {
        $rows = Db::all('SELECT id, record_id FROM email_delivery_logs WHERE status = "failed" AND attempts < 3 AND created_at > DATE_SUB(NOW(), INTERVAL 2 DAY)');
        foreach ($rows as $row) {
            self::emailCopy(Forms::byId((int) $row['record_id']), (int) $row['id']);
        }
        return count($rows);
    }
}
