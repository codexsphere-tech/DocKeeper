<?php

declare(strict_types=1);

namespace DocKeeper\Http;

use DocKeeper\Controller\ControllerInterface;

/**
 * Maps paths to controllers. POST routes are the default; GET routes are used
 * for browser-accessible resources such as /v1/file.
 */
final class Router
{
    /** @param array<string, ControllerInterface> $routes   POST routes */
    /** @param array<string, ControllerInterface> $getRoutes GET routes */
    public function __construct(
        private readonly array $routes,
        private readonly array $getRoutes = []
    ) {
    }

    public function dispatch(Request $request): ResponseInterface
    {
        $getController = $this->getRoutes[$request->path] ?? null;
        $postController = $this->routes[$request->path] ?? null;

        if ($getController !== null && $request->method === 'GET') {
            return $getController->handle($request);
        }

        if ($postController !== null && $request->method === 'POST') {
            return $postController->handle($request);
        }

        if ($getController !== null) {
            return Response::error('Only GET requests are allowed.', 405);
        }

        if ($request->method !== 'POST') {
            return Response::error('Only POST requests are allowed.', 405);
        }

        return Response::error('Endpoint not found.', 404);
    }
}
