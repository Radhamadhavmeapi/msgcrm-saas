<?php

namespace App\Support\Billing;

use RuntimeException;

class BillingException extends RuntimeException
{
    public function __construct(public string $reason, string $message)
    {
        parent::__construct($message);
    }
}
