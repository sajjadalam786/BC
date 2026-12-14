<?php
declare(strict_types=1);

namespace App;

/** JSON actions behind public_html/api.php. Every action except login requires a verified email session. */
final class CustomerApi
{
    public static function handle(string $action, array $in): array
    {
        return match ($action) {
            'session' => self::session(),
            'otp_send' => self::otpSend($in),
            'otp_verify' => self::otpVerify($in),
            'logout' => self::logout(),
            'draft_create' => ['form' => Forms::view(Forms::create(self::customerId(), (array) ($in['consent'] ?? [])))],
            'draft_get' => ['form' => Forms::view(self::record($in))],
            'draft_save' => ['form' => Forms::view(Forms::save(self::record($in), (array) ($in['values'] ?? []), 'manual', array_map('strval', (array) ($in['reviewed'] ?? []))))],
            'draft_delete' => self::draftDelete($in),
            'extract' => self::extract($in),
            'confirm' => ['form' => Forms::view(Forms::confirm(self::record($in)))],
            'order_create' => self::orderCreate($in),
            'payment_verify' => self::paymentVerify($in),
            'pdf_link' => ['url' => Fulfilment::link(self::requirePaid($in))],
            'email_copy' => self::emailCopy($in),
            'mcp_token_create' => self::mcpTokenCreate($in),
            'mcp_token_revoke' => self::mcpTokenRevoke(),
            default => throw new UserError('Unknown action.', 404),
        };
    }

    private static function customerId(): int
    {
        return (int) ($_SESSION['customer_id'] ?? throw new UserError('Please verify your email first.', 401));
    }

    private static function record(array $in): array
    {
        return Forms::find(self::customerId(), (string) ($in['ref'] ?? ''));
    }

    private static function requirePaid(array $in): array
    {
        $record = self::record($in);
        Fulfilment::requireActive($record);
        return $record;
    }

    private static function session(): array
    {
        $base = ['price_paise' => Payments::price(), 'business' => Config::get('BUSINESS_NAME', 'Birth Declaration Form Help'), 'consent_text' => Consent::TEXT];
        if (!isset($_SESSION['customer_id'])) {
            return $base + ['loggedIn' => false];
        }
        $id = (int) $_SESSION['customer_id'];
        return $base + ['loggedIn' => true, 'email' => Crypto::maskEmail((string) Customers::contact($id)['email']), 'records' => Forms::listForCustomer($id)];
    }

