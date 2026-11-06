<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * MailerLite (connect.mailerlite.com). POST /subscribers creates or
 * updates (201/200) and adds the given groups; nothing is removed.
 *
 * Confirmed: status `active` with opted_in_at. MailerLite's own double
 * opt-in: status `unconfirmed`; whether a mail goes out depends on the
 * account switch "Double opt-in for API and integrations". It sends one
 * mail for all groups.
 *
 * @see https://developers.mailerlite.com/docs/subscribers.html
 */
class MailerLiteProvider implements ProviderOptIn
{
    use SendsJson;

    public const ENDPOINT = 'https://connect.mailerlite.com/api';

    protected string $token;
    protected string $endpoint;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        static::required('MailerLite', $options, 'token');

        $this->token    = (string)$options['token'];
        $this->endpoint = rtrim((string)($options['endpoint'] ?? static::ENDPOINT), '/');
        $this->timeout  = (int)($options['timeout'] ?? 10);
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $body = [...$this->body($subscriber), 'status' => 'active'];

        if ($subscriber->confirmedAt !== null) {
            $body['opted_in_at'] = gmdate('Y-m-d H:i:s', $subscriber->confirmedAt);
        }

        if ($subscriber->ip !== null) {
            $body['optin_ip'] = $subscriber->ip;
        }

        $this->send($body);
    }

    public function optInProblem(): string|null
    {
        // The account switch cannot be read through the API; the README says to turn it on
        return null;
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        $this->send([...$this->body($subscriber), 'status' => 'unconfirmed']);
    }

    protected function body(Subscriber $subscriber): array
    {
        $body = ['email' => $subscriber->email];

        if ($subscriber->fields !== []) {
            $body['fields'] = $subscriber->fields;
        }

        if ($subscriber->groups !== []) {
            $body['groups'] = array_map('strval', $subscriber->groups);
        }

        return $body;
    }

    protected function send(array $body): void
    {
        $response = $this->json('POST', $this->endpoint . '/subscribers', ['Authorization' => 'Bearer ' . $this->token], $body, $this->timeout);

        if ($this->ok($response) === true) {
            return;
        }

        // 422: {message, errors: {field: [messages]}}
        $data    = $response['data'];
        $message = null;

        if (is_array($data) === true && isset($data['message'])) {
            $message = $data['message'];

            foreach ((array)($data['errors'] ?? []) as $field => $errors) {
                $message .= '; ' . $field . ': ' . implode(' ', (array)$errors);
            }
        }

        $this->fail('MailerLite', $response, $message);
    }
}
