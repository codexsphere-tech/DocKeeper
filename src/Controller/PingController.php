<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use DocKeeper\Http\Request;
use DocKeeper\Http\Response;
use DocKeeper\Support\Logger;

/** GET /ping: lightweight, unauthenticated health check. */
final class PingController implements ControllerInterface
{
    public function __construct(private readonly Logger $logger = new Logger())
    {
    }

    public function handle(Request $request): Response
    {
        $this->logger->info('Ping handled');

        return Response::text('pong');
    }
}
