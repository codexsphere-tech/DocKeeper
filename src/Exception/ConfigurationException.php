<?php

declare(strict_types=1);

namespace DocKeeper\Exception;

use Throwable;

/** Server-side configuration is missing or invalid. */
final class ConfigurationException extends DocKeeperException
{
    public function __construct(string $message = 'Application configuration is invalid.', ?Throwable $previous = null)
    {
        parent::__construct($message, 500, $previous);
    }
}
