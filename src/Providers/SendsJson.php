<?php

namespace TearoomOne\DoubleOptIn\Providers;

/**
 * JSON requests and error reports shared by the built-in adapters
 */
trait SendsJson
{
    /**
     * @return array{status: int, data: mixed, body: string}
     */
    protected function json(string $method, string $url, array $headers, array|null $body = null, int $timeout = 10): array
    {
        $response = $this->http->request(
            $method,
            $url,
            [...$headers, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
            $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $timeout
        );

        return [
            'status' => $response['status'],
            'data'   => json_decode($response['body'], true),
            'body'   => $response['body'],
        ];
    }

    protected function ok(array $response): bool
    {
        return $response['status'] >= 200 && $response['status'] < 300;
    }

    /**
     * Throws with the service's own error text; 0, 429 and 5xx are temporary
     */
    protected function fail(string $name, array $response, string|null $message = null): never
    {
        $status  = $response['status'];
        $message ??= mb_substr(trim($response['body']), 0, 300) ?: 'no response body';

        throw new ProviderException(
            $name . ' (' . $status . '): ' . $message,
            temporary: $status === 0 || $status === 429 || $status >= 500,
            status: $status
        );
    }

    /**
     * @throws ProviderException when an option is empty
     */
    protected static function required(string $name, array $options, string ...$keys): void
    {
        foreach ($keys as $key) {
            if (trim((string)($options[$key] ?? '')) === '') {
                throw new ProviderException($name . ': set ' . strtolower($name) . '.' . $key);
            }
        }
    }
}
