<?php

declare(strict_types=1);

namespace DocKeeper\Repository;

use DocKeeper\Exception\RepositoryException;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Only metadata is stored in PostgreSQL; the binary stays on disk.
 * Every read is scoped by target_dir so records cannot leak across folders.
 */
final class StoredFileRepository
{
    private const COLUMNS = 'id, stored_filename, original_filename, target_dir,
        full_path, file_url, mime_type, extension, file_size,
        to_char(created_at, \'YYYY-MM-DD HH24:MI:SS\') AS created_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Inserts a metadata row and returns the generated id. */
    public function insert(StoredFileRecord $record): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO stored_files
                (stored_filename, original_filename, target_dir, full_path, file_url, mime_type, extension, file_size)
             VALUES
                (:stored_filename, :original_filename, :target_dir, :full_path, :file_url, :mime_type, :extension, :file_size)
             RETURNING id'
        );

        try {
            $this->bind($statement, [
                ':stored_filename'   => $record->storedFilename,
                ':original_filename' => $record->originalFilename,
                ':target_dir'        => $record->targetDir,
                ':full_path'         => $record->fullPath,
                ':file_url'          => $record->fileUrl,
                ':mime_type'         => $record->mimeType,
                ':extension'         => $record->extension,
                ':file_size'         => $record->fileSize,
            ]);
            $statement->execute();

            $id = (int) $statement->fetchColumn();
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
            'SELECT ' . self::COLUMNS . '
              FROM stored_files
             WHERE id = :id
             LIMIT 1',
            [':id' => $id]
        );
    }

    public function findByTargetDirAndId(string $targetDir, int $id): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . '
              FROM stored_files
             WHERE target_dir = :target_dir AND id = :id
             LIMIT 1',
            [':target_dir' => $targetDir, ':id' => $id]
        );
    }

    public function findByTargetDirAndFilename(string $targetDir, string $filename): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . '
              FROM stored_files
             WHERE target_dir = :target_dir AND stored_filename = :stored_filename
             LIMIT 1',
            [':target_dir' => $targetDir, ':stored_filename' => $filename]
        );
    }

    /** Exact lookup used by /v1/delete: filename plus its stored public URL. */
    public function findByStoredFilenameAndFileUrl(string $storedFilename, string $fileUrl): ?StoredFileRecord
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . '
               FROM stored_files
              WHERE stored_filename = :stored_filename AND file_url = :file_url
              LIMIT 1',
            [':stored_filename' => $storedFilename, ':file_url' => $fileUrl]
        );
    }

    /** Deletes one metadata row by id. Returns false when it was already gone. */
    public function deleteById(?int $id): bool
    {
        if ($id === null || $id <= 0) {
            return false;
        }

        try {
            $statement = $this->pdo->prepare('DELETE FROM stored_files WHERE id = :id');
            $statement->bindValue(':id', $id, PDO::PARAM_INT);
            $statement->execute();

            return $statement->rowCount() > 0;
        } catch (Throwable $exception) {
            throw new RepositoryException('Unable to delete file metadata.', $exception);
        }
    }

    /**
     * Bind values with explicit PDO types so PostgreSQL does not have to guess.
     *
     * @param array<string, mixed> $params
     */
    private function bind(PDOStatement $statement, array $params): void
    {
        foreach ($params as $placeholder => $value) {
            $type = match (true) {
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value)  => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };

            $statement->bindValue($placeholder, $value, $type);
        }
    }

    /** @param array<string, mixed> $params */
    private function fetchOne(string $sql, array $params): ?StoredFileRecord
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $this->bind($statement, $params);
            $statement->execute();
            $row = $statement->fetch();

            return $row === false ? null : StoredFileRecord::fromRow($row);
        } catch (Throwable $exception) {
            throw new RepositoryException('Unable to read file metadata.', $exception);
        }
    }
}
