<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TearoomOne\DoubleOptIn\Providers\BrevoProvider;
use TearoomOne\DoubleOptIn\Providers\CleverReachProvider;
use TearoomOne\DoubleOptIn\Providers\MailchimpProvider;
use TearoomOne\DoubleOptIn\Providers\MailerLiteProvider;
use TearoomOne\DoubleOptIn\Providers\NeedsLists;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Providers\ProviderOptIn;
use TearoomOne\DoubleOptIn\Providers\RapidmailProvider;
use TearoomOne\DoubleOptIn\Subscriber;
use TearoomOne\DoubleOptIn\Tests\FakeHttp;

/**
 * Request shapes follow the documented APIs (checked 2026-11-05);
 * no test talks to a real account
 */
class ProvidersTest extends TestCase
{
    protected function subscriber(array $groups = [3, 7], array $fields = ['FNAME' => 'Ada']): Subscriber
    {
        return new Subscriber('Ada@Example.org', $groups, $fields, 'de', ['news', 'events'], 1700000000);
    }

    // Brevo

    public function testBrevoAddsAConfirmedContactToSeveralLists(): void
    {
        $http = new FakeHttp([[204, '']]);
        (new BrevoProvider(['apiKey' => 'xkeysib'], $http->client()))->subscribe($this->subscriber());

        $request = $http->requests[0];
        $this->assertSame('https://api.brevo.com/v3/contacts', $request['url']);
        $this->assertSame('xkeysib', $request['headers']['api-key']);
        $this->assertSame(['email' => 'Ada@Example.org', 'updateEnabled' => true, 'attributes' => ['FNAME' => 'Ada'], 'listIds' => [3, 7]], $request['body']);
    }

    public function testBrevoOwnDoubleOptInNeedsTemplateAndRedirect(): void
    {
        $this->assertStringContainsString('templateId', (new BrevoProvider(['apiKey' => 'k']))->optInProblem());

        $http     = new FakeHttp([[201, '{}']]);
        $provider = new BrevoProvider(['apiKey' => 'k', 'templateId' => 12, 'redirectionUrl' => 'https://example.com/thanks'], $http->client());
        $this->assertNull($provider->optInProblem());

        $provider->requestOptIn($this->subscriber());
        $this->assertSame('https://api.brevo.com/v3/contacts/doubleOptinConfirmation', $http->requests[0]['url']);
        $this->assertSame([
            'email'          => 'Ada@Example.org',
            'includeListIds' => [3, 7],
            'templateId'     => 12,
            'redirectionUrl' => 'https://example.com/thanks',
            'attributes'     => ['FNAME' => 'Ada'],
        ], $http->requests[0]['body']);
    }

    public function testBrevoReportsItsErrorCode(): void
    {
        $http = new FakeHttp([[400, '{"code":"invalid_parameter","message":"listIds is invalid"}']]);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Brevo (400): invalid_parameter listIds is invalid');
        (new BrevoProvider(['apiKey' => 'k'], $http->client()))->subscribe($this->subscriber());
    }

    public function testBrevoListsMustBeNumeric(): void
    {
        $this->expectExceptionMessage('numeric list IDs');
        (new BrevoProvider(['apiKey' => 'k'], (new FakeHttp())->client()))->subscribe($this->subscriber(['News']));
    }

    // Mailchimp

