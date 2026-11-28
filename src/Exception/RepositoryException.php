<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use Throwable;

/** Database failure. Details are logged, never returned to the client. */
final class RepositoryException extends DocKeeperException
{
    public function __construct(string $message = 'Database operation failed.', ?Throwable $previous = null)
    {
        parent::__construct($message, 500, $previous);
    }
}
