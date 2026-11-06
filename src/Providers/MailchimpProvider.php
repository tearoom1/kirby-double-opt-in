<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Mailchimp Marketing API 3.0. One audience per site; the plugin's lists
 * are interests (groups) or tags inside it.
 *
 * PUT /lists/{audience}/members/{md5(lowercase email)} creates or updates.
 * Confirmed: status `subscribed`. Mailchimp's own double opt-in: status_if_new
 * `pending`, one mail for the audience, covering all chosen interests.
 * status_if_new is ignored for existing members, so an unsubscribed member
 * gets a second PUT with status `pending` (Mailchimp's confirmation mail).
 *
 * @see https://mailchimp.com/developer/marketing/api/list-members/add-or-update-list-member/
 */
class MailchimpProvider implements ProviderOptIn
{
    use SendsJson;

    protected string $apiKey;
    protected string $audience;
    protected string $groups;
    protected string $endpoint;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        static::required('Mailchimp', $options, 'apiKey', 'audience');

        $this->apiKey   = (string)$options['apiKey'];
        $this->audience = (string)$options['audience'];
        $this->groups   = (string)($options['groups'] ?? 'interests');
        $this->timeout  = (int)($options['timeout'] ?? 10);

        if (in_array($this->groups, ['interests', 'tags'], true) === false) {
            throw new ProviderException('Mailchimp: mailchimp.groups must be "interests" or "tags"');
        }

        // The data centre comes from the option or the key suffix (…-us21)
        $server = $options['server'] ?? (str_contains($this->apiKey, '-') ? substr(strrchr($this->apiKey, '-'), 1) : null);

        if (is_string($server) === false || preg_match('/^[a-z]+\d+$/', $server) !== 1) {
            throw new ProviderException('Mailchimp: set mailchimp.server (e.g. "us21") or use an API key that ends in "-us21"');
        }

        $this->endpoint = rtrim((string)($options['endpoint'] ?? 'https://' . $server . '.api.mailchimp.com/3.0'), '/');
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $body = [...$this->body($subscriber), 'status_if_new' => 'subscribed', 'status' => 'subscribed'];

        if ($subscriber->confirmedAt !== null) {
            $body['timestamp_opt'] = gmdate('Y-m-d H:i:s', $subscriber->confirmedAt);
        }

        if ($subscriber->ip !== null) {
            $body['ip_opt'] = $subscriber->ip;
        }

        $response = $this->put($subscriber, $body);

        // Someone who unsubscribed before cannot be set to subscribed by the API;
        // Mailchimp asks them to confirm again instead
        if ($response['status'] === 400 && str_contains((string)($response['data']['title'] ?? ''), 'Compliance')) {
            $response = $this->put($subscriber, [...$this->body($subscriber), 'status' => 'pending']);
        }

        $this->check($response);
        $this->addTags($subscriber);
    }

    public function optInProblem(): string|null
    {
        return null;
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        $response = $this->put($subscriber, [...$this->body($subscriber), 'status_if_new' => 'pending']);
        $this->check($response);

        // Existing, but unsubscribed or cleaned: ask Mailchimp to confirm again
        if (in_array($response['data']['status'] ?? null, ['unsubscribed', 'cleaned'], true)) {
            $this->check($this->put($subscriber, [...$this->body($subscriber), 'status' => 'pending']));
        }

        $this->addTags($subscriber);
    }

    /**
     * Tags through their own endpoint, which only adds the given tags;
     * whether `tags` in the member PUT also applies to existing members
     * is not documented
     */
    protected function addTags(Subscriber $subscriber): void
    {
        if ($this->groups !== 'tags' || $subscriber->groups === []) {
            return;
        }

        $this->check($this->json(
            'POST',
            $this->endpoint . '/lists/' . rawurlencode($this->audience) . '/members/' . md5(mb_strtolower($subscriber->email)) . '/tags',
            ['Authorization' => 'Basic ' . base64_encode('double-opt-in:' . $this->apiKey)],
            ['tags' => array_map(fn ($name) => ['name' => (string)$name, 'status' => 'active'], $subscriber->groups)],
            $this->timeout
        ));
    }

    protected function body(Subscriber $subscriber): array
    {
        $body = ['email_address' => $subscriber->email];

        if ($subscriber->fields !== []) {
            $body['merge_fields'] = $subscriber->fields;
        }

        if ($subscriber->language !== null) {
            $body['language'] = $subscriber->language;
        }

        // Interests only switch on the given ones; the others stay as they are
        if ($subscriber->groups !== [] && $this->groups === 'interests') {
            $body['interests'] = array_fill_keys(array_map('strval', $subscriber->groups), true);
        }

        return $body;
    }

    protected function put(Subscriber $subscriber, array $body): array
    {
        $hash = md5(mb_strtolower($subscriber->email));

        return $this->json(
            'PUT',
            $this->endpoint . '/lists/' . rawurlencode($this->audience) . '/members/' . $hash,
            ['Authorization' => 'Basic ' . base64_encode('double-opt-in:' . $this->apiKey)],
            $body,
            $this->timeout
        );
    }

    protected function check(array $response): void
    {
        if ($this->ok($response) === true) {
            return;
        }

        // application/problem+json: title, detail, errors[{field, message}]
        $data    = $response['data'];
        $message = null;

        if (is_array($data) === true && isset($data['title'])) {
            $message = trim($data['title'] . ': ' . ($data['detail'] ?? ''));

            foreach ((array)($data['errors'] ?? []) as $error) {
                $message .= '; ' . ($error['field'] ?? '') . ' ' . ($error['message'] ?? '');
            }
        }

        $this->fail('Mailchimp', $response, $message);
    }
}
