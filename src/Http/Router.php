<?php

declare(strict_types=1);

namespace DocKeeper\Http;

use DocKeeper\Controller\ControllerInterface;

/**
 * Maps paths to controllers by HTTP method.
 * POST routes are the default; GET and DELETE are explicit route maps.
 */
final class Router
{
    /** @param array<string, ControllerInterface> $routes       POST routes */
    /** @param array<string, ControllerInterface> $getRoutes    GET routes */
    /** @param array<string, ControllerInterface> $deleteRoutes DELETE routes */
    public function __construct(
        private readonly array $routes,
        private readonly array $getRoutes = [],
        private readonly array $deleteRoutes = []
    ) {
    }

    public function dispatch(Request $request): ResponseInterface
    {
        $controllers = [
            'GET'    => $this->getRoutes[$request->path] ?? null,
            'POST'   => $this->routes[$request->path] ?? null,
            'DELETE' => $this->deleteRoutes[$request->path] ?? null,
        ];

        // Exact method match wins.
        $controller = $controllers[$request->method] ?? null;
        if ($controller !== null) {
            return $controller->handle($request);
        }

        // Wrong method on a known path: advertise what that path actually allows.
        $allowed = [];
        foreach ($controllers as $method => $configured) {
            if ($configured !== null) {
                $allowed[] = $method;
            }
        }
        if ($allowed !== []) {
            return Response::error($this->allowedMessage($allowed), 405);
        }

        // Preserve the existing behaviour for unknown paths.
        if ($request->method !== 'POST') {
            return Response::error('Only POST requests are allowed.', 405);
        }

        return Response::error('Endpoint not found.', 404);
    }

    /** @param list<string> $allowed */
    private function allowedMessage(array $allowed): string
    {
        if (count($allowed) === 1) {
            return 'Only ' . $allowed[0] . ' requests are allowed.';
        }

        $last = array_pop($allowed);

        return 'Only ' . implode(', ', $allowed) . ' or ' . $last . ' requests are allowed.';
    }
}
