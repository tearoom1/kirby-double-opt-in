<?php

namespace TearoomOne\DoubleOptIn\Tests;

use Kirby\Cms\App;
use Kirby\Email\Email;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\TestCase as BaseTestCase;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Providers\CallbackProvider;
use TearoomOne\DoubleOptIn\Subscriber;

abstract class TestCase extends BaseTestCase
{
    protected string $tempDir;

    /** @var array<int, Subscriber> subscribers the fake provider received */
    protected array $subscribed = [];

    protected mixed $initialErrorHandler = null;
    protected mixed $initialExceptionHandler = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Kirby registers its own handlers; restore PHPUnit's after each test
        $this->initialErrorHandler     = $this->currentErrorHandler();
        $this->initialExceptionHandler = $this->currentExceptionHandler();

        // Canonical path avoids the macOS /var → /private/var symlink
        $this->tempDir = realpath(sys_get_temp_dir()) . '/kirby-doi-test-' . uniqid();
        Dir::make($this->tempDir . '/content');

        // Collect mails instead of sending them
        Email::$debug  = true;
        Email::$emails = [];

        $this->subscribed = [];
    }

    protected function tearDown(): void
    {
        Dir::remove($this->tempDir);
        Email::$emails = [];
        \TearoomOne\DoubleOptIn\Assets::reset();

        // App::destroy() would also drop the plugin registration
        while ($this->currentErrorHandler() !== $this->initialErrorHandler) {
            restore_error_handler();
        }

        while ($this->currentExceptionHandler() !== $this->initialExceptionHandler) {
            restore_exception_handler();
        }

        parent::tearDown();
    }

    protected function currentErrorHandler(): mixed
    {
        $handler = set_error_handler(static fn () => false);
        restore_error_handler();

        return $handler;
    }

    protected function currentExceptionHandler(): mixed
    {
        $handler = set_exception_handler(static fn () => null);
        restore_exception_handler();

        return $handler;
    }

    /**
     * A Kirby app with two lists, one extra field and a fake provider
     */
    protected function app(array $options = [], array $props = []): App
    {
        $defaults = [
            'provider' => new CallbackProvider(function (Subscriber $subscriber) {
                $this->subscribed[] = $subscriber;
            }),
            'lists' => [
                'news'   => ['label' => ['en' => 'News', 'de' => 'Neuigkeiten'], 'group' => 1234],
                'events' => ['label' => 'Events', 'group' => 'Events group'],
            ],
            'fields' => [
                'firstname' => ['key' => 'firstname'],
                'place'     => ['key' => 'city', 'required' => true],
            ],
            'from'       => 'newsletter@example.com',
            'minSeconds' => 0,
            'storage'    => $this->tempDir . '/pending',
        ];

        $kirby = new App(array_replace_recursive([
            'roots' => [
                'index'   => $this->tempDir,
                'content' => $this->tempDir . '/content',
                'cache'   => $this->tempDir . '/cache',
                'logs'    => $this->tempDir . '/logs',
            ],
            'urls' => [
                'index' => 'https://example.com',
            ],
            'site' => [
                'content' => ['title' => 'Example Site'],
            ],
            'options' => [
                'tearoom1.double-opt-in' => array_replace($defaults, $options),
            ],
        ], $props));

        return $kirby;
    }

    protected function optIn(array $options = [], array $props = []): OptIn
    {
        return new OptIn($this->app($options, $props));
    }

    /**
     * The token from the link in the last confirmation mail
     */
    protected function tokenFromLastMail(): string
    {
        $mail = end(Email::$emails);
        $this->assertNotFalse($mail, 'No mail was sent');
        preg_match('!(?:/double-opt-in/confirm/|doi_confirm=)([a-f0-9]{64})!', $mail->body()->text(), $match);
        $this->assertNotEmpty($match, 'No confirmation link in the mail');

        return $match[1];
    }

    protected function validInput(array $overrides = []): array
    {
        return array_replace([
            'email'     => 'ada@example.org',
            'lists'     => ['news', 'events'],
            'firstname' => 'Ada',
            'place'     => 'Bern',
        ], $overrides);
    }
}
