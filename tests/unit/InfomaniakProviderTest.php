<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TearoomOne\DoubleOptIn\Providers\HttpClient;
use TearoomOne\DoubleOptIn\Providers\InfomaniakProvider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Subscriber;
use TearoomOne\DoubleOptIn\Tests\FakeHttp;

/**
 * The flow follows a real test against an Infomaniak account (2026-11-06):
 * groups sent with POST or PUT replace the existing ones
 */
class InfomaniakProviderTest extends TestCase
{
    protected function provider(FakeHttp $http): InfomaniakProvider
    {
        return new InfomaniakProvider('secret-token', 5952, $http->client(), timeout: 7);
    }

    protected function subscriber(array $groups = [1234, 'Events'], int|null $confirmedAt = 1700000000): Subscriber
    {
        return new Subscriber('ada@example.org', $groups, ['firstname' => 'Ada', 'city' => 'Bern'], 'de', [], $confirmedAt);
    }

    /**
     * Answers for POST (create or update), GET (current state) and PUT
     */
    protected function http(array $groups = [], string $status = 'active', array|null $fields = null): FakeHttp
    {
        // By default the stored fields equal those of the new signup
        $fields ??= ['firstname' => 'Ada', 'city' => 'Bern'];

        return new FakeHttp([
            [201, ['result' => 'success', 'data' => ['id' => 77, 'email' => 'ada@example.org', 'status' => $status]]],
            [200, ['result' => 'success', 'data' => [
                'id'     => 77,
                'status' => $status,
                'groups' => array_map(fn ($id) => ['id' => $id, 'name' => 'G' . $id], $groups),
                'fields' => array_map(fn ($key, $value) => ['id' => crc32($key), 'name' => ucfirst($key), 'key' => $key, 'value' => $value], array_keys($fields), $fields),
            ]]],
            [200, ['result' => 'success', 'data' => ['id' => 77]]],
        ]);
    }

