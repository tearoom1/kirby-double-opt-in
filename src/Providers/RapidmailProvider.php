<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * rapidmail API v3. A recipient belongs to one recipient list, so the
 * plugin loops over the chosen lists: POST /recipients with status
 * `active` and send_activationmail=no. There is no upsert: on 409 the
 * existing recipient is looked up and updated with PATCH. rapidmail's own
 * double opt-in is per list (one mail each), so only optIn "plugin".
 * Fields use rapidmail's names: firstname, lastname, zip, extra1 … extra10.
 *
 * @see https://developer.rapidmail.wiki
 */
class RapidmailProvider implements Provider, NeedsLists
{
    use SendsJson;

    public const ENDPOINT = 'https://apiv3.emailsys.net';

    protected string $auth;
    protected string $endpoint;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        static::required('rapidmail', $options, 'username', 'password');

        $this->auth     = 'Basic ' . base64_encode($options['username'] . ':' . $options['password']);
        $this->endpoint = rtrim((string)($options['endpoint'] ?? static::ENDPOINT), '/');
        $this->timeout  = (int)($options['timeout'] ?? 10);
    }

    public function subscribe(Subscriber $subscriber): void
    {
        foreach ($subscriber->groups as $list) {
            if (is_numeric($list) === false) {
                throw new ProviderException('rapidmail: list groups must be numeric recipient list IDs, not "' . $list . '"');
            }

            $recipient = [...$subscriber->fields, 'email' => $subscriber->email, 'status' => 'active'];

            // rapidmail's own field for the IP, unless proof.ip maps elsewhere
            if ($subscriber->ip !== null && isset($recipient['created_ip']) === false) {
                $recipient['created_ip'] = $subscriber->ip;
            }
            $response  = $this->json('POST', $this->endpoint . '/recipients?send_activationmail=no', ['Authorization' => $this->auth], [...$recipient, 'recipientlist_id' => (int)$list], $this->timeout);

            // Already in this list: update instead
            if ($response['status'] === 409) {
                $response = $this->update((int)$list, $recipient);
            }

            if ($this->ok($response) === false) {
                $data = $response['data'];
                $this->fail('rapidmail', $response, is_array($data) ? ($data['detail'] ?? $data['title'] ?? $data['message'] ?? null) : null);
            }
        }
    }

    protected function update(int $list, array $recipient): array
    {
        $query = http_build_query(['recipientlist_id' => $list, 'email' => $recipient['email']]);
        $found = $this->json('GET', $this->endpoint . '/recipients?' . $query, ['Authorization' => $this->auth], null, $this->timeout);

        if ($this->ok($found) === false) {
            return $found;
        }

        // Collections come as HAL: _embedded.recipients
        $id = $found['data']['_embedded']['recipients'][0]['id'] ?? null;

        if ($id === null) {
            return ['status' => 409, 'data' => null, 'body' => 'recipient exists, but the lookup found none'];
        }

        return $this->json('PATCH', $this->endpoint . '/recipients/' . (int)$id, ['Authorization' => $this->auth], $recipient, $this->timeout);
    }
}
