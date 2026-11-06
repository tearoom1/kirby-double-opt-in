<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Infomaniak Newsletter. Infomaniak has no double opt-in of its own here,
 * so subscribers are active at once; the plugin confirms first.
 *
 * Despite the docs, POST /subscribers and PUT /subscribers/{id} with
 * `groups` replace the subscriber's groups (real test, 2026-11-06). The
 * adapter therefore creates or updates without groups, reads the current
 * groups and status, and writes the union with PUT. PUT /subscribers/assign
 * is not used: it answered 500 in the same test.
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
        // 1. Create or update with email and fields only. With `groups`, this call
        //    replaces the subscriber's groups (found in a real test, 2026-11-06),
        //    so groups are added in step 3.
        $payload = ['email' => $subscriber->email];

        if ($subscriber->fields !== []) {
            $payload['fields'] = $subscriber->fields;
        }

        $created = $this->request('POST', '/subscribers', $payload);
        $id      = $created['data']['id'] ?? null;

        if (is_numeric($id) === false) {
            throw new ProviderException('Infomaniak: the answer to POST /subscribers had no subscriber id');
        }

        // 2. Current groups and status
        $current = $this->subscriber((int)$id);
        $changes = [];

        // 3. Add the new groups to the existing ones
        $existing = array_map(fn ($group) => (int)$group['id'], array_filter((array)($current['groups'] ?? []), fn ($group) => isset($group['id'])));
        $wanted   = $this->groups($subscriber->groups);
        $missing  = array_filter($wanted, fn ($group) => in_array($group, $existing, true) === false);

        if ($missing !== []) {
            $changes['groups'] = array_values([...$existing, ...$missing]);
        }

        // 4. Someone who unsubscribed and has now confirmed again by mail is active again.
        //    Bounced or junk addresses stay as they are.
        $status = $current['status'] ?? null;

        if ($status === 'unsubscribed' && $subscriber->confirmedAt !== null) {
            $changes['status'] = 'active';
        } elseif (in_array($status, ['bounced', 'junk'], true)) {
            error_log('[double-opt-in] Infomaniak: subscriber ' . $id . ' has status "' . $status . '"; the status was left unchanged');
        }

        // Fields stay out of this update: in PUT, omitted field keys are deleted
        if ($changes !== []) {
            $this->updateSubscriber((int)$id, $changes);
        }
    }

    /**
     * A subscriber with its groups, as Infomaniak returns it
     */
    public function subscriber(int $id): array
    {
        $response = $this->request('GET', '/subscribers/' . $id . '?with=groups');

        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    /**
     * Changes groups or status of a subscriber. `groups` replaces the whole set.
     *
     * @param array{groups?: array<int, int|string>, status?: string} $changes
     */
    public function updateSubscriber(int $id, array $changes): void
    {
        $this->request('PUT', '/subscribers/' . $id, $changes);
    }

    /**
     * Numeric IDs as integers, anything else is a group name
     *
     * @return array<int, int|string>
     */
    protected function groups(array $groups): array
    {
        return array_values(array_map(fn ($group) => is_numeric($group) ? (int)$group : (string)$group, $groups));
    }

    protected function request(string $method, string $path, array|null $payload = null): array
    {
        $response = $this->http->request(
            $method,
            rtrim($this->endpoint, '/') . '/1/newsletters/' . $this->domain . $path,
            [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $this->timeout
        );

        $status = $response['status'];
        $data   = json_decode($response['body'], true);

        if ($status >= 200 && $status < 300 && ($data['result'] ?? 'success') !== 'error') {
            return is_array($data) ? $data : [];
        }

        throw new ProviderException(
            'Infomaniak (' . $status . ', ' . $method . ' ' . strtok($path, '?') . '): ' . $this->errorMessage($data, $response['body']),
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
