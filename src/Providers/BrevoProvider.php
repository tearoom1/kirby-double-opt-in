<?php

namespace TearoomOne\DoubleOptIn\Providers;

use TearoomOne\DoubleOptIn\Subscriber;

/**
 * Brevo (formerly Sendinblue), API v3.
 *
 * Confirmed: POST /v3/contacts with listIds and updateEnabled (201 created,
 * 204 updated). Brevo's own double opt-in: POST /v3/contacts/doubleOptinConfirmation
 * with includeListIds, templateId and redirectionUrl; one mail covers all lists.
 * Fields go to `attributes` (keys such as FNAME must exist in the account).
 *
 * @see https://developers.brevo.com/reference/createcontact
 * @see https://developers.brevo.com/reference/create-doi-contact
 */
class BrevoProvider implements ProviderOptIn
{
    use SendsJson;

    public const ENDPOINT = 'https://api.brevo.com/v3';

    protected string $apiKey;
    protected int|null $templateId;
    protected string|null $redirectionUrl;
    protected string $endpoint;
    protected int $timeout;

    public function __construct(array $options, protected HttpClient $http = new HttpClient())
    {
        static::required('Brevo', $options, 'apiKey');

        $this->apiKey         = (string)$options['apiKey'];
        $this->templateId     = isset($options['templateId']) ? (int)$options['templateId'] : null;
        $this->redirectionUrl = isset($options['redirectionUrl']) ? (string)$options['redirectionUrl'] : null;
        $this->endpoint       = rtrim((string)($options['endpoint'] ?? static::ENDPOINT), '/');
        $this->timeout        = (int)($options['timeout'] ?? 10);
    }

    public function subscribe(Subscriber $subscriber): void
    {
        $body = [
            'email'         => $subscriber->email,
            'updateEnabled' => true,
        ];

        if ($subscriber->fields !== []) {
            $body['attributes'] = $subscriber->fields;
        }

        if ($subscriber->groups !== []) {
            $body['listIds'] = $this->listIds($subscriber);
        }

        $this->send('/contacts', $body);
    }

    public function optInProblem(): string|null
    {
        if ($this->templateId === null || $this->redirectionUrl === null) {
            return 'Brevo: optIn "provider" needs brevo.templateId (a double opt-in template) and brevo.redirectionUrl (the page after confirming)';
        }

        return null;
    }

    public function requestOptIn(Subscriber $subscriber): void
    {
        if ($subscriber->groups === []) {
            throw new ProviderException('Brevo: the double opt-in needs at least one list (includeListIds)');
        }

        $body = [
            'email'          => $subscriber->email,
            'includeListIds' => $this->listIds($subscriber),
            'templateId'     => $this->templateId,
            'redirectionUrl' => $this->redirectionUrl,
        ];

        if ($subscriber->fields !== []) {
            $body['attributes'] = $subscriber->fields;
        }

        $this->send('/contacts/doubleOptinConfirmation', $body);
    }

    /**
     * @return array<int, int>
     */
    protected function listIds(Subscriber $subscriber): array
    {
        foreach ($subscriber->groups as $group) {
            if (is_numeric($group) === false) {
                throw new ProviderException('Brevo: list groups must be numeric list IDs, not "' . $group . '"');
            }
        }

        return array_map('intval', $subscriber->groups);
    }

    protected function send(string $path, array $body): void
    {
        $response = $this->json('POST', $this->endpoint . $path, ['api-key' => $this->apiKey], $body, $this->timeout);

        if ($this->ok($response) === false) {
            $data = $response['data'];
            $this->fail('Brevo', $response, is_array($data) && isset($data['message']) ? trim(($data['code'] ?? '') . ' ' . $data['message']) : null);
        }
    }
}
