<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TearoomOne\DoubleOptIn\Providers\HttpProvider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Subscriber;
use TearoomOne\DoubleOptIn\Tests\FakeHttp;

class HttpProviderTest extends TestCase
{
    protected function subscriber(): Subscriber
    {
        return new Subscriber('ada@example.org', [12, 'Events'], ['FNAME' => 'Ada'], 'de', ['news', 'events'], 1700000000);
    }

    public function testSendsTheDefaultJsonBody(): void
    {
        $http = new FakeHttp();
        (new HttpProvider(['url' => 'https://hook.example/abc'], $http->client()))->subscribe($this->subscriber());

        $request = $http->requests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://hook.example/abc', $request['url']);
        $this->assertSame('application/json', $request['headers']['Content-Type']);
        $this->assertSame([
            'email'       => 'ada@example.org',
            'groups'      => [12, 'Events'],
            'lists'       => ['news', 'events'],
            'fields'      => ['FNAME' => 'Ada'],
            'language'    => 'de',
            'confirmed'   => true,
            'confirmedAt' => 1700000000,
        ], $request['body']);
    }

    public function testFillsACustomTemplateWithTypesAndText(): void
    {
        $http = new FakeHttp();
        $provider = new HttpProvider([
            'url'     => 'https://api.example/lists/{group}/members?lang={language}',
            'method'  => 'PUT',
            'headers' => ['Authorization' => 'Bearer secret', 'X-Mail' => '{email}'],
            'body'    => [
                'contact'   => ['address' => '{email}', 'name' => '{fields.FNAME}', 'city' => '{fields.CITY}'],
                'note'      => 'Signed up in {language} for {lists}',
                'confirmed' => '{confirmed}',
                'fixed'     => 5,
            ],
            'perGroup' => true,
        ], $http->client());

        $provider->subscribe($this->subscriber());

        $this->assertCount(2, $http->requests);
        $this->assertSame('https://api.example/lists/12/members?lang=de', $http->requests[0]['url']);
        $this->assertSame('https://api.example/lists/Events/members?lang=de', $http->requests[1]['url']);
        $this->assertSame('PUT', $http->requests[0]['method']);
        $this->assertSame('Bearer secret', $http->requests[0]['headers']['Authorization']);
        $this->assertSame('ada@example.org', $http->requests[0]['headers']['X-Mail']);
        $this->assertSame([
            'contact'   => ['address' => 'ada@example.org', 'name' => 'Ada', 'city' => null],
            'note'      => 'Signed up in de for ["news","events"]',
            'confirmed' => true,
            'fixed'     => 5,
        ], $http->requests[0]['body']);
    }

    public function testTheIpPlaceholder(): void
    {
        $http = new FakeHttp();
        (new HttpProvider(['url' => 'https://hook.example', 'body' => ['ip' => '{ip}']], $http->client()))
            ->subscribe(new Subscriber('ada@example.org', [], [], 'de', [], 1700000000, '203.0.113.7'));

        $this->assertSame(['ip' => '203.0.113.7'], $http->requests[0]['body']);
    }

    public function testCanSendForms(): void
    {
        $http = new FakeHttp();
        (new HttpProvider(['url' => 'https://hook.example', 'format' => 'form', 'body' => ['mail' => '{email}', 'ok' => '{confirmed}']], $http->client()))
            ->subscribe($this->subscriber());

        $this->assertSame('mail=ada%40example.org&ok=1', $http->requests[0]['raw']);
        $this->assertSame('application/x-www-form-urlencoded', $http->requests[0]['headers']['Content-Type']);
    }

    public function testProviderModeSendsConfirmedFalseOnlyWhenAllowed(): void
    {
        $http     = new FakeHttp();
        $provider = new HttpProvider(['url' => 'https://hook.example'], $http->client());
        $this->assertNotNull($provider->optInProblem());

        $provider = new HttpProvider(['url' => 'https://hook.example', 'doi' => true], $http->client());
        $this->assertNull($provider->optInProblem());

        $provider->requestOptIn(new Subscriber('ada@example.org'));
        $this->assertFalse($http->requests[0]['body']['confirmed']);
    }

    public function testErrorsCarryTheStatus(): void
    {
        $http = new FakeHttp([[500, 'Scenario failed']]);

        try {
            (new HttpProvider(['url' => 'https://hook.example'], $http->client()))->subscribe($this->subscriber());
            $this->fail('Expected a ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->temporary);
            $this->assertStringContainsString('Scenario failed', $e->getMessage());
        }
    }

    public function testRequiresAUrl(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('http.url');
        new HttpProvider([]);
    }
}
