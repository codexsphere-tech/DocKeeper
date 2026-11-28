<?php

declare(strict_types=1);

namespace DocKeeper\Http;

/**
 * Small response helper. JSON endpoints use a common envelope; text() supports
 * simple non-JSON responses such as the health check.
 */
final class Response implements ResponseInterface
{
    /**
     * @param array<string, mixed> $payload JSON payload (unused when $body is set)
     * @param string|null          $body    Raw response body for non-JSON responses
     */
    public function __construct(
        public readonly int $status,
        public readonly array $payload = [],
        public readonly ?string $body = null,
        public readonly string $contentType = 'application/json; charset=utf-8'
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function success(array $data, int $status = 200): self
    {
        return new self($status, ['status' => 'success', 'data' => $data]);
    }

    public static function error(string $message, int $status): self
    {
        return new self($status, ['status' => 'error', 'message' => $message]);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($status, [], $text, 'text/plain; charset=utf-8');
    }

    /** Emits the status line, configured content type, and body. */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: ' . $this->contentType);
        }

        if ($this->body !== null) {
            echo $this->body;

            return;
        }

        $json = json_encode(
            $this->payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        echo $json === false
            ? '{"status":"error","message":"Internal server error."}'
            : $json;
    }
}
