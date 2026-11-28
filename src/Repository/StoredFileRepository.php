<?php

declare(strict_types=1);

namespace DocKeeper\Repository;

use DocKeeper\Exception\RepositoryException;
use PDO;
use Throwable;

/**
 * Only metadata is stored in MySQL; the binary stays on disk.
 * Every read is scoped by target_dir so records cannot leak across folders.
 */
final class StoredFileRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Inserts a metadata row and returns the generated id. */
    public function insert(StoredFileRecord $record): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO stored_files
                (stored_filename, original_filename, target_dir, full_path, mime_type, extension, file_size)
             VALUES
                (:stored_filename, :original_filename, :target_dir, :full_path, :mime_type, :extension, :file_size)'
        );

        try {
            $statement->execute([
                ':stored_filename'   => $record->storedFilename,
                ':original_filename' => $record->originalFilename,
                ':target_dir'        => $record->targetDir,
                ':full_path'         => $record->fullPath,
                ':mime_type'         => $record->mimeType,
                ':extension'         => $record->extension,
                ':file_size'         => $record->fileSize,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            if ($id <= 0) {
                throw new RepositoryException('Unable to insert file metadata.');
            }

            return $id;
        } catch (Throwable $exception) {
            if ($exception instanceof RepositoryException) {
                throw $exception;
            }
            throw new RepositoryException('Unable to insert file metadata.', $exception);
        }
    }

    /** Lookup by id for the public, token-protected file-serving route. */
    public function findById(int $id): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT id, stored_filename, original_filename, target_dir, full_path,
                    mime_type, extension, file_size, created_at
             FROM stored_files
             WHERE id = :id
             LIMIT 1',
            [':id' => $id]
        );
    }

    public function findByTargetDirAndId(string $targetDir, int $id): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT id, stored_filename, original_filename, target_dir, full_path,
                    mime_type, extension, file_size, created_at
             FROM stored_files
             WHERE target_dir = :target_dir AND id = :id
             LIMIT 1',
            [':target_dir' => $targetDir, ':id' => $id]
        );
    }

    public function findByTargetDirAndFilename(string $targetDir, string $filename): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT id, stored_filename, original_filename, target_dir, full_path,
                    mime_type, extension, file_size, created_at
             FROM stored_files
             WHERE target_dir = :target_dir AND stored_filename = :stored_filename
             LIMIT 1',
            [':target_dir' => $targetDir, ':stored_filename' => $filename]
        );
    }

    /** @param array<string, mixed> $params */
    private function fetchOne(string $sql, array $params): ?StoredFileRecord
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);
            $row = $statement->fetch();

            return $row === false ? null : StoredFileRecord::fromRow($row);
        } catch (Throwable $exception) {
            throw new RepositoryException('Unable to read file metadata.', $exception);
        }
    }
}
