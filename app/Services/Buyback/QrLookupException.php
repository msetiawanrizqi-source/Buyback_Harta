<?php

namespace App\Services\Buyback;

use RuntimeException;
use Throwable;

class QrLookupException extends RuntimeException
{
    public function __construct(
        public readonly QrLookupFailure $failure,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
