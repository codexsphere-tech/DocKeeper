<?php

declare(strict_types=1);

namespace DocKeeper\Http;

use DocKeeper\Exception\DocKeeperException;
use DocKeeper\Support\Logger;
use Throwable;

/**
 * Converts exceptions into the documented JSON error envelope.
 */
final class ErrorHandler
{
    public static function toResponse(Throwable $exception, ?Logger $logger = null): Response
    {
        $logger ??= new Logger();

        if ($exception instanceof DocKeeperException && $exception->httpStatus() < 500) {
            $status = $exception->httpStatus();

            $logger->warn('Request rejected', [
                'status'    => $status,
                'exception' => $exception::class,
                'message'   => $exception->getMessage(),
            ]);

            return Response::error($exception->getMessage(), $status);
        }

        // Unexpected errors (PDOException, TypeError, ...) and all server-side
        // failures are logged without raw driver messages, which could contain
        // credentials, and never revealed to the caller.
        $context = [
            'exception' => $exception::class,
            'file'      => basename($exception->getFile()),
            'line'      => $exception->getLine(),
        ];

        if ($exception instanceof DocKeeperException) {
            $context['status'] = $exception->httpStatus();
        }

        $previous = $exception->getPrevious();
        if ($previous !== null) {
            $context['previous'] = $previous::class;
        }

        $logger->error('Exception occurred', $context);

        return Response::error('Internal server error.', 500);
    }
}
