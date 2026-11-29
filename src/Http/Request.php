<?php

declare(strict_types=1);

namespace DocKeeper\Http;

/**
 * Normalizes the incoming request: path, method, query, body (JSON or form),
 * the optional uploaded file, and the values needed to build absolute URLs.
 */
final class Request
{
    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $file Raw $_FILES['file'] entry
     */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $body,
        public readonly ?array $file,
        public readonly bool $isJson,
        public readonly array $query = [],
        public readonly string $basePath = '',
        public readonly string $scheme = 'http',
        public readonly string $host = 'localhost'
    ) {
    }

    /** Builds a Request from PHP superglobals and php://input. */
    public static function create(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // Remove any subdirectory prefix when running without a document root.
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $directory = $script !== '' ? str_replace('\\', '/', dirname($script)) : '';
        $base = $directory !== '' && $directory !== '.' && $directory !== '/' ? rtrim($directory, '/') : '';
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }

        // Some servers (including PHP's built-in server) leave the script name
        // in PATH_INFO. Strip it so /public/index.php/ping is still /ping.
        if ($script !== '' && ($path === $script || str_starts_with($path, $script . '/'))) {
            $path = substr($path, strlen($script));
        }
        $scriptFile = '/' . basename($script);
        if ($script !== '' && $scriptFile !== '/' && ($path === $scriptFile || str_starts_with($path, $scriptFile . '/'))) {
            $path = substr($path, strlen($scriptFile));
        }

        $path = '/' . trim($path, '/');

        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $isJson = str_contains($contentType, 'application/json');

        $body = [];
        $file = null;

        if ($isJson) {
            // JSON requests cannot carry binary uploads; fields only.
            $raw = file_get_contents('php://input');
            if ($raw !== false && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                // Malformed JSON yields an empty body: authentication still
                // runs first, so an unauthenticated caller always gets 401.
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $body = $decoded;
                }
            }
        } else {
            // multipart/form-data or application/x-www-form-urlencoded.
            // PHP only populates $_POST for POST, so parse the raw body for
            // DELETE/PUT/PATCH clients that send form fields.
            $body = $_POST;
            if (
                $method !== 'POST'
                && str_contains($contentType, 'application/x-www-form-urlencoded')
            ) {
                $raw = file_get_contents('php://input');
                if ($raw !== false && $raw !== '') {
                    parse_str($raw, $parsed);
                    $body = is_array($parsed) ? $parsed : [];
                }
            }
            if (isset($_FILES['file']) && is_array($_FILES['file'])) {
                $file = $_FILES['file'];
            }
        }

        $query = isset($_GET) && is_array($_GET) ? $_GET : [];

        return new self(
            $method,
            $path,
            $body,
            $file,
            $isJson,
            $query,
            $base,
            self::detectScheme(),
            self::detectHost()
        );
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->body) ? $this->body[$key] : $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
    }

    /** Request header value, or null when absent. */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $_SERVER[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /** Raw $_FILES['file'] entry, or null when no file was sent. */
    public function file(): ?array
    {
        return $this->file;
    }

    /**
     * Absolute URL for an app-relative path. Includes the subfolder base when
     * the app is not the document root, so links work on shared hosting.
     */
    public function url(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        if ($this->basePath !== '' && $this->basePath !== '/') {
            $path = rtrim($this->basePath, '/') . $path;
        }

        return $this->scheme . '://' . $this->host . $path;
    }

    private static function detectScheme(): string
    {
        $forwarded = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        $first = trim(explode(',', $forwarded)[0]);
        if ($first === 'https' || $first === 'http') {
            return $first;
        }

        $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));

        return $https !== '' && $https !== 'off' ? 'https' : 'http';
    }

    private static function detectHost(): string
    {
        $candidates = [
            (string) ($_SERVER['HTTP_HOST'] ?? ''),
            (string) ($_SERVER['SERVER_NAME'] ?? ''),
            'localhost',
        ];

        foreach ($candidates as $host) {
            $host = trim($host);
            if ($host === '') {
                continue;
            }

            // Accept DNS names / IPv4 with an optional port, or bracketed IPv6.
            $validDns = preg_match('~^[A-Za-z0-9.-]+(?::\d{1,5})?$~', $host) === 1;
            $validIpv6 = preg_match('~^\[[0-9A-Fa-f:]+\](?::\d{1,5})?$~', $host) === 1;
            if ($validDns || $validIpv6) {
                return $host;
            }
        }

        return 'localhost';
    }
}
