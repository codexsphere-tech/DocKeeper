<?php

declare(strict_types=1);

namespace DocKeeper\Config;

use DocKeeper\Exception\RepositoryException;
use PDO;

/**
 * Builds the lazily-created MySQL PDO connection.
 */
final class DatabaseConnection
{
    public static function fromConfig(Config $config): PDO
    {
        /** @var array{host: string, port: int, dbname: string, username: string, password: string, charset: string} $db */
        $db = $config->get('database', []);

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['dbname'],
            $db['charset']
        );

        try {
            return new PDO($dsn, $db['username'], $db['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (\Throwable $exception) {
            // Never expose raw credentials or driver messages to clients.
            throw new RepositoryException('Database connection failed.', $exception);
        }
    }
}
