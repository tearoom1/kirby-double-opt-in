<?php

namespace TearoomOne\DoubleOptIn\Providers;

use RuntimeException;
use Throwable;

/**
 * A provider refused or could not be reached. `temporary` marks
 * failures where trying the same link again later may succeed.
 */
class ProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $temporary = false,
        public readonly int $status = 0,
        Throwable|null $previous = null
    ) {
        parent::__construct($message, $status, $previous);
    }
}
