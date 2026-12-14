<?php
declare(strict_types=1);

namespace App;

/** Razorpay REST (Orders + Payments) over cURL, and the two signature checks. Amounts are in paise. */
final class Razorpay
{
    private const API = 'https://api.razorpay.com/v1/';

    public static function createOrder(int $amountPaise, string $receipt): array
    {
        return self::request('POST', 'orders', ['amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => ['ref' => $receipt]]);
    }

    public static function fetchPayment(string $paymentId): array
    {
        return self::request('GET', 'payments/' . rawurlencode($paymentId));
    }

    public static function orderPayments(string $orderId): array
    {
        return self::request('GET', 'orders/' . rawurlencode($orderId) . '/payments')['items'] ?? [];
    }

    /** Checkout handler signature: HMAC-SHA256(order_id|payment_id, key_secret). */
    public static function checkoutSignatureValid(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', "$orderId|$paymentId", Config::get('RAZORPAY_KEY_SECRET')), $signature);
    }

    /** Webhook signature: HMAC-SHA256 over the raw request body with the webhook secret. */
    public static function webhookSignatureValid(string $rawBody, string $signature): bool
    {
        return $signature !== '' && hash_equals(hash_hmac('sha256', $rawBody, Config::get('RAZORPAY_WEBHOOK_SECRET')), $signature);
    }

    private static function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init(self::API . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => Config::get('RAZORPAY_KEY_ID') . ':' . Config::get('RAZORPAY_KEY_SECRET'),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($response) ? json_decode($response, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            Log::error("razorpay $method $path failed: http $status");
            throw new UserError('The payment service is unavailable. Please try again in a minute.', 502);
        }
        return $data;
    }
}
