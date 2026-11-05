<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Infomaniak Newsletter: POST /1/newsletters/{domain}/subscribers.
 * The call is non-destructive: an existing subscriber is updated and
 * the given groups are added. Infomaniak has no double opt-in of its own
 * here, so subscribers are active at once; the plugin confirms first.
 *
 * @see https://developer.infomaniak.com/docs/api/post/1/newsletters/%7Bdomain%7D/subscribers
 */
class InfomaniakProvider implements Provider
{
    public const ENDPOINT = 'https://api.infomaniak.com';

    public function __construct(
        protected string $token,
        protected string|int $domain,
        protected HttpClient $http = new HttpClient(),
        protected string $endpoint = self::ENDPOINT,
        protected int $timeout = 10
    ) {
        if (trim($token) === '') {
            throw new ProviderException('Infomaniak: the API token is missing (option infomaniak.token)');
        }

        if (preg_match('/^\d+$/', (string)$domain) !== 1) {
            throw new ProviderException('Infomaniak: the domain must be the numeric newsletter domain ID (option infomaniak.domain)');
        }
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $payload = ['email' => $subscriber->email];

        if ($subscriber->fields !== []) {
            $payload['fields'] = $subscriber->fields;
        }

        if ($subscriber->groups !== []) {
            // Numeric IDs as integers, anything else is a group name
            $payload['groups'] = array_map(
                fn ($group) => is_numeric($group) ? (int)$group : (string)$group,
                $subscriber->groups
            );
        }

        $response = $this->http->request(
            'POST',
            rtrim($this->endpoint, '/') . '/1/newsletters/' . $this->domain . '/subscribers',
            [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $this->timeout
        );

        $status = $response['status'];
        $data   = json_decode($response['body'], true);

        if ($status >= 200 && $status < 300 && ($data['result'] ?? 'success') !== 'error') {
            return;
        }

        throw new ProviderException(
            'Infomaniak (' . $status . '): ' . $this->errorMessage($data, $response['body']),
            temporary: $status === 0 || $status === 429 || $status >= 500,
            status: $status
        );
    }

    /**
     * Error text from Infomaniak's `{result: "error", error: {code, description, errors: [...]}}`
     */
    protected function errorMessage(mixed $data, string $body): string
    {
        if (is_array($data) === false || is_array($data['error'] ?? null) === false) {
            return mb_substr(trim($body), 0, 300) ?: 'no response body';
        }

        $error   = $data['error'];
        $message = trim(($error['code'] ?? '') . ' ' . ($error['description'] ?? ''));

        foreach ((array)($error['errors'] ?? []) as $detail) {
            if (is_array($detail) === true) {
                $message .= '; ' . trim(($detail['code'] ?? '') . ' ' . ($detail['description'] ?? ''));
            }
        }

        return $message !== '' ? $message : 'unknown error';
    }
}
