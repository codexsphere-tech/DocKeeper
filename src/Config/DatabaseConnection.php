<?php

declare(strict_types=1);

namespace DocKeeper\Config;

use DocKeeper\Exception\ConfigurationException;
use DocKeeper\Exception\RepositoryException;
use PDO;
use Throwable;

/**
 * Builds the lazily-created PostgreSQL PDO connection.
 */
final class DatabaseConnection
{
    public static function fromConfig(Config $config): PDO
    {
        /** @var array<string, mixed> $db */
        $db = $config->get('database', []);

        $connection = strtolower(trim((string) ($db['connection'] ?? 'pgsql')));
        if ($connection !== 'pgsql') {
            throw new ConfigurationException('Unsupported database connection; PostgreSQL (pgsql) is required.');
        }

        $host = trim((string) ($db['host'] ?? '127.0.0.1'));
        $dbname = trim((string) ($db['dbname'] ?? $db['database'] ?? 'dockeeper'));
        $sslmode = trim((string) ($db['sslmode'] ?? 'prefer'));
        $port = (int) ($db['port'] ?? 5432);

        if ($host === '' || $dbname === '') {
            throw new ConfigurationException('PostgreSQL host and database name are required.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port > 0 ? $port : 5432,
            $dbname,
            $sslmode !== '' ? $sslmode : 'prefer'
        );

        try {
            return new PDO($dsn, (string) ($db['username'] ?? ''), (string) ($db['password'] ?? ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (Throwable $exception) {
            // Never expose raw credentials or driver messages to clients.
            throw new RepositoryException('Database connection failed.', $exception);
        }
    }
}
