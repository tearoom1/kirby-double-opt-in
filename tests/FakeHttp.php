<?php

namespace TearoomOne\DoubleOptIn\Tests;

use TearoomOne\DoubleOptIn\Providers\HttpClient;

/**
 * Records requests and answers them from a queue, so provider tests
 * never reach the network
 */
class FakeHttp
{
    /** @var array<int, array{method: string, url: string, headers: array, body: mixed, raw: ?string}> */
    public array $requests = [];

    /** @var array<int, array{0: int, 1: string|array}> */
    protected array $responses = [];

    /**
     * @param array<int, array{0: int, 1: string|array}> $responses status and body per request; the last one repeats
     */
    public function __construct(array $responses = [[200, '{}']])
    {
        $this->responses = $responses;
    }

    public function client(): HttpClient
    {
        return new HttpClient(function (string $method, string $url, array $headers, string|null $body, int $timeout) {
            $decoded = $body !== null ? json_decode($body, true) : null;

            $this->requests[] = [
                'method'  => $method,
                'url'     => $url,
                'headers' => $headers,
                'body'    => $decoded ?? $body,
                'raw'     => $body,
            ];

            $response = count($this->responses) > 1 ? array_shift($this->responses) : $this->responses[0];

            return [
                'status' => $response[0],
                'body'   => is_array($response[1]) ? json_encode($response[1]) : $response[1],
            ];
        });
    }
}
