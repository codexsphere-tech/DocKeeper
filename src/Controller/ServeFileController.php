<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use Closure;
use DocKeeper\Config\Config;
use DocKeeper\Exception\UnauthorizedException;
use DocKeeper\Exception\ValidationException;
use DocKeeper\Http\FileResponse;
use DocKeeper\Http\Request;
use DocKeeper\Http\ResponseInterface;
use DocKeeper\Repository\StoredFileRepository;
use DocKeeper\Security\PathResolver;
use DocKeeper\Storage\LocalStorage;
use DocKeeper\Support\DownloadToken;
use DocKeeper\Support\Logger;

/** GET /v1/file: streams a stored file using an id plus token or secret_key. */
final class ServeFileController implements ControllerInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly PathResolver $paths,
        private readonly LocalStorage $storage,
        private readonly Closure $connectionFactory,
        private readonly Logger $logger = new Logger()
    ) {
    }

    public function handle(Request $request): ResponseInterface
    {
        $rawId = $request->query('id', $request->input('id'));
        if (is_string($rawId)) {
            $rawId = trim($rawId);
        }
        if (!is_int($rawId) && !(is_string($rawId) && ctype_digit($rawId))) {
            throw new ValidationException('Query parameter "id" must be a positive integer.');
        }

        $id = (int) $rawId;
        if ($id <= 0) {
            throw new ValidationException('Query parameter "id" must be a positive integer.');
        }

        $repository = new StoredFileRepository(($this->connectionFactory)());
        $record = $repository->findById($id);
        if ($record === null) {
            throw new ValidationException('File record not found.');
        }

        $tokens = new DownloadToken((string) $this->config->get('api_secret_key', ''));
        if (!$tokens->isValid($record, $request->query('token')) && !$this->hasValidSecret($request)) {
            throw new UnauthorizedException('Unauthorized: valid access token or secret_key required.');
        }

        // Keep the same containment check used by every other filesystem path.
        $this->paths->assertInsideRoot($record->fullPath);

        $stream = $this->storage->open($record->fullPath);
        if ($stream === false) {
            throw new ValidationException('File is missing on disk.');
        }

        $size = @filesize($record->fullPath);
        if ($size === false || $size < 0) {
            $size = $record->fileSize;
        }

        $forceDownload = filter_var($request->query('download', false), FILTER_VALIDATE_BOOLEAN);

        $this->logger->info('Serving file', [
            'id'              => $record->id,
            'target_dir'      => $record->targetDir,
            'stored_filename' => $record->storedFilename,
            'bytes'           => $size,
            'download'        => $forceDownload,
        ]);

        return new FileResponse(
            $stream,
            $record->mimeType,
            $size,
            $record->originalFilename,
            $forceDownload
        );
    }

    /** Accept either the shared secret as a query field or a Bearer header. */
    private function hasValidSecret(Request $request): bool
    {
        $provided = $request->query('secret_key');

        if (!is_string($provided) || $provided === '') {
            $authorization = $request->header('Authorization');
            if (
                $authorization !== null
                && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches) === 1
            ) {
                $provided = trim($matches[1]);
            }
        }

        $expected = (string) $this->config->get('api_secret_key', '');

        return is_string($provided)
            && $provided !== ''
            && $expected !== ''
            && hash_equals($expected, $provided);
    }
}
