<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Kirby\Cms\App;
use Kirby\Email\Email;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class RoutesTest extends TestCase
{
    protected function post(string $path, array $body = [], array $options = []): \Kirby\Http\Response
    {
        $app = $this->app($options, [
            'request' => ['method' => 'POST', 'body' => $body],
        ]);

        return $app->call($path, 'POST');
    }

    protected function get(string $path, array $options = []): \Kirby\Http\Response
    {
        parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
        $path = strtok($path, '?');

        return $this->app($options, ['request' => ['method' => 'GET', 'query' => $query]])->call($path, 'GET');
    }

    public function testTheFormRedirectsBackWithTheState(): void
    {
        $response = $this->post('double-opt-in/subscribe', $this->validInput([
            'doi_return' => 'https://example.com/newsletter',
            'doi_anchor' => 'signup',
        ]));

        $this->assertSame(303, $response->code());
        $this->assertSame('https://example.com/newsletter?doi=sent#signup', $response->header('Location'));
        $this->assertCount(1, Email::$emails);
    }

    public function testInvalidFieldsTravelInTheQuery(): void
    {
        $response = $this->post('double-opt-in/subscribe', $this->validInput([
            'email'      => 'nope',
            'doi_return' => '/newsletter',
        ]));

        $this->assertSame('https://example.com/newsletter?doi=invalid&doi_fields=email', $response->header('Location'));
    }

    public function testForeignReturnUrlsFallBackToTheHomePage(): void
    {
        $response = $this->post('double-opt-in/subscribe', $this->validInput([
            'doi_return' => 'https://evil.example/',
            'doi_anchor' => '"><script>',
        ]));

        $this->assertSame('https://example.com?doi=sent', $response->header('Location'));
    }

    public function testAnswersJsonForScripts(): void
    {
        // Kirby reads request headers from the server globals
        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        try {
            $response = $this->post('double-opt-in/subscribe', $this->validInput(['email' => 'x']));
        } finally {
            unset($_SERVER['HTTP_ACCEPT']);
        }

        $this->assertSame(422, $response->code());
        $data = json_decode($response->body(), true);
        $this->assertFalse($data['ok']);
        $this->assertSame('invalid', $data['state']);
        $this->assertSame('Please check the marked fields.', $data['message']);
        $this->assertArrayHasKey('email', $data['errors']);
    }

    public function testTheLinkShowsAConfirmButtonAndConfirmsNothing(): void
    {
        $token    = $this->pendingToken();
        $response = $this->get('double-opt-in/confirm/' . $token);
        $body     = html_entity_decode($response->body());

        $this->assertSame(200, $response->code());
        $this->assertStringContainsString('<form method="post" action="https://example.com/double-opt-in/confirm/' . $token . '"', $body);
        $this->assertStringContainsString('Confirm subscription', $body);
        $this->assertStringContainsString('News', $body);
        $this->assertSame('no-store', $response->header('Cache-Control'));
        $this->assertSame([], $this->subscribed);
    }

    public function testTheNoScriptButtonConfirmsAndGoesBackToTheFormPage(): void
    {
        $token    = $this->pendingToken();
        $response = $this->post('double-opt-in/confirm/' . $token);

        $this->assertSame(303, $response->code());
        $this->assertSame('https://example.com/newsletter?doi=confirmed#nl', $response->header('Location'));
        $this->assertCount(1, $this->subscribed);
    }

    public function testTheScriptGetsJsonForTheConfirmation(): void
    {
        $token = $this->pendingToken();

        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        try {
            $first  = $this->post('double-opt-in/confirm/' . $token);
            $second = $this->post('double-opt-in/confirm/' . $token);
            $wrong  = $this->post('double-opt-in/confirm/' . str_repeat('c', 64));
        } finally {
            unset($_SERVER['HTTP_ACCEPT']);
        }

        $this->assertSame(200, $first->code());
        $this->assertSame(['ok' => true, 'state' => 'confirmed', 'errors' => [], 'message' => 'Thank you, your subscription is confirmed.'], json_decode($first->body(), true));
        $this->assertSame('already', json_decode($second->body(), true)['state']);
        $this->assertSame(410, $wrong->code());
        $this->assertSame('expired', json_decode($wrong->body(), true)['state']);
        $this->assertCount(1, $this->subscribed);
    }

    public function testWithoutAFormPageTheFallbackStatusPageIsUsed(): void
    {
        (new OptIn($this->app()))->request($this->validInput(['lists' => ['news']]));
        $response = $this->post('double-opt-in/confirm/' . $this->tokenFromLastMail());

        $this->assertSame('https://example.com/double-opt-in/status/confirmed?lang=en', $response->header('Location'));
    }

    public function testTheStatusPageCanBeReloaded(): void
    {
        $response = $this->get('double-opt-in/status/confirmed?lang=en&return=%2Fnewsletter');
        $body     = html_entity_decode($response->body());

        $this->assertSame(200, $response->code());
        $this->assertStringContainsString('Your subscription is confirmed.', $body);
        $this->assertStringContainsString('href="/newsletter"', $body);

        $this->assertStringContainsString('Already confirmed', $this->get('double-opt-in/status/already')->body());
    }

    public function testTheStatusPageIgnoresForeignReturnUrls(): void
    {
        $body = html_entity_decode($this->get('double-opt-in/status/confirmed?return=https%3A%2F%2Fevil.example')->body());

        $this->assertStringNotContainsString('evil.example', $body);
        $this->assertStringContainsString('href="https://example.com"', $body);
    }

    public function testDirectConfirmationOnGetIfConfigured(): void
    {
        $token = $this->pendingToken();
        $this->get('double-opt-in/confirm/' . $token, ['confirmStep' => 'direct']);

        $this->assertCount(1, $this->subscribed);
    }

    public function testAnUnknownTokenShowsTheExpiredPage(): void
    {
        $response = $this->get('double-opt-in/confirm/' . str_repeat('a', 64));
        $this->assertSame(303, $response->code());
        $this->assertStringContainsString('/double-opt-in/status/expired', $response->header('Location'));

        $response = $this->get('double-opt-in/status/expired');
        $this->assertSame(410, $response->code());
        $this->assertStringContainsString('Link no longer valid', $response->body());
    }

    public function testFinalStatesCanRedirectToAPage(): void
    {
        $token    = $this->pendingToken();
        $response = $this->post('double-opt-in/confirm/' . $token, options: ['page' => 'newsletter'] + $this->pageProps());

        $this->assertSame(303, $response->code());
        $this->assertSame('https://example.com/newsletter?doi=confirmed', $response->header('Location'));
    }

    public function testTheRoutePrefixIsConfigurable(): void
    {
        $app = $this->app(['route' => 'newsletter-signup'], [
            'request' => ['method' => 'POST', 'body' => $this->validInput()],
        ]);

        $this->assertSame(303, $app->call('newsletter-signup/subscribe', 'POST')->code());
        $this->assertStringContainsString('/newsletter-signup/confirm/', Email::$emails[0]->body()->text());
    }

    public function testTheFormSnippetRenders(): void
    {
        $app  = $this->app();
        $html = html_entity_decode($app->snippet('double-opt-in/form', ['id' => 'nl'], true));

        $this->assertStringContainsString('action="https://example.com/double-opt-in/subscribe"', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="lists[]" value="news"', $html);
        $this->assertStringContainsString('name="lists[]" value="events"', $html);
        $this->assertStringContainsString('name="place"', $html);
        $this->assertMatchesRegularExpression('/name="doi_time" value="\d+\.[a-f0-9]{64}"/', $html);
        $this->assertStringContainsString('name="website"', $html);
    }

    /**
     * A pending signup created through the service, with its token
     */
    protected function pendingToken(): string
    {
        (new OptIn($this->app()))->request($this->validInput(['lists' => ['news']]), ['returnUrl' => '/newsletter', 'anchor' => 'nl']);

        return $this->tokenFromLastMail();
    }

    protected function pageProps(): array
    {
        return [];
    }

    protected function app(array $options = [], array $props = []): App
    {
        // A newsletter page for the `page` option
        return parent::app($options, array_replace_recursive([
            'site' => ['children' => [['slug' => 'newsletter']]],
        ], $props));
    }
}
