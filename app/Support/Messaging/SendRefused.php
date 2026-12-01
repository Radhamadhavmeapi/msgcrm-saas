<?php

namespace App\Support\Messaging;

use RuntimeException;

/** A message was not sent for a safety or account reason (reason = machine code). */
class SendRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
