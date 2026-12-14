<?php
declare(strict_types=1);

namespace App;

/**
 * MAIL_DRIVER=mail uses PHP mail(), which Hostinger routes through its own mail server (MAIL_FROM must be a mailbox on your domain).
 * MAIL_DRIVER=log writes messages to a file for local development only.
 * shortcut: no SMTP client; switch to an SMTP library if mail() deliverability is poor on your plan.
 */
final class Mailer
{
    /** @param array{name: string, type: string, data: string}|null $attachment */
    public static function send(string $to, string $subject, string $body, ?array $attachment = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
            throw new \InvalidArgumentException('Invalid email header');
        }
        if (Config::get('MAIL_DRIVER', 'mail') === 'log') {
            if (Config::isProduction()) {
                throw new \RuntimeException('MAIL_DRIVER=log is not allowed in production');
            }
            $note = $attachment ? "\n[attachment {$attachment['name']}, " . strlen($attachment['data']) . ' bytes]' : '';
            return (bool) file_put_contents(Config::get('MAIL_LOG_FILE', ROOT . '/storage/logs/mail.log'), sprintf("[%s] To: %s\nSubject: %s\n%s%s\n\n", date('c'), $to, $subject, $body, $note), FILE_APPEND);
        }

        $from = Config::get('MAIL_FROM');
        $headers = ['From' => sprintf('%s <%s>', Config::get('BUSINESS_NAME', 'Birth Declaration Form Help'), $from), 'MIME-Version' => '1.0'];
        if ($attachment) {
            $boundary = 'b' . bin2hex(random_bytes(12));
            $headers['Content-Type'] = "multipart/mixed; boundary=\"$boundary\"";
            $message = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$body\r\n"
                . "--$boundary\r\nContent-Type: {$attachment['type']}; name=\"{$attachment['name']}\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"{$attachment['name']}\"\r\n\r\n" . chunk_split(base64_encode($attachment['data'])) . "--$boundary--\r\n";
        } else {
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
            $message = $body;
        }
        return mail($to, $subject, $message, $headers, '-f' . $from);
    }
}
