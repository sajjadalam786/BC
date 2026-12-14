<?php
declare(strict_types=1);

namespace App;

/**
 * Payment state, driven only by Razorpay data the server fetched or a signed webhook.
 * Never by the browser's word: a checkout callback is verified, then the payment is fetched from Razorpay.
 * Idempotent: unique order/payment ids, a unique entitlement per form, and status that only moves forward.
 */
final class Payments
{
    private const RANK = ['created' => 0, 'failed' => 1, 'authorized' => 2, 'captured' => 3, 'refunded' => 4, 'disputed' => 4];

    public static function price(): int
    {
        return (int) Config::get('PRICE_PAISE');
    }

    public static function startOrder(array $record): array
    {
        if ($record['status'] !== 'confirmed') {
            throw new UserError($record['status'] === 'draft' ? 'Please review and confirm your details first.' : 'This form is already paid.', 409);
        }
        $price = self::price();
        $existing = Db::one('SELECT * FROM payments WHERE record_id = ? AND status = "created" AND amount_paise = ? ORDER BY id DESC LIMIT 1', [$record['id'], $price]);
        if ($existing) {
            return $existing;
        }
        $order = Razorpay::createOrder($price, $record['public_ref']);
        $id = Db::insert('INSERT INTO payments (record_id, rzp_order_id, amount_paise, currency, status) VALUES (?,?,?,?, "created")', [$record['id'], $order['id'], $order['amount'], $order['currency']]);
        Audit::log('customer', (int) $record['customer_id'], 'payment.order_created', 'payment', (string) $id);
        return Db::one('SELECT * FROM payments WHERE id = ?', [$id]);
    }

    /**
     * Applies a Razorpay payment entity (fetched from the API or inside a verified webhook).
     * $force marks refund/dispute events. Returns the updated payments row.
     */
    public static function apply(array $payment, string $via, ?string $force = null): array
    {
        $row = Db::one('SELECT * FROM payments WHERE rzp_order_id = ?', [(string) ($payment['order_id'] ?? '')]);
        if (!$row) {
            throw new \DomainException('Unknown order');
        }
        if ((int) ($payment['amount'] ?? -1) !== (int) $row['amount_paise'] || ($payment['currency'] ?? '') !== $row['currency']) {
            Audit::log('system', null, 'payment.amount_mismatch', 'payment', (string) $row['id'], 'rejected', ['via' => $via]);
            throw new \DomainException('Amount mismatch');
        }
        $status = $force ?? ['captured' => 'captured', 'authorized' => 'authorized', 'failed' => 'failed', 'refunded' => 'refunded'][$payment['status'] ?? ''] ?? null;
        if ($status === null) {
            return $row;
        }

        $newEntitlement = Db::tx(function () use ($row, $payment, $status, $via) {
            $current = Db::one('SELECT status, rzp_payment_id FROM payments WHERE id = ? FOR UPDATE', [$row['id']]);
            if (self::RANK[$status] <= self::RANK[$current['status']]) {
                if ($status === 'captured' && $current['rzp_payment_id'] !== ($payment['id'] ?? null) && $current['status'] === 'captured') {
                    Audit::log('system', null, 'payment.second_capture', 'payment', (string) $row['id'], 'needs_refund', ['via' => $via]);
                }
                return false;
            }
            Db::run('UPDATE payments SET status = ?, rzp_payment_id = ?, verified_at = NOW() WHERE id = ?', [$status, $payment['id'] ?? null, $row['id']]);
            Audit::log('system', null, "payment.$status", 'payment', (string) $row['id'], 'ok', ['via' => $via]);

            if ($status === 'captured') {
                $created = Db::run('INSERT IGNORE INTO payment_entitlements (payment_id, record_id, status) VALUES (?,?, "active")', [$row['id'], $row['record_id']])->rowCount() === 1;
                if (!$created) {
                    Audit::log('system', null, 'payment.duplicate_for_form', 'payment', (string) $row['id'], 'needs_refund', ['via' => $via]);
                }
                Db::run(
                    'UPDATE birth_form_records SET status = "paid", purge_after = DATE_ADD(NOW(), INTERVAL ? DAY) WHERE id = ? AND status IN ("draft","confirmed")',
                    [(int) Config::get('RETENTION_PAID_DAYS', '90'), $row['record_id']]
                );
                return $created;
            }
            if ($status === 'refunded' || $status === 'disputed') {
                Db::run('UPDATE payment_entitlements SET status = "restricted" WHERE payment_id = ?', [$row['id']]);
            }
            return false;
        });

        if ($newEntitlement) {
            Fulfilment::afterCapture((int) $row['record_id']);
        }
        return Db::one('SELECT * FROM payments WHERE id = ?', [$row['id']]);
    }

