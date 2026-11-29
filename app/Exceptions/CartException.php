<?php

namespace App\Exceptions;

use Exception;

// Carry a cart error code, HTTP status and extra data (e.g. variant options) to the caller
class CartException extends Exception
{
    public function __construct(
        public readonly string $error,
        string $message,
        public readonly int $status = 422,
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }
}
