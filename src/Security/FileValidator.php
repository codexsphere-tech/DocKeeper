<?php

declare(strict_types=1);

namespace DocKeeper\Security;

use DocKeeper\Exception\ValidationException;
use DocKeeper\Storage\UploadedFile;
use DocKeeper\Storage\ValidatedUpload;
use finfo;
use const FILEINFO_MIME_TYPE;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

/**
 * Enforces the 2 MB limit and validates BOTH the extension and the MIME type
 * detected from the actual file content (never the client-provided type).
 */
final class FileValidator
{
    /** @param array<string, list<string>> $allowedTypes Extension => allowed MIME types. */
    public function __construct(
        private readonly int $maxFileSize,
        private readonly array $allowedTypes
    ) {
    }

    public function validate(UploadedFile $file): ValidatedUpload
    {
        if ($file->error === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException('Form field "file" is required.');
        }

        if ($file->error !== UPLOAD_ERR_OK || !is_file($file->tmpPath) || !is_readable($file->tmpPath)) {
            throw new ValidationException('File upload failed.');
        }

        if ($file->size <= 0 || $file->size > $this->maxFileSize) {
            throw new ValidationException('File size must be greater than 0 and at most 2 MB.');
        }

        // Double-check the real size on disk, not only the uploaded value.
        $actualSize = filesize($file->tmpPath);
        if ($actualSize === false || $actualSize <= 0 || $actualSize > $this->maxFileSize) {
            throw new ValidationException('File size must be greater than 0 and at most 2 MB.');
        }

        $originalName = basename(str_replace('\\', '/', $file->originalName));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension === '' || !isset($this->allowedTypes[$extension])) {
            throw new ValidationException('Unsupported file type. Allowed: image, pdf, docx, pptx, word (doc), txt, zip.');
        }

        $mimeType = $this->detectMimeType($file->tmpPath);
        if (!in_array($mimeType, $this->allowedTypes[$extension], true)) {
            throw new ValidationException(sprintf(
                'File content MIME type (%s) does not match .%s extension.',
                $mimeType,
                $extension
            ));
        }

        return new ValidatedUpload(
            tmpPath: $file->tmpPath,
            originalName: $originalName,
            extension: $extension,
            mimeType: $mimeType,
            size: $actualSize
        );
    }

    /** Detects the MIME type from file content, ignoring the client's value. */
    private function detectMimeType(string $tmpPath): string
    {
        $detected = null;

        if (class_exists(finfo::class)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($tmpPath);
        }

        if ($detected === false || $detected === null || $detected === '') {
            $detected = function_exists('mime_content_type') ? mime_content_type($tmpPath) : false;
        }

        if ($detected === false || $detected === null || $detected === '') {
            throw new ValidationException('Unable to determine file content type.');
        }

        // FILEINFO_MIME_TYPE may append "; charset=..."; compare the base type.
        return strtolower(trim(explode(';', $detected)[0]));
    }
}
