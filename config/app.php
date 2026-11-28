<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Everything that is server-side only (secret key, storage root, database
 * credentials) lives here. Nothing in this file is ever served to clients.
 * Environment variables are supported so the same code works in containers.
 */
return [
    // Shared secret that must be sent as "secret_key" on every API request.
    'api_secret_key' => getenv('DOCKEEPER_API_SECRET') ?: 'change-this-to-a-strong-secret-key',

    // Server-side storage root inside the project. Client input is only ever
    // a subdirectory of this directory (default: <project_root>/files).
    'root_dir' => getenv('DOCKEEPER_ROOT_DIR') ?: str_replace('\\', '/', dirname(__DIR__)) . '/files',

    // Strict 2 MB limit = 2 * 1024 * 1024 bytes.
    'max_file_size' => 2097152,

    // Allowed extensions mapped to the MIME types accepted for each one.
    // Both the extension AND the detected content MIME type must match.
    'allowed_types' => [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'txt'  => ['text/plain', 'text/plain; charset=utf-8'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
    ],

    'database' => [
        'host'     => getenv('DOCKEEPER_DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DOCKEEPER_DB_PORT') ?: 3306),
        'dbname'   => getenv('DOCKEEPER_DB_NAME') ?: 'dockeeper',
        'username' => getenv('DOCKEEPER_DB_USER') ?: 'root',
        'password' => getenv('DOCKEEPER_DB_PASS') ?: '2507',
        'charset'  => 'utf8mb4',
    ],

    // Landing-page support form. The real form secret stays server-side;
    // index.php embeds only a short-lived derived token in the page.
    'support' => [
        'endpoint'    => getenv('DOCKEEPER_SUPPORT_ENDPOINT') ?: '/dockeeper/send-email.php',
        'form_secret' => getenv('DOCKEEPER_SUPPORT_FORM_SECRET') ?: '',
        'to_email'    => getenv('DOCKEEPER_SUPPORT_EMAIL') ?: 'support@codexsphere.com',
        'from_email'  => getenv('DOCKEEPER_SUPPORT_FROM_EMAIL') ?: 'no-reply@localhost',
    ],
];