    public function testMailchimpPutsAConfirmedMemberWithInterests(): void
    {
        $http = new FakeHttp([[200, '{"status":"subscribed"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'list1'], $http->client()))->subscribe($this->subscriber(['int-a', 'int-b']));

        $request = $http->requests[0];
        $this->assertSame('PUT', $request['method']);
        $this->assertSame('https://us21.api.mailchimp.com/3.0/lists/list1/members/' . md5('ada@example.org'), $request['url']);
        $this->assertSame('Basic ' . base64_encode('double-opt-in:abc-us21'), $request['headers']['Authorization']);
        $this->assertSame([
            'email_address' => 'Ada@Example.org',
            'merge_fields'  => ['FNAME' => 'Ada'],
            'language'      => 'de',
            'interests'     => ['int-a' => true, 'int-b' => true],
            'status_if_new' => 'subscribed',
            'status'        => 'subscribed',
            'timestamp_opt' => '2023-11-14 22:13:20',
        ], $request['body']);
    }

    public function testMailchimpAddsTagsThroughTheTagsEndpoint(): void
    {
        $http = new FakeHttp([[200, '{"status":"subscribed"}'], [204, '']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l', 'groups' => 'tags'], $http->client()))->subscribe($this->subscriber(['News', 'Events']));

        $this->assertArrayNotHasKey('interests', $http->requests[0]['body']);
        $this->assertArrayNotHasKey('tags', $http->requests[0]['body']);

        $this->assertSame('POST', $http->requests[1]['method']);
        $this->assertSame('https://us21.api.mailchimp.com/3.0/lists/l/members/' . md5('ada@example.org') . '/tags', $http->requests[1]['url']);
        $this->assertSame(['tags' => [['name' => 'News', 'status' => 'active'], ['name' => 'Events', 'status' => 'active']]], $http->requests[1]['body']);
    }

    public function testNativeConsentFieldsCarryTheIp(): void
    {
        $subscriber = new Subscriber('ada@example.org', [5], [], 'de', [], 1700000000, '203.0.113.7');

        $http = new FakeHttp([[200, '{"status":"subscribed"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->subscribe($subscriber);
        $this->assertSame('203.0.113.7', $http->requests[0]['body']['ip_opt']);

        $http = new FakeHttp([[200, '{}']]);
        (new MailerLiteProvider(['token' => 't'], $http->client()))->subscribe($subscriber);
        $this->assertSame('203.0.113.7', $http->requests[0]['body']['optin_ip']);

        $http = new FakeHttp([[201, '{}']]);
        (new RapidmailProvider(['username' => 'u', 'password' => 'p'], $http->client()))->subscribe($subscriber);
        $this->assertSame('203.0.113.7', $http->requests[0]['body']['created_ip']);
    }

    public function testWithoutAnIpNoConsentFieldIsSent(): void
    {
        $http = new FakeHttp([[200, '{"status":"subscribed"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->subscribe($this->subscriber());

        $this->assertArrayNotHasKey('ip_opt', $http->requests[0]['body']);
    }

    public function testMailchimpOwnDoubleOptInUsesPending(): void
    {
        $http = new FakeHttp([[200, '{"status":"pending"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->requestOptIn($this->subscriber());

        $this->assertCount(1, $http->requests);
        $this->assertSame('pending', $http->requests[0]['body']['status_if_new']);
        $this->assertArrayNotHasKey('status', $http->requests[0]['body']);
    }

    public function testMailchimpAsksAnUnsubscribedMemberToConfirmAgain(): void
    {
        $http = new FakeHttp([[200, '{"status":"unsubscribed"}'], [200, '{"status":"pending"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->requestOptIn($this->subscriber());

        $this->assertCount(2, $http->requests);
        $this->assertSame('pending', $http->requests[1]['body']['status']);
    }

    public function testMailchimpFallsBackToPendingForComplianceState(): void
    {
        $http = new FakeHttp([[400, '{"title":"Member In Compliance State","status":400,"detail":"…"}'], [200, '{"status":"pending"}']]);
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->subscribe($this->subscriber());

        $this->assertSame('pending', $http->requests[1]['body']['status']);
    }

    public function testMailchimpReportsProblemJson(): void
    {
        $http = new FakeHttp([[401, '{"title":"API Key Invalid","status":401,"detail":"Your API key may be invalid"}']]);

        $this->expectExceptionMessage('Mailchimp (401): API Key Invalid: Your API key may be invalid');
        (new MailchimpProvider(['apiKey' => 'abc-us21', 'audience' => 'l'], $http->client()))->subscribe($this->subscriber());
    }

    public function testMailchimpNeedsAServer(): void
    {
        $this->expectExceptionMessage('mailchimp.server');
        new MailchimpProvider(['apiKey' => 'abc', 'audience' => 'l']);
    }

    // MailerLite

    public function testMailerLiteAddsAnActiveSubscriberToGroups(): void
    {
        $http = new FakeHttp([[201, '{"data":{}}']]);
        (new MailerLiteProvider(['token' => 'ml'], $http->client()))->subscribe($this->subscriber(['111', '222'], ['name' => 'Ada']));

        $request = $http->requests[0];
        $this->assertSame('https://connect.mailerlite.com/api/subscribers', $request['url']);
        $this->assertSame('Bearer ml', $request['headers']['Authorization']);
        $this->assertSame([
            'email'       => 'Ada@Example.org',
            'fields'      => ['name' => 'Ada'],
            'groups'      => ['111', '222'],
            'status'      => 'active',
            'opted_in_at' => '2023-11-14 22:13:20',
        ], $request['body']);
    }

    public function testMailerLiteOwnDoubleOptInIsUnconfirmed(): void
    {
        $http = new FakeHttp([[200, '{}']]);
        (new MailerLiteProvider(['token' => 'ml'], $http->client()))->requestOptIn($this->subscriber());

        $this->assertSame('unconfirmed', $http->requests[0]['body']['status']);
    }

    public function testMailerLiteReportsFieldErrors(): void
    {
        $http = new FakeHttp([[422, '{"message":"The given data was invalid.","errors":{"email":["The email must be valid."]}}']]);

        $this->expectExceptionMessage('MailerLite (422): The given data was invalid.; email: The email must be valid.');
        (new MailerLiteProvider(['token' => 'ml'], $http->client()))->subscribe($this->subscriber());
    }

    // CleverReach

    public function testCleverReachUpsertsOneGroupAtATime(): void
    {
        $http = new FakeHttp([[200, '[]']]);
        (new CleverReachProvider(['token' => 'cr'], $http->client()))->subscribe($this->subscriber([10, 20], ['firstname' => 'Ada']));

        $this->assertCount(2, $http->requests);
        $this->assertSame('https://rest.cleverreach.com/v3/groups/10/receivers/upsert', $http->requests[0]['url']);
        $this->assertSame('https://rest.cleverreach.com/v3/groups/20/receivers/upsert', $http->requests[1]['url']);
        $this->assertSame('Bearer cr', $http->requests[0]['headers']['Authorization']);

        $receiver = $http->requests[0]['body'][0];
        $this->assertSame('Ada@Example.org', $receiver['email']);
        $this->assertSame(1700000000, $receiver['activated']);
        $this->assertSame(0, $receiver['deactivated']);
        $this->assertSame(['firstname' => 'Ada'], $receiver['global_attributes']);
    }

    public function testCleverReachHasNoProviderModeAndNeedsLists(): void
    {
        $provider = new CleverReachProvider(['token' => 'cr']);

        $this->assertNotInstanceOf(ProviderOptIn::class, $provider);
        $this->assertInstanceOf(NeedsLists::class, $provider);
    }

    // rapidmail

    public function testRapidmailCreatesAnActiveRecipientPerList(): void
    {
        $http = new FakeHttp([[201, '{"id":1}']]);
        (new RapidmailProvider(['username' => 'u', 'password' => 'p'], $http->client()))->subscribe($this->subscriber([5, 6], ['firstname' => 'Ada']));

        $this->assertCount(2, $http->requests);
        $this->assertSame('https://apiv3.emailsys.net/recipients?send_activationmail=no', $http->requests[0]['url']);
        $this->assertSame('Basic ' . base64_encode('u:p'), $http->requests[0]['headers']['Authorization']);
        $this->assertSame(['firstname' => 'Ada', 'email' => 'Ada@Example.org', 'status' => 'active', 'recipientlist_id' => 5], $http->requests[0]['body']);
        $this->assertSame(6, $http->requests[1]['body']['recipientlist_id']);
    }

    public function testRapidmailUpdatesAnExistingRecipient(): void
    {
        $http = new FakeHttp([
            [409, '{"title":"Conflict"}'],
            [200, '{"_embedded":{"recipients":[{"id":99}]}}'],
            [200, '{"id":99}'],
        ]);
        (new RapidmailProvider(['username' => 'u', 'password' => 'p'], $http->client()))->subscribe($this->subscriber([5]));

        $this->assertCount(3, $http->requests);
        $this->assertSame('GET', $http->requests[1]['method']);
        $this->assertSame('https://apiv3.emailsys.net/recipients?recipientlist_id=5&email=Ada%40Example.org', $http->requests[1]['url']);
        $this->assertSame('PATCH', $http->requests[2]['method']);
        $this->assertSame('https://apiv3.emailsys.net/recipients/99', $http->requests[2]['url']);
        $this->assertSame('active', $http->requests[2]['body']['status']);
    }

    public function testRapidmailHasNoProviderModeAndNeedsLists(): void
    {
        $provider = new RapidmailProvider(['username' => 'u', 'password' => 'p']);

        $this->assertNotInstanceOf(ProviderOptIn::class, $provider);
        $this->assertInstanceOf(NeedsLists::class, $provider);
    }

    public function testMissingCredentialsNameTheOption(): void
    {
        $cases = [
            'brevo.apiKey'         => fn () => new BrevoProvider([]),
            'mailchimp.apiKey'     => fn () => new MailchimpProvider([]),
            'mailerlite.token'     => fn () => new MailerLiteProvider([]),
            'cleverreach.token'    => fn () => new CleverReachProvider([]),
            'rapidmail.username'   => fn () => new RapidmailProvider([]),
        ];

        foreach ($cases as $option => $make) {
            try {
                $make();
                $this->fail('Expected a ProviderException for ' . $option);
            } catch (ProviderException $e) {
                $this->assertStringContainsString($option, $e->getMessage());
            }
        }
    }
}
