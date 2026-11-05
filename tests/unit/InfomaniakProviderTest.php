<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TearoomOne\DoubleOptIn\Providers\HttpClient;
use TearoomOne\DoubleOptIn\Providers\InfomaniakProvider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Subscriber;

class InfomaniakProviderTest extends TestCase
{
    /** @var array<int, array> requests the fake transport received */
    protected array $requests = [];

    protected function provider(int $status, string $body, string|int $domain = 5952): InfomaniakProvider
    {
        $http = new HttpClient(function (string $method, string $url, array $headers, string|null $body2, int $timeout) use ($status, $body) {
            $this->requests[] = compact('method', 'url', 'headers', 'timeout') + ['body' => json_decode($body2, true)];

            return ['status' => $status, 'body' => $body];
        });

        return new InfomaniakProvider('secret-token', $domain, $http, timeout: 7);
    }

    protected function subscriber(): Subscriber
    {
        return new Subscriber('ada@example.org', [1234, '42', 'Events'], ['firstname' => 'Ada', 'city' => 'Bern'], 'de');
    }

    public function testPostsTheSubscriberWithGroupsAndFields(): void
    {
        $this->provider(201, '{"result":"success","data":{"id":1,"email":"ada@example.org","status":"active"}}')
            ->subscribe($this->subscriber());

        $this->assertCount(1, $this->requests);
        $request = $this->requests[0];

        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://api.infomaniak.com/1/newsletters/5952/subscribers', $request['url']);
        $this->assertSame('Bearer secret-token', $request['headers']['Authorization']);
        $this->assertSame('application/json', $request['headers']['Content-Type']);
        $this->assertSame(7, $request['timeout']);
        $this->assertSame([
            'email'  => 'ada@example.org',
            'fields' => ['firstname' => 'Ada', 'city' => 'Bern'],
            'groups' => [1234, 42, 'Events'],
        ], $request['body']);
    }

    public function testLeavesOutEmptyFieldsAndGroups(): void
    {
        $this->provider(200, '{"result":"success"}')->subscribe(new Subscriber('ada@example.org'));

        $this->assertSame(['email' => 'ada@example.org'], $this->requests[0]['body']);
    }

    public function testReportsValidationErrorsAsPermanent(): void
    {
        $body = '{"result":"error","error":{"code":"validation_failed","description":"Validation failed","errors":[{"code":"email_invalid","description":"The email must be a valid email address."}]}}';

        try {
            $this->provider(422, $body)->subscribe($this->subscriber());
            $this->fail('Expected a ProviderException');
        } catch (ProviderException $e) {
            $this->assertFalse($e->temporary);
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('validation_failed', $e->getMessage());
            $this->assertStringContainsString('The email must be a valid email address.', $e->getMessage());
        }
    }

    public function testReportsAuthErrors(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessageMatches('/401.*not_authorized/');

        $this->provider(401, '{"result":"error","error":{"code":"not_authorized","description":"Unauthorized"}}')
            ->subscribe($this->subscriber());
    }

    public function testServerErrorsAndRateLimitsAreTemporary(): void
    {
        foreach ([500, 503, 429] as $status) {
            try {
                $this->provider($status, 'Bad gateway')->subscribe($this->subscriber());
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

        $this->provider(200, '{"result":"error","error":{"code":"x","description":"y"}}')->subscribe($this->subscriber());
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
