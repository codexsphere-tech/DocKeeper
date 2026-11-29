<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use Closure;
use DocKeeper\Config\Config;
use DocKeeper\Exception\ValidationException;
use DocKeeper\Http\Request;
use DocKeeper\Http\Response;
use DocKeeper\Repository\StoredFileRecord;
use DocKeeper\Repository\StoredFileRepository;
use DocKeeper\Security\FileValidator;
use DocKeeper\Security\PathResolver;
use DocKeeper\Support\Logger;
use DocKeeper\Storage\LocalStorage;
use DocKeeper\Storage\UploadedFile;
use DocKeeper\Support\FileUrl;
use Throwable;

/** POST /v1/store: validate, save to disk, then insert metadata into PostgreSQL. */
final class StoreController implements ControllerInterface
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
        // 1. Validate and canonicalize the destination directory.
        $targetDir = $this->paths->normalizeTargetDir($request->input('target_dir'));

        // 2. Require the uploaded file.
        $rawFile = $request->file();
        if ($rawFile === null) {
            throw new ValidationException('Form field "file" is required.');
        }
        $upload = UploadedFile::fromArray($rawFile);

        // 3. Check size, extension and content MIME type.
        $validator = new FileValidator(
            (int) $this->config->get('max_file_size', 2097152),
            (array) $this->config->get('allowed_types', [])
        );
        $validated = $validator->validate($upload);

        $this->logger->info('Storing file', [
            'target_dir' => $targetDir,
            'extension'  => $validated->extension,
            'file_size'  => $validated->size,
        ]);

        // 4. Generate an opaque server-side filename (never trust client names).
        $storedFilename = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $validated->extension;

        // Build the direct URL from this .../public/v1/store request: drop the
        // final /public from the app base, then append /files/<dir>/<filename>.
        // It is saved with the metadata so clients do not need /v1/file.
        $fileUrl = FileUrl::fromRequest($request, $targetDir, $storedFilename);

        // 5. Write the binary to <root_dir>/<target_dir>.
        $fullPath = $this->storage->save($targetDir, $validated->tmpPath, $storedFilename);

        // 6. Record metadata only; clean up the file if PostgreSQL fails.
        $record = new StoredFileRecord(
            storedFilename: $storedFilename,
            originalFilename: $validated->originalName,
            targetDir: $targetDir,
            fullPath: $fullPath,
            mimeType: $validated->mimeType,
            extension: $validated->extension,
            fileSize: $validated->size,
            fileUrl: $fileUrl
        );

        try {
            $repository = new StoredFileRepository(($this->connectionFactory)());
            $id = $repository->insert($record);
        } catch (Throwable $exception) {
            $removed = @unlink($fullPath);
            $this->logger->warn('File metadata insert failed; disk cleanup attempted', [
                'target_dir'        => $targetDir,
                'stored_filename'   => $storedFilename,
                'cleanup_succeeded' => $removed,
            ]);
            throw $exception;
        }

        $this->logger->info('File stored', [
            'id'              => $id,
            'target_dir'      => $targetDir,
            'stored_filename' => $storedFilename,
            'file_size'       => $validated->size,
        ]);

        return Response::success([
            'id'                => $id,
            'target_dir'        => $targetDir,
            'stored_filename'   => $storedFilename,
            'original_filename' => $validated->originalName,
            'mime_type'         => $validated->mimeType,
            'extension'         => $validated->extension,
            'file_size'         => $validated->size,
            'file_url'          => $fileUrl,
        ]);
    }
}
