<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use Throwable;

/** Invalid client input (field, size, extension, MIME type, path, ...). */
final class ValidationException extends DocKeeperException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 422, $previous);
    }
}
