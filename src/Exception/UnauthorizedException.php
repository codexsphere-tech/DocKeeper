<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use Throwable;

/** Authentication failed: missing or wrong secret_key. */
final class UnauthorizedException extends DocKeeperException
{
    public function __construct(string $message = 'Unauthorized: invalid secret_key.', ?Throwable $previous = null)
    {
        parent::__construct($message, 401, $previous);
    }
}
