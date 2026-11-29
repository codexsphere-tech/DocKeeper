<?php

declare(strict_types=1);

namespace DocKeeper\Storage;

use DocKeeper\Exception\StorageException;
use DocKeeper\Exception\ValidationException;
use DocKeeper\Security\PathResolver;

/**
 * All filesystem writes/reads go through this class. Every path is
 * re-checked against the configured root before use.
 */
final class LocalStorage
{
    public function __construct(private readonly PathResolver $paths)
    {
    }

    /** Creates target_dir if needed and moves the upload to its final name. */
    public function save(string $normalizedTargetDir, string $tmpPath, string $storedFilename): string
    {
        $directory = $this->paths->directory($normalizedTargetDir);
        $this->paths->assertInsideRoot($directory);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new StorageException('Unable to create target directory.');
        }

        $destination = $this->paths->filePath($normalizedTargetDir, $storedFilename);
        $this->paths->assertInsideRoot($destination);

        // move_uploaded_file is required for real HTTP uploads; rename keeps
        // the class usable in local CLI tests with temporary files.
        $moved = is_uploaded_file($tmpPath)
            ? @move_uploaded_file($tmpPath, $destination)
            : @rename($tmpPath, $destination);

        if (!$moved) {
            throw new StorageException('Unable to store uploaded file.');
        }

        return $destination;
    }

    public function exists(string $fullPath): bool
    {
        $this->paths->assertInsideRoot($fullPath);

        return is_file($fullPath) && is_readable($fullPath);
    }

    /**
     * Deletes a stored file when present.
     *
     * Returns false when the file was already gone, so callers can stay
     * idempotent. Failures while deleting an existing file are real errors.
     */
    public function delete(string $fullPath): bool
    {
        $this->paths->assertInsideRoot($fullPath);

        if (!is_file($fullPath)) {
            return false;
        }

        if (!@unlink($fullPath)) {
            throw new StorageException('Unable to delete stored file.');
        }

        return true;
    }

    /**
     * Opens a validated file for streaming.
     *
     * @return resource|false Readable binary stream, or false when unavailable.
     */
    public function open(string $fullPath): mixed
    {
        $this->paths->assertInsideRoot($fullPath);

        if (!is_file($fullPath) || !is_readable($fullPath)) {
            return false;
        }

        return @fopen($fullPath, 'rb');
    }

    public function read(string $fullPath): string
    {
        if (!$this->exists($fullPath)) {
            throw new ValidationException('File is missing on disk.');
        }

        $content = @file_get_contents($fullPath);
        if ($content === false) {
            throw new StorageException('Unable to read file.');
        }

        return $content;
    }
}
