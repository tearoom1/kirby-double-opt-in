<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * CleverReach REST API v3. One group per call, so the plugin loops over
 * the chosen lists: POST /v3/groups/{id}/receivers/upsert with the receiver
 * activated at the confirmation time. CleverReach's own double opt-in is
 * tied to one group (form or flow), so only optIn "plugin" is offered.
 * Fields go to `global_attributes` (keys such as firstname must exist).
 *
 * @see https://developers.cleverreach.com
 */
class CleverReachProvider implements Provider, NeedsLists
{
    use SendsJson;

    public const ENDPOINT = 'https://rest.cleverreach.com/v3';

    protected string $token;
    protected string $source;
    protected string $endpoint;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        static::required('CleverReach', $options, 'token');

        $this->token    = (string)$options['token'];
        $this->source   = (string)($options['source'] ?? 'Website');
        $this->endpoint = rtrim((string)($options['endpoint'] ?? static::ENDPOINT), '/');
        $this->timeout  = (int)($options['timeout'] ?? 10);
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $now      = time();
        $receiver = [
            'email'       => $subscriber->email,
            'registered'  => $now,
            'activated'   => $subscriber->confirmedAt ?? $now,
            'deactivated' => 0,
            'source'      => $this->source,
        ];

        if ($subscriber->fields !== []) {
            $receiver['global_attributes'] = $subscriber->fields;
        }

        foreach ($subscriber->groups as $group) {
            $response = $this->json(
                'POST',
                $this->endpoint . '/groups/' . rawurlencode((string)$group) . '/receivers/upsert',
                ['Authorization' => 'Bearer ' . $this->token],
                [$receiver],
                $this->timeout
            );

            if ($this->ok($response) === false) {
                $data = $response['data'];
                $this->fail('CleverReach', $response, is_array($data) ? ($data['error']['message'] ?? $data['message'] ?? $data['error_description'] ?? null) : null);
            }
        }
    }
}
