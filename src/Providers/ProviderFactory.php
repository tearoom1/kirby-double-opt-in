<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Closure;
use TearoomOne\DoubleOptIn\Config;

/**
 * Builds the configured provider. The `provider` option takes a name
 * (`infomaniak`, `log` or one registered under `providers`),
 * a Provider instance or a closure that returns one.
 */
class ProviderFactory
{
    public function __construct(protected Config $config, protected HttpClient|null $http = null)
    {
    }

    /**
     * @throws ProviderException when nothing usable is configured
     */
    public function make(): Provider
    {
        $provider = $this->config->get('provider');

        if ($provider instanceof Closure) {
            $provider = $provider($this->config->kirby());
        }

        if ($provider instanceof Provider) {
            return $provider;
        }

        if (is_string($provider) === false || $provider === '') {
            throw new ProviderException('No provider configured (option tearoom1.double-opt-in.provider)');
        }

        $options = (array)$this->config->get($provider, []);
        $custom  = (array)$this->config->get('providers', []);

        // Providers registered by the site win over the built-in ones
        if (isset($custom[$provider]) === true && $custom[$provider] instanceof Closure) {
            $made = $custom[$provider]($options, $this->config->kirby());

            if ($made instanceof Provider) {
                return $made;
            }

            throw new ProviderException('The provider factory "' . $provider . '" did not return a Provider');
        }

        return match ($provider) {
            'infomaniak' => new InfomaniakProvider(
                token: (string)($options['token'] ?? static::env('INFOMANIAK_NEWSLETTER_TOKEN') ?? ''),
                domain: (string)($options['domain'] ?? static::env('INFOMANIAK_NEWSLETTER_DOMAIN') ?? ''),
                http: $this->http ?? new HttpClient(),
                endpoint: (string)($options['endpoint'] ?? InfomaniakProvider::ENDPOINT),
                timeout: (int)($options['timeout'] ?? 10)
            ),
            'log' => new LogProvider(
                (string)($options['file'] ?? $this->config->kirby()->root('logs') . '/double-opt-in.log')
            ),
            default => throw new ProviderException('Unknown provider "' . $provider . '"'),
        };
    }

    public static function env(string $name): string|null
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
