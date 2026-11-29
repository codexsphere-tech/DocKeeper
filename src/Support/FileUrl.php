<?php

declare(strict_types=1);

namespace DocKeeper\Support;

use DocKeeper\Exception\ConfigurationException;
use DocKeeper\Http\Request;

/** Builds the direct browser URL for a stored file. */
final class FileUrl
{
    /**
     * Derives the URL from the incoming API request.
     *
     * Example: http://localhost/dockeeper-git/DocKeeper/public/v1/fetch
     * Request::basePath is /dockeeper-git/DocKeeper/public. Removing the final
     * /public leaves /dockeeper-git/DocKeeper, so the file URL becomes
     * http://localhost/dockeeper-git/DocKeeper/files/<dir>/<filename>.
     */
    public static function fromRequest(Request $request, string $targetDir, string $storedFilename): string
    {
        $basePath = rtrim(str_replace('\\', '/', $request->basePath), '/');

        // The API lives under .../public, but files are served by its parent.
        $basePath = preg_replace('~/public$~', '', $basePath) ?? $basePath;

        // scheme + host may include a port; then comes the path before /public.
        $base = $request->scheme . '://' . $request->host . $basePath;

        return self::build($base, $targetDir, $storedFilename);
    }

    /**
     * Produces <base-before-public>/files/<dir>/<filename>.
     * $base may be empty when the API is served from the document root.
     */
    public static function build(string $base, string $targetDir, string $storedFilename): string
    {
        $directory = '/' . trim(str_replace('\\', '/', $targetDir), '/');
        $filename = trim($storedFilename, '/');
        if ($filename === '') {
            throw new ConfigurationException('Stored filename is required to build a file URL.');
        }

        return rtrim(str_replace('\\', '/', trim($base)), '/') . '/files' . $directory . '/' . $filename;
    }
}
