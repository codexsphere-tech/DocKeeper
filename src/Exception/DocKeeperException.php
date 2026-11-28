<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use RuntimeException;
use Throwable;

/**
 * Base exception carrying the HTTP status used in the JSON error response.
 */
class DocKeeperException extends RuntimeException
{
    public function __construct(string $message, private readonly int $httpStatus = 500, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
