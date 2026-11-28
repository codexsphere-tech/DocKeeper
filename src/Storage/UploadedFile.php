<?php

declare(strict_types=1);

namespace DocKeeper\Storage;

use const UPLOAD_ERR_NO_FILE;

/** Typed wrapper around a single $_FILES['file'] entry. */
final class UploadedFile
{
    public function __construct(
        public readonly string $tmpPath,
        public readonly string $originalName,
        public readonly int $size,
        public readonly int $error,
        public readonly string $clientMime
    ) {
    }

    /** @param array<string, mixed> $file */
    public static function fromArray(array $file): self
    {
        return new self(
            tmpPath: (string) ($file['tmp_name'] ?? ''),
            originalName: (string) ($file['name'] ?? ''),
            size: (int) ($file['size'] ?? 0),
            error: (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
            clientMime: (string) ($file['type'] ?? '')
        );
    }
}
