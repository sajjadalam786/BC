<?php
declare(strict_types=1);

namespace App;

/** An error whose message is safe to show to the user. The code is the HTTP status. */
final class UserError extends \RuntimeException
{
    public function __construct(string $message, int $status = 400, public readonly array $fields = [])
    {
        parent::__construct($message, $status);
    }
}
