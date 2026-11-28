<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Everything server-side only (secret key, storage root, database credentials,
 * support settings) is defined here as plain hardcoded values. Nothing in this
 * file is ever served to clients. Change the values below for your environment.
 */

return [
    // Shared secret that must be sent as "secret_key" on every API request and
    // is also used to sign access_url tokens. Replace before deployment.
    'api_secret_key' => 'change-this-to-a-strong-secret-key',

    // Server-side storage root inside the project. Client input is only ever
    // a subdirectory of this directory (default: <project_root>/files).
    'root_dir' => str_replace('\\', '/', dirname(__DIR__)) . '/files',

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

    // PostgreSQL connection used by the lazy PDO factory.
    'database' => [
        'connection' => 'pgsql',
        'host'       => '127.0.0.1',
        'port'       => 5432,
        'dbname'     => 'dockeeper',
        'database'   => 'dockeeper',
        'username'   => 'postgres',
        'password'   => '2507',
        'sslmode'    => 'prefer',
    ],

    // Landing-page support form. form_secret signs the short-lived token that
    // index.php embeds in the page; the real secret stays server-side here.
    'support' => [
        'endpoint'    => '/dockeeper/send-email.php',
        'form_secret' => '',
        'to_email'    => 'support.codexsphere.tech@gmail.com',
        'from_email'  => 'no-reply@localhost',
    ],
];
