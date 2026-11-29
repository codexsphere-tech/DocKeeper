<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use Closure;
use DocKeeper\Config\Config;
use DocKeeper\Exception\ValidationException;
use DocKeeper\Http\Request;
use DocKeeper\Http\Response;
use DocKeeper\Repository\StoredFileRepository;
use DocKeeper\Security\PathResolver;
use DocKeeper\Support\DownloadToken;
use DocKeeper\Support\FileUrl;
use DocKeeper\Support\Logger;
use DocKeeper\Storage\LocalStorage;

/** POST /v1/fetch: find metadata by file_id or filename and return the file. */
final class FetchController implements ControllerInterface
{
    /**
     * @param Closure(): \PDO $connectionFactory Lazy DB connection (auth runs first).
     * @param Logger          $logger            Shared application logger.
     */
    public function __construct(
        private readonly Config $config,
        private readonly PathResolver $paths,
        private readonly LocalStorage $storage,
        private readonly Closure $connectionFactory,
        private readonly Logger $logger = new Logger()
    ) {
    }

    public function handle(Request $request): Response
    {
        // 1. Validate and canonicalize the directory (scoped DB lookup).
        $targetDir = $this->paths->normalizeTargetDir($request->input('target_dir'));

        // 2. Resolve either file_id or filename; file_id wins when both are sent.
        $fileId = $request->input('file_id');
        $filename = $request->input('filename');

        $id = null;
        $safeFilename = null;

        // Validate the lookup key before touching the database.
        if ($fileId !== null && $fileId !== '') {
            if (!is_int($fileId) && !(is_string($fileId) && ctype_digit($fileId))) {
                throw new ValidationException('file_id must be a positive integer.');
            }
            $id = (int) $fileId;
            if ($id <= 0) {
                throw new ValidationException('file_id must be a positive integer.');
            }
        } elseif (is_string($filename) && trim($filename) !== '') {
            $safeFilename = $this->paths->sanitizeFilename(trim($filename));
        } else {
            throw new ValidationException('Provide either file_id or filename.');
        }

        $logContext = [
            'target_dir'  => $targetDir,
            'lookup_type' => $id !== null ? 'file_id' : 'filename',
        ];
        if ($id !== null) {
            $logContext['file_id'] = $id;
        }
        $this->logger->info('Fetching file', $logContext);

        $repository = new StoredFileRepository(($this->connectionFactory)());
        $record = $id !== null
            ? $repository->findByTargetDirAndId($targetDir, $id)
            : $repository->findByTargetDirAndFilename($targetDir, (string) $safeFilename);

        // 3. Metadata must exist for this exact target_dir.
        if ($record === null) {
            throw new ValidationException('File record not found in database for the given target_dir.');
        }

        // 4. The database and disk can drift: verify the file is still there.
        if (!$this->storage->exists($record->fullPath)) {
            throw new ValidationException('File is missing on disk.');
        }

        $this->logger->info('File fetched', [
            'id'              => $record->id,
            'target_dir'      => $record->targetDir,
            'stored_filename' => $record->storedFilename,
            'file_size'       => $record->fileSize,
        ]);

        // 5. Rebuild the direct URL from this .../public/v1/fetch request so it
        //    follows the current host/subfolder. The store-time value remains
        //    persisted in PostgreSQL for reference.
        $fileUrl = FileUrl::fromRequest($request, $record->targetDir, $record->storedFilename);

        // 6. Return metadata plus both the direct URL and the stored file path.
        $tokens = new DownloadToken((string) $this->config->get('api_secret_key', ''));
        $query = http_build_query(
            ['id' => $record->id, 'token' => $tokens->generate($record)],
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        return Response::success([
            'id'                => $record->id,
            'target_dir'        => $record->targetDir,
            'stored_filename'   => $record->storedFilename,
            'original_filename' => $record->originalFilename,
            'mime_type'         => $record->mimeType,
            'extension'         => $record->extension,
            'file_size'         => $record->fileSize,
            'created_at'        => $record->createdAt,
            'file_url'          => $fileUrl,
            'file_path'         => $record->fullPath,
            'access_url'        => $request->url('/v1/file') . '?' . $query,
        ]);
    }
}
