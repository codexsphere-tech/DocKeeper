<?php

declare(strict_types=1);

use DocKeeper\Config\Config;
use DocKeeper\Config\DatabaseConnection;
use DocKeeper\Controller\DeleteController;
use DocKeeper\Controller\FetchController;
use DocKeeper\Controller\PingController;
use DocKeeper\Controller\ServeFileController;
use DocKeeper\Controller\StoreController;
use DocKeeper\Http\ErrorHandler;
use DocKeeper\Http\Request;
use DocKeeper\Http\Response;
use DocKeeper\Http\Router;
use DocKeeper\Security\Authenticator;
use DocKeeper\Security\PathResolver;
use DocKeeper\Support\Logger;
use DocKeeper\Storage\LocalStorage;

// PSR-4 autoloading via Composer, with a tiny fallback for installations
// that only copy this directory and do not run "composer install".
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'DocKeeper\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });
}

$logger = new Logger();

try {
    $request = Request::create();
    $logger->info('Request received', [
        'method' => $request->method,
        'path'   => $request->path,
    ]);

    // The health check is intentionally public and needs no config or database.
    if ($request->path === '/ping') {
        $response = (new PingController($logger))->handle($request);
    } else {
        $config = new Config();

        // /v1/file authenticates per file with a signed token or secret_key.
        if ($request->path !== '/v1/file') {
            // 1. Authenticate before routing or any DB work.
            (new Authenticator($config->get('api_secret_key')))->authenticate($request);
            $logger->info('Request authenticated', ['path' => $request->path]);
        }

        // 2. Wire up the layers. The PDO connection is lazy so auth failures never
        //    touch PostgreSQL (and return a clean 401 even if the DB is unavailable).
        $paths = new PathResolver($config->get('root_dir'));
        $storage = new LocalStorage($paths);
        $connectionFactory = static fn (): PDO => DatabaseConnection::fromConfig($config);

        $router = new Router(
            [
                '/v1/store' => new StoreController($config, $paths, $storage, $connectionFactory, $logger),
                '/v1/fetch' => new FetchController($config, $paths, $storage, $connectionFactory, $logger),
            ],
            [
                '/v1/file' => new ServeFileController($config, $paths, $storage, $connectionFactory, $logger),
            ],
            [
                '/v1/delete' => new DeleteController($config, $paths, $storage, $connectionFactory, $logger),
            ]
        );

        $response = $router->dispatch($request);
    }
} catch (Throwable $exception) {
    // 3. All failures are rendered as the documented JSON error envelope and logged.
    $response = ErrorHandler::toResponse($exception, $logger);
}

$response->send();
