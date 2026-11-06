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
class InfomaniakProvider implements ManagesSubscribers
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
        //    2026-11-06), so groups and fields are merged and written by apply().
        $this->apply($this->create($subscriber->email), $subscriber, []);
    }

    public function find(string $email): array|null
    {
        $id = $this->idFor($email);

        if ($id === null) {
            return null;
        }

        $current = $this->subscriber($id);

        // IDs and names, so lists configured by either can be matched
        $groups = [];

        foreach ((array)($current['groups'] ?? []) as $group) {
            if (isset($group['id'])) {
                $groups[] = (int)$group['id'];
            }

            if (isset($group['name'])) {
                $groups[] = (string)$group['name'];
            }
        }

        return [
            'status' => $current['status'] ?? null,
            'groups' => $groups,
        ];
    }

    public function manage(Subscriber $subscriber, array $offered): void
    {
        $id = $this->idFor($subscriber->email) ?? $this->create($subscriber->email);

        $this->apply($id, $subscriber, $offered);
    }

    public function unsubscribe(string $email): void
    {
        $id = $this->idFor($email);

        if ($id !== null) {
            $this->updateSubscriber($id, ['status' => 'unsubscribed']);
        }
    }

    /**
     * POST /subscribers with the email only: creates or finds, returns the id
     */
    protected function create(string $email): int
    {
        $created = $this->request('POST', '/subscribers', ['email' => $email]);
        $id      = $created['data']['id'] ?? null;

        if (is_numeric($id) === false) {
            throw new ProviderException('Infomaniak: the answer to POST /subscribers had no subscriber id');
        }

        return (int)$id;
    }

    /**
     * The id of an existing subscriber, without creating one
     * (POST /subscribers/filter with search, exact match on the address)
     */
    protected function idFor(string $email): int|null
    {
        $found = $this->request('POST', '/subscribers/filter?per_page=50', ['filter' => ['search' => $email, 'status' => 'all']]);

        foreach ((array)($found['data'] ?? []) as $item) {
            if (is_array($item) && mb_strtolower((string)($item['email'] ?? '')) === mb_strtolower($email) && isset($item['id'])) {
                return (int)$item['id'];
            }
        }

        return null;
    }

    /**
     * Reads groups, fields and status and writes one PUT with the complete,
     * merged sets. Groups in `$offered` that were not chosen are removed;
     * every other group stays.
     *
     * @param array<int, int|string> $offered
     */
    protected function apply(int $id, Subscriber $subscriber, array $offered): void
    {
        $current = $this->subscriber($id);
        $changes = [];

        // Groups: drop offered ones that were not chosen, add the chosen ones
        $wanted  = $this->groups($subscriber->groups);
        $offered = $this->groups($offered);
        $before  = [];
        $kept    = [];

        foreach ((array)($current['groups'] ?? []) as $group) {
            if (isset($group['id']) === false) {
                continue;
            }

            $groupId  = (int)$group['id'];
            $before[] = $groupId;

            $isOffered = in_array($groupId, $offered, true) || in_array((string)($group['name'] ?? ''), $offered, true);
            $isWanted  = in_array($groupId, $wanted, true) || in_array((string)($group['name'] ?? ''), $wanted, true);

            if ($isOffered === false || $isWanted === true) {
                $kept[] = $groupId;
            }
        }

        // Chosen groups the subscriber is not in yet, by id or name
        $names   = array_map(fn ($group) => (string)($group['name'] ?? ''), (array)($current['groups'] ?? []));
        $missing = array_filter($wanted, fn ($group) => in_array($group, $before, true) === false && in_array((string)$group, $names, true) === false);
        $groups  = array_values([...$kept, ...$missing]);

        if ($groups !== $before) {
            $changes['groups'] = $groups;
        }

        // Fields: stored values stay, a value from the new signup wins.
        // PUT deletes field keys it does not get, so the set is always complete.
        $stored = $this->fieldValues((array)($current['fields'] ?? []));
        $merged = [...$stored, ...array_filter($subscriber->fields, fn ($value) => (string)$value !== '')];

        if ($merged != $stored) {
            $changes['fields'] = $merged;
        }

        // Status: someone who unsubscribed and has now confirmed by mail is active
        // again, if they chose a list. Bounced or junk addresses stay as they are.
        $status = $current['status'] ?? null;

        // On the manage page (offered lists), only when something was chosen
        $chose = $offered === [] || $wanted !== [];

        if ($status === 'unsubscribed' && $subscriber->confirmedAt !== null && $chose === true) {
            $changes['status'] = 'active';
        } elseif (in_array($status, ['bounced', 'junk'], true)) {
            error_log('[double-opt-in] Infomaniak: subscriber ' . $id . ' has status "' . $status . '"; the status was left unchanged');
        }

        if ($changes !== []) {
            $this->updateSubscriber($id, $changes);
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
