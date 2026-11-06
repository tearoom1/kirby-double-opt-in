<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Infomaniak Newsletter. Infomaniak has no double opt-in of its own here,
 * so subscribers are active at once; the plugin confirms first.
 *
 * Despite the docs, POST /subscribers and PUT /subscribers/{id} replace the
 * subscriber's groups, and POST replaces the fields (real tests, 2026-11-06).
 * The adapter therefore creates or updates with the email only, reads the
 * current groups, fields and status, and writes the merged, complete sets
 * with one PUT. PUT /subscribers/assign is not used: it answered 500.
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
        // 1. Create or update with the email only. Infomaniak replaces the whole
        //    group set and the whole field set with what a call sends (real tests,
        //    2026-11-06), so groups and fields are merged and written in step 3.
        $created = $this->request('POST', '/subscribers', ['email' => $subscriber->email]);
        $id      = $created['data']['id'] ?? null;

        if (is_numeric($id) === false) {
            throw new ProviderException('Infomaniak: the answer to POST /subscribers had no subscriber id');
        }

        // 2. Current groups, fields and status
        $current = $this->subscriber((int)$id);
        $changes = [];

        // 3a. Add the new groups to the existing ones
        $existing = array_map(fn ($group) => (int)$group['id'], array_filter((array)($current['groups'] ?? []), fn ($group) => isset($group['id'])));
        $wanted   = $this->groups($subscriber->groups);
        $missing  = array_filter($wanted, fn ($group) => in_array($group, $existing, true) === false);

        if ($missing !== []) {
            $changes['groups'] = array_values([...$existing, ...$missing]);
        }

        // 3b. Keep stored field values; a value from the new signup wins.
        //     PUT deletes field keys it does not get, so the set is always complete.
        $stored = $this->fieldValues((array)($current['fields'] ?? []));
        $merged = [...$stored, ...array_filter($subscriber->fields, fn ($value) => (string)$value !== '')];

        if ($merged != $stored) {
            $changes['fields'] = $merged;
        }

        // 3c. Someone who unsubscribed and has now confirmed again by mail is active again.
        //     Bounced or junk addresses stay as they are.
        $status = $current['status'] ?? null;

        if ($status === 'unsubscribed' && $subscriber->confirmedAt !== null) {
            $changes['status'] = 'active';
        } elseif (in_array($status, ['bounced', 'junk'], true)) {
            error_log('[double-opt-in] Infomaniak: subscriber ' . $id . ' has status "' . $status . '"; the status was left unchanged');
        }

        if ($changes !== []) {
            $this->updateSubscriber((int)$id, $changes);
        }
    }

    /**
     * A subscriber with its groups and fields, as Infomaniak returns it
     */
    public function subscriber(int $id): array
    {
        $response = $this->request('GET', '/subscribers/' . $id . '?with=groups,fields');
        $data     = is_array($response['data'] ?? null) ? $response['data'] : [];

        // `with` is documented with one value; load what a combined request left out
        foreach (['groups', 'fields'] as $relation) {
            if (array_key_exists($relation, $data) === false) {
                $single = $this->request('GET', '/subscribers/' . $id . '?with=' . $relation);
                $data[$relation] = $single['data'][$relation] ?? [];
            }
        }

        return $data;
    }

    /**
     * Field key => value from Infomaniak's field list [{id, name, key, value}]
     *
     * @return array<string, string>
     */
    protected function fieldValues(array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            if (is_array($field) && isset($field['key']) && ($field['value'] ?? null) !== null && (string)$field['value'] !== '') {
                $values[(string)$field['key']] = (string)$field['value'];
            }
        }

        return $values;
    }

    /**
     * Changes groups, fields or status of a subscriber. `groups` and `fields`
     * each replace the whole set, so send them complete.
     *
     * @param array{groups?: array<int, int|string>, fields?: array<string, string>, status?: string} $changes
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
