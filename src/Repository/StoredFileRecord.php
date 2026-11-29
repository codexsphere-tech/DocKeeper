<?php

declare(strict_types=1);

namespace DocKeeper\Repository;

/** Read/write DTO for one row of stored_files (metadata only). */
final class StoredFileRecord
{
    public function __construct(
        public readonly string $storedFilename,
        public readonly string $originalFilename,
        public readonly string $targetDir,
        public readonly string $fullPath,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly int $fileSize,
        public readonly ?int $id = null,
        public readonly ?string $createdAt = null,
        public readonly ?string $fileUrl = null
    ) {
    }

    /** @param array<string, mixed> $row PDO row from PostgreSQL. */
    public static function fromRow(array $row): self
    {
        return new self(
            storedFilename: (string) $row['stored_filename'],
            originalFilename: (string) $row['original_filename'],
            targetDir: (string) $row['target_dir'],
            fullPath: (string) $row['full_path'],
            mimeType: (string) $row['mime_type'],
            extension: (string) $row['extension'],
            fileSize: (int) $row['file_size'],
            id: isset($row['id']) ? (int) $row['id'] : null,
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null,
            fileUrl: isset($row['file_url']) ? (string) $row['file_url'] : null
        );
    }
}
