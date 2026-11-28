<?php

declare(strict_types=1);

namespace DocKeeper\Storage;

/** Result of a successful UploadedFile validation. */
final class ValidatedUpload
{
    public function __construct(
        public readonly string $tmpPath,
        public readonly string $originalName,
        public readonly string $extension,
        public readonly string $mimeType,
        public readonly int $size
    ) {
    }
}