    private static function otpSend(array $in): array
    {
        $mobile = Crypto::normalizeMobile((string) ($in['mobile'] ?? ''));
        $email = trim((string) ($in['email'] ?? ''));
        $errors = [];
        if ($mobile === null) {
            $errors['mobile'] = 'Enter a valid 10-digit Indian mobile number.';
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($errors) {
            throw new UserError('Please check your details.', 422, $errors);
        }
        RateLimit::enforce('otp_send_ip', Http::ip(), 5, 600);
        RateLimit::enforce('otp_send_email', strtolower($email), 3, 600);
        $_SESSION['pending'] = ['mobile' => $mobile, 'email' => $email];
        Otp::send($email);
        return ['sent' => true, 'email' => Crypto::maskEmail($email)];
    }

    private static function otpVerify(array $in): array
    {
        $pending = $_SESSION['pending'] ?? throw new UserError('Please request a code first.', 400);
        RateLimit::enforce('otp_verify_ip', Http::ip(), 10, 600);
        if (!Otp::verify($pending['email'], (string) ($in['code'] ?? ''))) {
            throw new UserError('That code is wrong or has expired.', 422, ['code' => 'Wrong or expired code.']);
        }
        $customerId = Customers::findOrCreate($pending['mobile'], $pending['email']);
        session_regenerate_id(true);
        unset($_SESSION['pending']);
        $_SESSION['customer_id'] = $customerId;
        Audit::log('customer', $customerId, 'customer.login');
        return self::session();
    }

    private static function logout(): array
    {
        $_SESSION = [];
        session_regenerate_id(true);
        return ['loggedIn' => false];
    }

    private static function draftDelete(array $in): array
    {
        $record = self::record($in);
        if (!in_array($record['status'], ['draft', 'confirmed'], true)) {
            throw new UserError('Paid forms are kept for the retention period. Contact support to delete one earlier.', 409);
        }
        Forms::purge($record, 'customer', self::customerId());
        return ['deleted' => true];
    }

    private static function extract(array $in): array
    {
        $record = self::record($in);
        if (!Consent::has(self::customerId(), (int) $record['id'], 'ai_upload')) {
            throw new UserError('Please allow automatic reading of uploads first.', 403);
        }
        RateLimit::enforce('extract', (string) self::customerId(), 10, 3600);
        set_time_limit(150);
        $result = Extraction::run(Upload::files());
        $record = Forms::applyExtraction($record, $result);
        Audit::log('customer', self::customerId(), 'form.extract', 'record', $record['public_ref'], 'ok', ['missing' => count($result['missing']), 'conflicts' => count($result['conflicts'])]);
        return ['form' => Forms::view($record)];
    }

    private static function orderCreate(array $in): array
    {
        $record = self::record($in);
        $payment = Payments::startOrder($record);
        $contact = Customers::contact(self::customerId());
        return [
            'key_id' => Config::get('RAZORPAY_KEY_ID'),
            'order_id' => $payment['rzp_order_id'],
            'amount' => (int) $payment['amount_paise'],
            'currency' => $payment['currency'],
            'name' => Config::get('BUSINESS_NAME', 'Birth Declaration Form Help'),
            'prefill' => ['email' => $contact['email'], 'contact' => $contact['mobile']],
        ];
    }

    private static function paymentVerify(array $in): array
    {
        $record = self::record($in);
        $payment = Payments::verifyCheckout($record, (string) ($in['razorpay_order_id'] ?? ''), (string) ($in['razorpay_payment_id'] ?? ''), (string) ($in['razorpay_signature'] ?? ''));
        return ['payment_status' => $payment['status'], 'form' => Forms::view(Forms::byId((int) $record['id']))];
    }

    private static function emailCopy(array $in): array
    {
        $record = self::requirePaid($in);
        RateLimit::enforce('email_copy', $record['public_ref'], 3, 3600);
        Consent::grant(self::customerId(), (int) $record['id'], 'email_copy');
        if (!Fulfilment::emailCopy($record)) {
            throw new UserError('The email could not be sent right now. We will retry automatically; you can also download the PDF.', 502);
        }
        return ['sent' => true];
    }

    private static function mcpTokenCreate(array $in): array
    {
        $customerId = self::customerId();
        if (empty($in['consent'])) {
            throw new UserError('Please agree to let an AI assistant work on your drafts.');
        }
        RateLimit::enforce('mcp_token', (string) $customerId, 5, 3600);
        Consent::grant($customerId, null, 'mcp');
        $token = Crypto::token();
        Db::run('INSERT INTO mcp_tokens (token_hash, customer_id, expires_at) VALUES (?,?, DATE_ADD(NOW(), INTERVAL 24 HOUR))', [hash('sha256', $token), $customerId]);
        Audit::log('customer', $customerId, 'mcp.token_create');
        return ['token' => $token, 'endpoint' => rtrim(Config::get('APP_URL'), '/') . '/mcp.php', 'expires_in_hours' => 24];
    }

    private static function mcpTokenRevoke(): array
    {
        $customerId = self::customerId();
        Db::run('UPDATE mcp_tokens SET revoked_at = NOW() WHERE customer_id = ? AND revoked_at IS NULL', [$customerId]);
        Consent::withdraw($customerId, null, 'mcp');
        Audit::log('customer', $customerId, 'mcp.token_revoke');
        return ['revoked' => true];
    }
}
