<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Generic HTTP adapter for any service or webhook (Make, Zapier, n8n …).
 * URL, method, headers and body come from the config; placeholders in
 * braces are filled per subscriber:
 *
 * {email} {language} {confirmed} {confirmedAt} {ip} {groups} {lists} {fields}
 * {fields.<key>} and, with `perGroup`, {group}
 *
 * A body value that is exactly one placeholder keeps its type (arrays,
 * booleans); placeholders inside longer strings are inserted as text.
 */
class HttpProvider implements ProviderOptIn
{
    public const DEFAULT_BODY = [
        'email'       => '{email}',
        'groups'      => '{groups}',
        'lists'       => '{lists}',
        'fields'      => '{fields}',
        'language'    => '{language}',
        'confirmed'   => '{confirmed}',
        'confirmedAt' => '{confirmedAt}',
    ];

    protected string $url;
    protected string $method;
    protected array $headers;
    protected array $body;
    protected string $format;
    protected bool $perGroup;
    protected bool $doi;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        $this->url      = trim((string)($options['url'] ?? ''));
        $this->method   = strtoupper((string)($options['method'] ?? 'POST'));
        $this->headers  = (array)($options['headers'] ?? []);
        $this->body     = (array)($options['body'] ?? static::DEFAULT_BODY);
        $this->format   = (string)($options['format'] ?? 'json');
        $this->perGroup = (bool)($options['perGroup'] ?? false);
        $this->doi      = (bool)($options['doi'] ?? false);
        $this->timeout  = (int)($options['timeout'] ?? 10);

        if (preg_match('!^https?://!', $this->url) !== 1) {
            throw new ProviderException('HTTP provider: set http.url to the http(s) address of the service');
        }

        if (in_array($this->format, ['json', 'form'], true) === false) {
            throw new ProviderException('HTTP provider: http.format must be "json" or "form"');
        }
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $this->send($subscriber, true);
    }

    public function optInProblem(): string|null
    {
        return $this->doi === true ? null : 'HTTP provider: set http.doi to true only if the service sends its own confirmation that covers all chosen lists';
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        $this->send($subscriber, false);
    }

    protected function send(Subscriber $subscriber, bool $confirmed): void
    {
        // One request, or one per group for services that take a single list
        $groups = $this->perGroup === true ? ($subscriber->groups ?: [null]) : [null];

        foreach ($groups as $group) {
            $values = $this->values($subscriber, $confirmed, $group);
            $url    = $this->fill($this->url, $values, true);
            $body   = $this->method === 'GET' ? null : $this->encode($this->fillAll($this->body, $values));

            $headers = [];

            foreach ($this->headers as $name => $value) {
                $headers[$name] = $this->fill((string)$value, $values);
            }

            $headers['Content-Type'] ??= $this->format === 'json' ? 'application/json' : 'application/x-www-form-urlencoded';

            $response = $this->http->request($this->method, $url, $headers, $body, $this->timeout);
            $status   = $response['status'];

            if ($status < 200 || $status >= 300) {
                throw new ProviderException(
                    'HTTP provider (' . $status . '): ' . (mb_substr(trim($response['body']), 0, 300) ?: 'no response body'),
                    temporary: $status === 0 || $status === 429 || $status >= 500,
                    status: $status
                );
            }
        }
    }

    protected function values(Subscriber $subscriber, bool $confirmed, int|string|null $group): array
    {
        $values = [
            'email'       => $subscriber->email,
            'language'    => $subscriber->language,
            'confirmed'   => $confirmed,
            'confirmedAt' => $subscriber->confirmedAt,
            'ip'          => $subscriber->ip,
            'groups'      => $subscriber->groups,
            'lists'       => $subscriber->lists,
            'fields'      => (object)$subscriber->fields,
            'group'       => $group,
        ];

        foreach ($subscriber->fields as $key => $value) {
            $values['fields.' . $key] = $value;
        }

        return $values;
    }

    protected function fillAll(array $template, array $values): array
    {
        $filled = [];

        foreach ($template as $key => $value) {
            $filled[$key] = match (true) {
                is_array($value)  => $this->fillAll($value, $values),
                is_string($value) => $this->fillValue($value, $values),
                default           => $value,
            };
        }

        return $filled;
    }

    /**
     * A lone placeholder keeps the value's type; unknown fields become null
     */
    protected function fillValue(string $value, array $values): mixed
    {
        if (preg_match('/^\{([\w.]+)\}$/', $value, $match) === 1) {
            return array_key_exists($match[1], $values) ? $values[$match[1]] : null;
        }

        return $this->fill($value, $values);
    }

    protected function fill(string $text, array $values, bool $urlEncode = false): string
    {
        return preg_replace_callback('/\{([\w.]+)\}/', function ($match) use ($values, $urlEncode) {
            if (array_key_exists($match[1], $values) === false) {
                return $match[0];
            }

            $value = $values[$match[1]];
            $value = match (true) {
                is_bool($value)                    => $value ? 'true' : 'false',
                is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                default                            => (string)$value,
            };

            return $urlEncode ? rawurlencode($value) : $value;
        }, $text) ?? $text;
    }

    protected function encode(array $body): string
    {
        if ($this->format === 'form') {
            return http_build_query($body);
        }

        return json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
