<?php

declare(strict_types=1);

namespace DocKeeper\Security;

use DocKeeper\Exception\ConfigurationException;
use DocKeeper\Exception\StorageException;
use DocKeeper\Exception\ValidationException;

/**
 * Turns untrusted target_dir / filename values into safe paths that are
 * always contained by the configured root directory.
 */
final class PathResolver
{
    private readonly string $root;

    public function __construct(string $rootDir)
    {
        $root = trim(str_replace('\\', '/', $rootDir));
        if ($root === '') {
            throw new ConfigurationException('Storage root_dir is not configured.');
        }

        // Resolve relative values (including the legacy "/files") against the
        // project root so uploads never land at the drive root on Windows.
        $this->root = rtrim($this->absolute($root), '/');
    }

    /** Validates target_dir and returns a canonical form such as /invoices/2026. */
    public function normalizeTargetDir(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new ValidationException('Field "target_dir" is required.');
        }

        $value = trim($value);

        // Reject traversal, absolute Windows paths, stream wrappers and NUL bytes.
        if (
            str_contains($value, '..')
            || str_contains($value, "\0")
            || str_contains($value, '\\')
            || str_contains($value, ':')
            || str_contains($value, '://')
            || preg_match('~^[A-Za-z0-9._/-]+$~', $value) !== 1
        ) {
            throw new ValidationException('Invalid target_dir: path traversal is not allowed.');
        }

        // Collapse repeated slashes and reject "." / ".." segments.
        $segments = array_values(array_filter(
            explode('/', $value),
            static fn (string $segment): bool => $segment !== ''
        ));

        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new ValidationException('Invalid target_dir: path traversal is not allowed.');
            }
        }

        if ($segments === []) {
            throw new ValidationException('Invalid target_dir: path traversal is not allowed.');
        }

        return '/' . implode('/', $segments);
    }

    /** Absolute directory for an already normalized target_dir. */
    public function directory(string $normalizedTargetDir): string
    {
        return $this->root . $normalizedTargetDir;
    }

    /** Absolute file path for an already normalized target_dir. */
    public function filePath(string $normalizedTargetDir, mixed $filename): string
    {
        return $this->directory($normalizedTargetDir) . '/' . $this->sanitizeFilename($filename);
    }

    /** Filenames may never contain path separators or traversal sequences. */
    public function sanitizeFilename(mixed $value): string
    {
        if (
            !is_string($value)
            || $value === ''
            || str_contains($value, '..')
            || str_contains($value, "\0")
            || preg_match('~[/\\\\:]~', $value) === 1
        ) {
            throw new ValidationException('Invalid filename.');
        }

        return basename($value);
    }

    /**
     * Parses a stored file URL into a safe target directory and filename.
     *
     * Example: https://host/files/niti/profile/20261129_144433_abcd.jpeg
     * returns ['target_dir' => '/niti/profile', 'stored_filename' => '...'].
     *
     * @return array{target_dir: string, stored_filename: string}
     */
    public function parseStoredFileUrl(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            throw new ValidationException('Field "file_url" is required.');
        }

        $parts = parse_url(trim($value));
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || ($parts['host'] ?? '') === ''
            || !in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new ValidationException('Invalid file_url.');
        }

        // Decode before validating so %2e%2e/ cannot hide path traversal.
        $path = rawurldecode((string) ($parts['path'] ?? ''));
        $path = str_replace('\\', '/', $path);

        $marker = '/files/';
        $position = strpos($path, $marker);
        if ($position === false) {
            throw new ValidationException('Invalid file_url: expected a /files/ path.');
        }

        $relative = rtrim(substr($path, $position + strlen($marker)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            throw new ValidationException('Invalid file_url: path traversal is not allowed.');
        }

        $slash = strrpos($relative, '/');
        if ($slash === false || $slash === 0) {
            throw new ValidationException('Invalid file_url: expected /files/<dir>/<filename>.');
        }

        $targetDir = $this->normalizeTargetDir(substr($relative, 0, $slash));
        $storedFilename = $this->sanitizeFilename(substr($relative, $slash + 1));

        return [
            'target_dir'      => $targetDir,
            'stored_filename' => $storedFilename,
        ];
    }

    /** Final defence: verify a resolved path is inside the storage root. */
    public function assertInsideRoot(string $path): void
    {
        $root = $this->canonical($this->root);
        $realRoot = realpath($this->root);
        if ($realRoot !== false) {
            $root = $this->canonical($realRoot);
        }

        $real = realpath($path);
        $candidate = $this->canonical($this->absolute($real !== false ? $real : $path));

        if (PHP_OS_FAMILY === 'Windows') {
            $root = strtolower($root);
            $candidate = strtolower($candidate);
        }

        $prefix = $root === '/' ? '/' : $root . '/';
        if ($candidate !== $root && !str_starts_with($candidate, $prefix)) {
            throw new StorageException('Resolved path escapes the storage root.');
        }
    }

    /**
     * Return an absolute filesystem path. Relative values are anchored to the
     * project root, not the current working directory or drive root.
     */
    private function absolute(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return $this->projectRoot();
        }

        if ($this->isAbsolute($path)) {
            return $path;
        }

        $relative = ltrim($path, '/');
        $relative = preg_replace('~^\./~', '', $relative) ?? $relative;

        return rtrim($this->projectRoot(), '/') . '/' . $relative;
    }

    private function isAbsolute(string $path): bool
    {
        // Windows drive path (C:/...) or UNC share (//host/share).
        if (preg_match('~^[A-Za-z]:/~', $path) === 1 || str_starts_with($path, '//')) {
            return true;
        }

        // A bare leading slash is drive-relative on Windows, so treat it as
        // project-relative there. On Unix it is a normal absolute path.
        return PHP_OS_FAMILY !== 'Windows' && str_starts_with($path, '/');
    }

    private function projectRoot(): string
    {
        return str_replace('\\', '/', dirname(__DIR__, 2));
    }

    private function canonical(string $path): string
    {
        $normalized = rtrim(str_replace('\\', '/', $path), '/');

        return $normalized === '' ? '/' : $normalized;
    }
}
