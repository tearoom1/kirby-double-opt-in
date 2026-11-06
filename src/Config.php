<?php

namespace TearoomOne\DoubleOptIn;

use Closure;
use Kirby\Cms\App;

/**
 * Reads the plugin options. Closures are resolved on read,
 * so sites can build lists or secrets at runtime.
 */
class Config
{
    public const PREFIX = 'tearoom1.double-opt-in';

    public function __construct(protected App $kirby)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->kirby->option(static::PREFIX . '.' . $key, $default);

        // Resolve closures, but keep provider factories and callbacks intact
        if ($value instanceof Closure && in_array($key, ['provider', 'providers', 'callback'], true) === false) {
            $value = $value($this->kirby);
        }

        return $value;
    }

    public function kirby(): App
    {
        return $this->kirby;
    }

    /**
     * Folder for pending signups and the signing secret.
     * Prefers a custom `storage` root, else the cache root.
     */
    public function storageRoot(): string
    {
        $root = $this->get('storage');

        if (is_string($root) === true && $root !== '') {
            return rtrim($root, '/');
        }

        $base = $this->kirby->root('storage') ?? $this->kirby->root('cache');

        return rtrim($base, '/') . '/double-opt-in';
    }

    /**
     * Base path of the plugin routes, without slashes
     */
    public function routePrefix(): string
    {
        return trim((string)$this->get('route', 'double-opt-in'), '/');
    }

    public function manageExpirySeconds(): int
    {
        return max(1, (int)$this->get('manageExpiry', 24)) * 3600;
    }

    public function expirySeconds(): int
    {
        return max(1, (int)$this->get('expiry', 7)) * 86400;
    }
}
