<?php

declare(strict_types=1);

namespace DocKeeper\Http;

/**
 * Streams a previously opened file without loading it into memory.
 *
 * The caller is responsible for validating the path before constructing this
 * response; no filesystem path is ever sent to the client.
 */
final class FileResponse implements ResponseInterface
{
    private const CHUNK_SIZE = 8192;

    /** @param resource $stream Readable binary stream positioned at byte 0. */
    public function __construct(
        private readonly mixed $stream,
        private readonly string $mimeType,
        private readonly int $size,
        private readonly string $filename,
        private readonly bool $forceDownload = false
    ) {
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: ' . $this->safeHeader($this->mimeType));
            header('Content-Length: ' . $this->size);
            header('Content-Disposition: ' . $this->disposition());
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=0');
        }

        while (!feof($this->stream)) {
            $chunk = fread($this->stream, self::CHUNK_SIZE);
            if ($chunk === false) {
                break;
            }

            echo $chunk;
            @flush();
        }

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    private function disposition(): string
    {
        $raw = str_replace(["\r", "\n", "\0"], '', $this->filename);
        $name = basename(str_replace('\\', '/', $raw));
        $name = str_replace(['"', ';'], '', $name);
        if ($name === '') {
            $name = 'download';
        }

        $type = $this->forceDownload ? 'attachment' : 'inline';

        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $type,
            $name,
            rawurlencode($name)
        );
    }

    private function safeHeader(string $value): string
    {
        return str_replace(["\r", "\n", "\0"], '', $value);
    }
}
