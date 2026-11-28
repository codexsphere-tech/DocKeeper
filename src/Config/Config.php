<?php

declare(strict_types=1);

namespace DocKeeper\Config;

use DocKeeper\Exception\ConfigurationException;

/**
 * Reads config/app.php and exposes values through dot notation.
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $items;

    /** @param array<string, mixed>|null $items Null means load config/app.php. */
    public function __construct(?array $items = null)
    {
        if ($items === null) {
            $file = dirname(__DIR__, 2) . '/config/app.php';
            $items = is_file($file) ? require $file : null;
        }

        if (!is_array($items)) {
            throw new ConfigurationException('Configuration file could not be loaded.');
        }

        $this->items = $items;
    }

    /** Example: $config->get('database.host', '127.0.0.1'). */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
