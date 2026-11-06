<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use TearoomOne\DoubleOptIn\Config;
use TearoomOne\DoubleOptIn\Providers\CallbackProvider;
use TearoomOne\DoubleOptIn\Providers\InfomaniakProvider;
use TearoomOne\DoubleOptIn\Providers\LogProvider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Providers\ProviderFactory;
use TearoomOne\DoubleOptIn\Subscriber;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class ProviderFactoryTest extends TestCase
{
    protected function make(array $options)
    {
        return (new ProviderFactory(new Config($this->app($options))))->make();
    }

    public function testWithoutAProviderItRefuses(): void
    {
        $this->expectException(ProviderException::class);
        $this->make(['provider' => null]);
    }

    public function testBuildsInfomaniakFromOptions(): void
    {
        $provider = $this->make(['provider' => 'infomaniak', 'infomaniak' => ['token' => 't', 'domain' => 5952]]);

        $this->assertInstanceOf(InfomaniakProvider::class, $provider);
    }

    public function testBuildsInfomaniakFromEnvironment(): void
    {
        $_ENV['INFOMANIAK_NEWSLETTER_TOKEN']  = 'env-token';
        $_ENV['INFOMANIAK_NEWSLETTER_DOMAIN'] = '5952';

        try {
            $this->assertInstanceOf(InfomaniakProvider::class, $this->make(['provider' => 'infomaniak']));
        } finally {
            unset($_ENV['INFOMANIAK_NEWSLETTER_TOKEN'], $_ENV['INFOMANIAK_NEWSLETTER_DOMAIN']);
        }
    }

    public function testInfomaniakWithoutCredentialsRefuses(): void
    {
        $this->expectException(ProviderException::class);
        $this->make(['provider' => 'infomaniak']);
    }

    public function testTheLogProviderWritesJsonLines(): void
    {
        $file     = $this->tempDir . '/logs/dry-run.log';
        $provider = $this->make(['provider' => 'log', 'log' => ['file' => $file]]);

        $this->assertInstanceOf(LogProvider::class, $provider);

        $provider->subscribe(new Subscriber('ada@example.org', [1], ['firstname' => 'Ada'], 'de'));
        $line = json_decode(trim(file_get_contents($file)), true);

        $this->assertSame('ada@example.org', $line['email']);
        $this->assertSame([1], $line['groups']);
        $this->assertSame(['firstname' => 'Ada'], $line['fields']);
    }

    public function testTheDryRunKeepsStateForTheManagePage(): void
    {
        $file     = $this->tempDir . '/logs/dry-run.log';
        $provider = $this->make(['provider' => 'log', 'log' => ['file' => $file]]);

        $this->assertNull($provider->find('ada@example.org'));

        $provider->subscribe(new Subscriber('ada@example.org', [1, 2]));
        $this->assertSame(['status' => 'active', 'groups' => [1, 2]], $provider->find('ADA@example.org'));

        $provider->manage(new Subscriber('ada@example.org', [3]), [1, 3]);
        $this->assertSame([2, 3], $provider->find('ada@example.org')['groups']);

        $provider->unsubscribe('ada@example.org');
        $this->assertSame('unsubscribed', $provider->find('ada@example.org')['status']);
    }

    public function testSitesCanRegisterProviders(): void
    {
        $provider = $this->make([
            'provider'  => 'custom',
            'custom'    => ['key' => 'abc'],
            'providers' => [
                'custom' => function (array $options) {
                    $this->assertSame(['key' => 'abc'], $options);
                    return new CallbackProvider(fn () => null);
                },
            ],
        ]);

        $this->assertInstanceOf(CallbackProvider::class, $provider);
    }

    public function testAcceptsAClosure(): void
    {
        $provider = $this->make(['provider' => fn () => new CallbackProvider(fn () => null)]);

        $this->assertInstanceOf(CallbackProvider::class, $provider);
    }

    public function testBuildsEveryBuiltInAdapterByName(): void
    {
        $cases = [
            'brevo'       => [\TearoomOne\DoubleOptIn\Providers\BrevoProvider::class, ['apiKey' => 'k']],
            'mailchimp'   => [\TearoomOne\DoubleOptIn\Providers\MailchimpProvider::class, ['apiKey' => 'k-us1', 'audience' => 'a']],
            'mailerlite'  => [\TearoomOne\DoubleOptIn\Providers\MailerLiteProvider::class, ['token' => 't']],
            'cleverreach' => [\TearoomOne\DoubleOptIn\Providers\CleverReachProvider::class, ['token' => 't']],
            'rapidmail'   => [\TearoomOne\DoubleOptIn\Providers\RapidmailProvider::class, ['username' => 'u', 'password' => 'p']],
            'http'        => [\TearoomOne\DoubleOptIn\Providers\HttpProvider::class, ['url' => 'https://hook.example']],
        ];

        foreach ($cases as $name => [$class, $options]) {
            $this->assertInstanceOf($class, $this->make(['provider' => $name, $name => $options]), $name);
        }
    }

    public function testUnknownNamesRefuse(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Unknown provider "sendgrid"');
        $this->make(['provider' => 'sendgrid']);
    }
}