    /** Browser callback after Checkout: verify signature, then trust only what Razorpay's API says. */
    public static function verifyCheckout(array $record, string $orderId, string $paymentId, string $signature): array
    {
        if (!preg_match('/^order_[A-Za-z0-9]{6,40}$/', $orderId) || !preg_match('/^pay_[A-Za-z0-9]{6,40}$/', $paymentId)) {
            throw new UserError('Invalid payment reference.');
        }
        $row = Db::one('SELECT id FROM payments WHERE rzp_order_id = ? AND record_id = ?', [$orderId, $record['id']]);
        if (!$row || !Razorpay::checkoutSignatureValid($orderId, $paymentId, $signature)) {
            Audit::log('customer', (int) $record['customer_id'], 'payment.verify', 'record', $record['public_ref'], 'rejected');
            throw new UserError('Payment could not be verified.', 400);
        }
        $payment = Razorpay::fetchPayment($paymentId);
        if (($payment['order_id'] ?? null) !== $orderId) {
            throw new UserError('Payment could not be verified.', 400);
        }
        return self::apply($payment, 'checkout');
    }

    /** Signed webhook. Returns the HTTP status to answer with (Razorpay retries on non-2xx). */
    public static function handleWebhook(string $rawBody, string $signature, ?string $eventId): int
    {
        if (!Razorpay::webhookSignatureValid($rawBody, $signature)) {
            Audit::log('system', null, 'webhook.signature', null, null, 'rejected');
            return 400;
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            return 400;
        }
        $eventId = $eventId ?: hash('sha256', $rawBody);
        $seen = Db::one('SELECT processed_at FROM payment_webhook_events WHERE rzp_event_id = ?', [$eventId]);
        if ($seen && $seen['processed_at'] !== null) {
            return 200;
        }
        Db::run('INSERT IGNORE INTO payment_webhook_events (rzp_event_id, event_type) VALUES (?,?)', [$eventId, substr((string) ($event['event'] ?? ''), 0, 64)]);

        $type = (string) ($event['event'] ?? '');
        $payment = $event['payload']['payment']['entity'] ?? null;
        if (is_array($payment)) {
            $force = str_starts_with($type, 'payment.dispute') ? 'disputed' : (str_starts_with($type, 'refund.') ? 'refunded' : null);
            try {
                self::apply($payment, 'webhook', $force);
            } catch (\DomainException) {
                // Not ours, or tampered amount: recorded, acknowledged, never retried into a paid state.
            }
        }
        Db::run('UPDATE payment_webhook_events SET processed_at = NOW() WHERE rzp_event_id = ?', [$eventId]);
        return 200;
    }

    /** Cron: re-fetch recent unfinished orders from Razorpay so a missed webhook or closed tab never loses a payment. */
    public static function reconcile(int $days = 3): int
    {
        $count = 0;
        foreach (Db::all('SELECT rzp_order_id FROM payments WHERE status IN ("created","authorized") AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)', [$days]) as $row) {
            foreach (Razorpay::orderPayments($row['rzp_order_id']) as $payment) {
                self::apply($payment, 'reconcile');
                $count++;
            }
        }
        return $count;
    }
}
