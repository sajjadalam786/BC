<?php
declare(strict_types=1);

namespace App;

final class Consent
{
    /** Bump when the consent wording on the website changes. */
    public const VERSION = '2026-12-v1';

    public const TEXT = [
        'processing' => 'I agree that my details are processed to prepare this declaration form and kept only for the stated retention period.',
        'ai_upload' => 'I agree that documents I upload are sent to an AI service to read the details. The files are not stored.',
        'email_copy' => 'Email me a copy of the finished PDF.',
        'mcp' => 'I allow an AI assistant that I connect to create and edit drafts for me. I will still review and pay on this website.',
    ];

    public static function grant(int $customerId, ?int $recordId, string $purpose): void
    {
        if (!self::has($customerId, $recordId, $purpose)) {
            Db::run('INSERT INTO consent_records (customer_id, record_id, purpose, consent_version) VALUES (?,?,?,?)', [$customerId, $recordId, $purpose, self::VERSION]);
        }
    }

    public static function has(int $customerId, ?int $recordId, string $purpose): bool
    {
        return (bool) Db::one(
            'SELECT id FROM consent_records WHERE customer_id = ? AND record_id <=> ? AND purpose = ? AND withdrawn_at IS NULL',
            [$customerId, $recordId, $purpose]
        );
    }

    public static function withdraw(int $customerId, ?int $recordId, string $purpose): void
    {
        Db::run('UPDATE consent_records SET withdrawn_at = NOW() WHERE customer_id = ? AND record_id <=> ? AND purpose = ? AND withdrawn_at IS NULL', [$customerId, $recordId, $purpose]);
    }
}