    public function testCreatesWithTheEmailOnly(): void
    {
        $http = $this->http();
        $this->provider($http)->subscribe($this->subscriber());

        $post = $http->requests[0];
        $this->assertSame('POST', $post['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers', $post['url']);
        $this->assertSame('Bearer secret-token', $post['headers']['Authorization']);
        $this->assertSame(['email' => 'ada@example.org'], $post['body']);

        $get = $http->requests[1];
        $this->assertSame('GET', $get['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers/77?with=groups,fields', $get['url']);
    }

    public function testASecondSignupWithoutAFirstNameKeepsTheStoredOne(): void
    {
        $http = $this->http([5], 'active', ['firstname' => 'Vor', 'optin-date' => '2026-11-05 10:00:00']);
        $this->provider($http)->subscribe(new Subscriber('ada@example.org', [6], ['optin-date' => '2026-11-06 09:00:00', 'optin-ip' => '203.0.113.7'], 'de', [], 1700000000));

        $this->assertSame([
            'groups' => [5, 6],
            'fields' => ['firstname' => 'Vor', 'optin-date' => '2026-11-06 09:00:00', 'optin-ip' => '203.0.113.7'],
        ], $http->requests[2]['body']);
    }

    public function testASecondSignupWithANewFirstNameReplacesIt(): void
    {
        $http = $this->http([5], 'active', ['firstname' => 'Vor', 'city' => 'Bern']);
        $this->provider($http)->subscribe(new Subscriber('ada@example.org', [5], ['firstname' => 'Neu'], 'de', [], 1700000000));

        $this->assertSame(['fields' => ['firstname' => 'Neu', 'city' => 'Bern']], $http->requests[2]['body']);
    }

    public function testEmptyNewValuesNeverOverwrite(): void
    {
        $http = $this->http([5], 'active', ['firstname' => 'Vor']);
        $this->provider($http)->subscribe(new Subscriber('ada@example.org', [5], ['firstname' => ''], 'de', [], 1700000000));

        $this->assertCount(2, $http->requests);
    }

    public function testLoadsFieldsSeparatelyWhenTheCombinedRequestLeavesThemOut(): void
    {
        $http = new FakeHttp([
            [201, ['data' => ['id' => 77]]],
            [200, ['data' => ['id' => 77, 'status' => 'active', 'groups' => [['id' => 5]]]]],
            [200, ['data' => ['id' => 77, 'fields' => [['key' => 'firstname', 'value' => 'Vor']]]]],
            [200, ['data' => []]],
        ]);
        $this->provider($http)->subscribe(new Subscriber('ada@example.org', [6], [], 'de', [], 1700000000));

        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers/77?with=fields', $http->requests[2]['url']);
        $this->assertSame(['groups' => [5, 6]], $http->requests[3]['body']);
    }

    public function testAddsGroupsToTheExistingOnes(): void
    {
        $http = $this->http([5, 1234]);
        $this->provider($http)->subscribe($this->subscriber());

        $put = $http->requests[2];
        $this->assertSame('PUT', $put['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers/77', $put['url']);

        // The existing group 5 stays; 1234 is not sent twice; unchanged fields stay out of the PUT
        $this->assertSame(['groups' => [5, 1234, 'Events']], $put['body']);
    }

    public function testSkipsTheUpdateWhenNothingChanges(): void
    {
        $http = $this->http([1234, 9]);
        $this->provider($http)->subscribe($this->subscriber([1234]));

        $this->assertCount(2, $http->requests);
    }

    public function testReactivatesAnUnsubscribedPersonWhoConfirmedByMail(): void
    {
        $http = $this->http([1234], 'unsubscribed');
        $this->provider($http)->subscribe($this->subscriber([1234]));

        $this->assertSame(['status' => 'active'], $http->requests[2]['body']);
    }

    public function testDoesNotReactivateWithoutAConfirmation(): void
    {
        $http = $this->http([], 'unsubscribed');
        $this->provider($http)->subscribe($this->subscriber([1234], null));

        $this->assertSame(['groups' => [1234]], $http->requests[2]['body']);
    }

    public function testLeavesBouncedAndJunkAlone(): void
    {
        foreach (['bounced', 'junk'] as $status) {
            $http = $this->http([1234], $status);
            $this->provider($http)->subscribe($this->subscriber([1234]));

            $this->assertCount(2, $http->requests, $status);
        }
    }

    public function testCanReadAndUpdateASubscriber(): void
    {
        // The same requests a manage page can use later
        $http2 = new FakeHttp([[200, ['data' => ['id' => 77, 'groups' => [['id' => 3]], 'fields' => []]]], [200, ['data' => []]]]);
        $provider = $this->provider($http2);

        $this->assertSame([['id' => 3]], $provider->subscriber(77)['groups']);
        $provider->updateSubscriber(77, ['groups' => [3, 4]]);
        $this->assertSame(['groups' => [3, 4]], $http2->requests[1]['body']);
    }

    // Manage page

    protected function found(int|null $id = 77): array
    {
        return [200, ['result' => 'success', 'data' => $id === null ? [['id' => 5, 'email' => 'ada.other@example.org']] : [['id' => 5, 'email' => 'ada.other@example.org'], ['id' => $id, 'email' => 'Ada@Example.org']]]];
    }

    protected function current(array $groups, string $status = 'active', array $fields = []): array
    {
        return [200, ['data' => [
            'id'     => 77,
            'status' => $status,
            'groups' => array_map(fn ($id) => ['id' => $id, 'name' => 'G' . $id], $groups),
            'fields' => array_map(fn ($key, $value) => ['key' => $key, 'value' => $value], array_keys($fields), $fields),
        ]]];
    }

    public function testFindLooksUpWithoutCreating(): void
    {
        $http = new FakeHttp([$this->found(), $this->current([3, 4], 'active')]);
        $found = $this->provider($http)->find('ada@example.org');

        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers/filter?per_page=50', $http->requests[0]['url']);
        $this->assertSame(['filter' => ['search' => 'ada@example.org', 'status' => 'all']], $http->requests[0]['body']);
        $this->assertSame(['status' => 'active', 'groups' => [3, 'G3', 4, 'G4']], $found);

        // Never POST /subscribers, which would create the address
        foreach ($http->requests as $request) {
            $this->assertStringEndsNotWith('/subscribers', $request['url']);
        }
    }

    public function testFindReturnsNullForAnUnknownAddress(): void
    {
        $http = new FakeHttp([$this->found(null)]);

        $this->assertNull($this->provider($http)->find('ada@example.org'));
        $this->assertCount(1, $http->requests);
    }

    public function testManageSetsOfferedGroupsAndKeepsTheOthers(): void
    {
        $http = new FakeHttp([$this->found(), $this->current([3, 4, 9], 'active', ['firstname' => 'Vor']), [200, ['data' => []]]]);
        $this->provider($http)->manage(new Subscriber('ada@example.org', [4, 5], [], 'de', [], 1700000000), [3, 4, 5]);

        // 3 offered and not chosen: removed; 9 not offered: kept; 5 chosen: added; fields unchanged
        $this->assertSame(['groups' => [4, 9, 5]], $http->requests[2]['body']);
    }

    public function testManageReactivatesWhenListsAreChosenAndKeepsFields(): void
    {
        $http = new FakeHttp([$this->found(), $this->current([9], 'unsubscribed', ['firstname' => 'Vor']), [200, ['data' => []]]]);
        $this->provider($http)->manage(new Subscriber('ada@example.org', [4], ['optin-ip' => '203.0.113.7'], 'de', [], 1700000000), [4]);

        $this->assertSame([
            'groups' => [9, 4],
            'fields' => ['firstname' => 'Vor', 'optin-ip' => '203.0.113.7'],
            'status' => 'active',
        ], $http->requests[2]['body']);
    }

    public function testManageCreatesAnUnknownAddress(): void
    {
        $http = new FakeHttp([$this->found(null), [201, ['data' => ['id' => 77]]], $this->current([], 'active'), [200, ['data' => []]]]);
        $this->provider($http)->manage(new Subscriber('ada@example.org', [4], [], 'de', [], 1700000000), [4]);

        $this->assertSame(['email' => 'ada@example.org'], $http->requests[1]['body']);
        $this->assertSame(['groups' => [4]], $http->requests[3]['body']);
    }

    public function testUnsubscribeSetsTheStatusAndLeavesGroups(): void
    {
        $http = new FakeHttp([$this->found(), [200, ['data' => []]]]);
        $this->provider($http)->unsubscribe('ada@example.org');

        $this->assertSame('PUT', $http->requests[1]['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers/77', $http->requests[1]['url']);
        $this->assertSame(['status' => 'unsubscribed'], $http->requests[1]['body']);
    }

    public function testUnsubscribeLeavesAnUnknownAddressAlone(): void
    {
        $http = new FakeHttp([$this->found(null)]);
        $this->provider($http)->unsubscribe('ada@example.org');

        $this->assertCount(1, $http->requests);
    }

    public function testReportsValidationErrorsAsPermanent(): void
    {
        $body = '{"result":"error","error":{"code":"validation_failed","description":"Validation failed","errors":[{"code":"email_invalid","description":"The email must be a valid email address."}]}}';

        try {
            $this->provider(new FakeHttp([[422, $body]]))->subscribe($this->subscriber());
            $this->fail('Expected a ProviderException');
        } catch (ProviderException $e) {
            $this->assertFalse($e->temporary);
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('POST /subscribers', $e->getMessage());
            $this->assertStringContainsString('validation_failed', $e->getMessage());
            $this->assertStringContainsString('The email must be a valid email address.', $e->getMessage());
        }
    }

    public function testAFailingUpdateIsReported(): void
    {
        $http = new FakeHttp([
            [201, ['data' => ['id' => 77]]],
            [200, ['data' => ['id' => 77, 'status' => 'active', 'groups' => [], 'fields' => []]]],
            [500, ['result' => 'error', 'error' => ['code' => 'unexpected_error', 'description' => 'Oops']]],
        ]);

        try {
            $this->provider($http)->subscribe($this->subscriber());
            $this->fail('Expected a ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->temporary);
            $this->assertStringContainsString('PUT /subscribers/77', $e->getMessage());
        }
    }

    public function testAnAnswerWithoutIdIsAnError(): void
    {
        $this->expectExceptionMessage('no subscriber id');
        $this->provider(new FakeHttp([[201, ['result' => 'success', 'data' => []]]]))->subscribe($this->subscriber());
    }

    public function testServerErrorsAndRateLimitsAreTemporary(): void
    {
        foreach ([500, 503, 429] as $status) {
            try {
                $this->provider(new FakeHttp([[$status, 'Bad gateway']]))->subscribe($this->subscriber());
                $this->fail('Expected a ProviderException');
            } catch (ProviderException $e) {
                $this->assertTrue($e->temporary, (string)$status);
                $this->assertStringContainsString('Bad gateway', $e->getMessage());
            }
        }
    }

    public function testAnErrorResultInA200IsStillAnError(): void
    {
        $this->expectException(ProviderException::class);
        $this->provider(new FakeHttp([[200, '{"result":"error","error":{"code":"x","description":"y"}}']]))->subscribe($this->subscriber());
    }

    public function testNetworkErrorsAreTemporary(): void
    {
        $http = new HttpClient(function () {
            throw new ProviderException('Request failed: timeout', temporary: true);
        });

        try {
            (new InfomaniakProvider('t', 1, $http))->subscribe($this->subscriber());
            $this->fail('Expected a ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->temporary);
        }
    }

    public function testRequiresATokenAndANumericDomain(): void
    {
        foreach ([['', 5952], ['token', 'example.com'], ['token', '']] as [$token, $domain]) {
            try {
                new InfomaniakProvider($token, $domain);
                $this->fail('Expected a ProviderException');
            } catch (ProviderException $e) {
                $this->assertStringContainsString('Infomaniak', $e->getMessage());
            }
        }
    }
}
