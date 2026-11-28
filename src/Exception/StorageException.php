<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use Throwable;

/** Filesystem failure while creating a directory, writing, or reading a file. */
final class StorageException extends DocKeeperException
{
    public function __construct(string $message = 'Storage operation failed.', ?Throwable $previous = null)
    {
        parent::__construct($message, 500, $previous);
    }
}
