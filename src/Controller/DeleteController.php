<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use Closure;
use DocKeeper\Config\Config;
use DocKeeper\Http\Request;
use DocKeeper\Http\Response;
use DocKeeper\Repository\StoredFileRepository;
use DocKeeper\Security\Authenticator;
use DocKeeper\Security\PathResolver;
use DocKeeper\Storage\LocalStorage;
use DocKeeper\Support\Logger;

/** DELETE /v1/delete: remove a stored file by its public file_url. */
final class DeleteController implements ControllerInterface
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
        // 1. Authenticate first. secret_key is checked against config/app.php,
        //    never in PostgreSQL. The entry point also does this, but keeping it
        //    here makes the controller safe if it is mounted somewhere else.
        (new Authenticator((string) $this->config->get('api_secret_key', '')))->authenticate($request);

        // 2. Parse file_url into a safe target dir + basename. The Security
        //    layer rejects bad schemes, encoded traversal and unsafe filenames.
        $rawFileUrl = $request->input('file_url');
        $fileUrl = is_string($rawFileUrl) ? trim($rawFileUrl) : '';
        $parts = $this->paths->parseStoredFileUrl($fileUrl);
        $targetDir = $parts['target_dir'];
        $storedFilename = $parts['stored_filename'];

        // 3. Build the disk path from the URL-derived values (not raw client
        //    input) and verify it still resolves inside the configured root.
        $fullPath = $this->paths->filePath($targetDir, $storedFilename);
        $this->paths->assertInsideRoot($fullPath);

        $repository = new StoredFileRepository(($this->connectionFactory)());
        $record = $repository->findByStoredFilenameAndFileUrl($storedFilename, $fileUrl);

        // 4. Idempotent no-op: unknown URL means there is nothing to delete.
        //    The target dir check also avoids deleting a same-named file from
        //    another folder.
        if ($record === null || $record->targetDir !== $targetDir) {
            return Response::success([
                'file_url'              => $fileUrl,
                'stored_filename'       => $storedFilename,
                'target_dir'            => $targetDir,
                'deleted'               => false,
                'deleted_on_disk'       => false,
                'deleted_from_database' => false,
                'message'               => 'No matching file found; nothing to delete.',
            ]);
        }

        // 5. Remove the binary first so the direct URL stops working, then
        //    remove the metadata row. A file that is already gone is fine.
        $deletedOnDisk = $this->storage->delete($fullPath);
        $deletedFromDatabase = $repository->deleteById($record->id);

        $this->logger->info('File deleted', [
            'id'                    => $record->id,
            'target_dir'            => $targetDir,
            'stored_filename'       => $storedFilename,
            'deleted_on_disk'       => $deletedOnDisk,
            'deleted_from_database' => $deletedFromDatabase,
        ]);

        return Response::success([
            'id'                    => $record->id,
            'file_url'              => $fileUrl,
            'stored_filename'       => $storedFilename,
            'target_dir'            => $targetDir,
            'deleted'               => true,
            'deleted_on_disk'       => $deletedOnDisk,
            'deleted_from_database' => $deletedFromDatabase,
            'message'               => 'File deleted.',
        ]);
    }
}
