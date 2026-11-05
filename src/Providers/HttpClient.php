<?php

namespace TearoomOne\DoubleOptIn\Providers;

use Closure;
use Kirby\Http\Remote;
use Throwable;

/**
 * Minimal HTTP client around Kirby's Remote class. Tests swap the
 * transport for a closure, so no real requests leave the machine.
 */
class HttpClient
{
    /**
     * @param Closure|null $transport fn(string $method, string $url, array $headers, ?string $body, int $timeout): array{status: int, body: string}
     */
    public function __construct(protected Closure|null $transport = null)
    {
    }

    /**
     * @return array{status: int, body: string}
     * @throws ProviderException on network errors
     */
    public function request(string $method, string $url, array $headers = [], string|null $body = null, int $timeout = 10): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($method, $url, $headers, $body, $timeout);
        }

        try {
            $response = Remote::request($url, [
                'method'  => $method,
                'headers' => $headers,
                'data'    => $body,
                'timeout' => $timeout,
            ]);
        } catch (Throwable $e) {
            throw new ProviderException('Request failed: ' . $e->getMessage(), temporary: true, previous: $e);
        }

        return [
            'status' => (int)$response->code(),
            'body'   => (string)$response->content(),
        ];
    }
}
