<?php

declare(strict_types=1);

namespace DocKeeper\Support;

/**
 * Minimal append-only logger for application events.
 *
 * Context keys that look like credentials are redacted before anything is
 * written, so secrets and passwords never reach logs/dockeeper.log.
 */
final class Logger
{
    private const REDACTED = '[REDACTED]';

    private readonly string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? dirname(__DIR__, 2) . '/logs/dockeeper.log';
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        $this->write(strtoupper($level), $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    /** Alias matching the documented WARN level. */
    public function warning(string $message, array $context = []): void
    {
        $this->warn($message, $context);
    }

    public function warn(string $message, array $context = []): void
    {
        $this->write('WARN', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $line = sprintf(
            '[%s] %s %s%s' . PHP_EOL,
            date('Y-m-d H:i:s'),
            $level,
            $this->redactMessage($message),
            $this->formatContext($context)
        );

        // Logging must never break a request, even if the log is unwritable.
        @file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string, mixed> $context */
    private function formatContext(array $context): string
    {
        if ($context === []) {
            return '';
        }

        $json = json_encode(
            $this->redact($context),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return $json === false
            ? ' {"context":"' . self::REDACTED . '"}'
            : ' ' . $json;
    }

    /** @param array<mixed> $values @return array<mixed> */
    private function redact(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            $clean[$key] = $this->isSensitiveKey((string) $key)
                ? self::REDACTED
                : $this->redactValue($value);
        }

        return $clean;
    }

    private function redactValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return $this->redact($value);
        }

        if (is_object($value)) {
            return '[' . $value::class . ']';
        }

        if (is_resource($value)) {
            return '[resource]';
        }

        return is_string($value) ? $this->redactMessage($value) : $value;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]/', '', $key));
        if ($normalized === '') {
            return false;
        }

        foreach ([
            'password', 'passwd', 'secret', 'token', 'authorization',
            'apikey', 'credential', 'cookie', 'sessionid', 'privatekey',
        ] as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** Remove credential-like assignments from free-form messages too. */
    private function redactMessage(string $message): string
    {
        $patterns = [
            '/\b(secret[_-]?key|password|passwd|pwd|api[_-]?key|access[_-]?token|refresh[_-]?token|token|authorization)\s*[=:]\s*("[^"]*"|Bearer\s+[A-Za-z0-9._~+\/-]+=*|[^\s,;}]+)/i'
                => '$1=' . self::REDACTED,
            '/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i'
                => 'Bearer ' . self::REDACTED,
        ];

        foreach ($patterns as $pattern => $replacement) {
            $message = preg_replace($pattern, $replacement, $message) ?? $message;
        }

        return $message;
    }
}
