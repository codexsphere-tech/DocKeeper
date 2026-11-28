<?php

declare(strict_types=1);

namespace DocKeeper\Support;

use DocKeeper\Repository\StoredFileRecord;

/**
 * Creates a capability token for a stored file without exposing the shared
 * secret in URLs. The token is tied to the record and becomes invalid if the
 * server secret changes.
 */
final class DownloadToken
{
    public function __construct(private readonly string $secret)
    {
    }

    public function generate(StoredFileRecord $record): string
    {
        return hash_hmac('sha256', $this->payload($record), $this->secret);
    }

    public function isValid(StoredFileRecord $record, mixed $token): bool
    {
        return is_string($token) && hash_equals($this->generate($record), $token);
    }

    private function payload(StoredFileRecord $record): string
    {
        return implode('|', [
            (string) $record->id,
            $record->targetDir,
            $record->storedFilename,
        ]);
    }
}
