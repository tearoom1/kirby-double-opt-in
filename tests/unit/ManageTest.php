<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Kirby\Cms\App;
use Kirby\Email\Email;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Signup;
use TearoomOne\DoubleOptIn\Tests\FakeManager;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class ManageTest extends TestCase
{
    protected FakeManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = new FakeManager();
    }

    protected function manageApp(array $options = [], array $props = []): App
    {
        return $this->app(['provider' => $this->manager, ...$options], array_replace_recursive([
            'site' => ['children' => [['slug' => 'newsletter']]],
        ], $props));
    }

    protected function manage(array $options = []): OptIn
    {
        return new OptIn($this->manageApp($options));
    }

    protected function ask(OptIn $optIn, string $email = 'ada@example.org', array $extra = [])
    {
        return $optIn->requestManageLink(['email' => $email, 'doi_return' => '/newsletter', 'doi_anchor' => 'manage', 'doi_lang' => 'en', ...$extra]);
    }

    protected function tokenFromManageMail(): string
    {
        $mail = end(Email::$emails);
        $this->assertNotFalse($mail, 'No mail was sent');
        preg_match('!doi_manage=([a-f0-9]{64})!', $mail->body()->text(), $match);
        $this->assertNotEmpty($match, 'No manage link in the mail');

        return $match[1];
    }

    protected function token(OptIn $optIn, string $email = 'ada@example.org', int|null $createdAt = null): string
    {
        return $optIn->manageStore->create(new Signup($email, [], [], 'en', '/newsletter', $createdAt ?? time(), 'manage'));
    }

    // Asking for the link

    public function testSendsALinkBackToThePage(): void
    {
        $result = $this->ask($this->manage());

        $this->assertSame('manage-sent', $result->state);
        $this->assertSame('ada@example.org', $result->email);
        $this->assertCount(1, Email::$emails);

        $mail = Email::$emails[0];
        $this->assertSame(['ada@example.org'], array_keys($mail->to()));
        $this->assertStringContainsString('Manage your newsletter subscription', $mail->subject());
        $this->assertMatchesRegularExpression('!https://example\\.com/newsletter\\?doi_manage=[a-f0-9]{64}#manage!', $mail->body()->text());
        $this->assertStringContainsString('valid for 24 hours', $mail->body()->text());
        $this->assertStringContainsString('Manage subscription</a>', $mail->body()->html());
    }

    public function testKnownAndUnknownAddressesGetTheSameAnswer(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [1234]];
        $optIn = $this->manage();

        $known   = $this->ask($optIn, 'ada@example.org');
        $unknown = $this->ask($optIn, 'nobody@example.org');

        $this->assertSame($known->state, $unknown->state);
        $this->assertSame($optIn->message($known), str_replace('nobody@', 'ada@', $optIn->message($unknown)));
        $this->assertCount(2, Email::$emails);

        // Asking never looks the address up at the provider
        $this->assertSame([], $this->manager->calls);
    }

    public function testSendsAtMostOneMailPerAddressWithinResendMinutes(): void
    {
        $optIn = $this->manage(['resendMinutes' => 10]);

        $this->assertSame('manage-sent', $this->ask($optIn)->state);
        $this->assertSame('manage-sent', $this->ask($optIn)->state);
        $this->assertCount(1, Email::$emails);

        // An older request does not block
        $optIn = $this->manage(['resendMinutes' => 10]);
        $optIn->manageStore->create(new Signup('bob@example.org', [], [], 'en', '/newsletter', time() - 3600));
        $this->ask($optIn, 'bob@example.org');
        $this->assertCount(2, Email::$emails);
    }

    public function testAFilledHoneypotSendsNothing(): void
    {
        $result = $this->ask($this->manage(), extra: ['website' => 'x']);

        $this->assertSame('manage-sent', $result->state);
        $this->assertSame([], Email::$emails);
    }

    public function testRejectsAnInvalidAddress(): void
    {
        $result = $this->ask($this->manage(), 'nope');

        $this->assertSame('invalid', $result->state);
        $this->assertArrayHasKey('email', $result->errors);
    }

    public function testNeedsAPageToReturnTo(): void
    {
        $result = $this->manage()->requestManageLink(['email' => 'ada@example.org']);

        $this->assertSame('failed', $result->state);
        $this->assertSame([], Email::$emails);
    }

    public function testProvidersWithoutManagingReportASetupProblem(): void
    {
        $optIn = $this->optIn();

        $this->assertStringContainsString('manage page is not available', implode(' ', $optIn->manageProblems()));
        $this->assertSame([], $optIn->problems());
    }

    // The token

    public function testATokenWorksManyTimesUntilItExpires(): void
    {
        $optIn = $this->manage(['manageExpiry' => 24]);
        $token = $this->token($optIn);

        $this->assertNotNull($optIn->manageRequest($token));
        $this->assertNotNull($optIn->manageRequest($token));

        $old = $this->token($optIn, 'bob@example.org', time() - 25 * 3600);
        $this->assertNull($optIn->manageRequest($old));
        $this->assertNull($optIn->manageRequest(str_repeat('a', 64)));
    }

    public function testTheTokenIsStoredHashed(): void
    {
        $optIn = $this->manage();
        $this->ask($optIn);
        $token = $this->tokenFromManageMail();

        $files = $optIn->manageStore->files();
        $this->assertCount(1, $files);
        $this->assertStringNotContainsString($token, basename($files[0]) . file_get_contents($files[0]));
        $this->assertStringEndsWith('/pending/manage', $optIn->manageStore->root());
    }

    // What the page shows

    public function testTicksTheListsTheAddressReceives(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [1234, 999]];

        $this->assertSame(['news'], $this->manage()->receivedLists('ada@example.org', ['news', 'events']));
    }

    public function testNothingIsTickedForUnsubscribedOrUnknownAddresses(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'unsubscribed', 'groups' => [1234]];
        $optIn = $this->manage();

        $this->assertSame([], $optIn->receivedLists('ada@example.org', ['news', 'events']));
        $this->assertSame([], $optIn->receivedLists('nobody@example.org', ['news', 'events']));
    }

    public function testListsConfiguredByGroupNameAreMatched(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [55, 'Events group']];

        $this->assertSame(['events'], $this->manage()->receivedLists('ada@example.org', ['news', 'events']));
    }

    // Saving

    public function testSavingSetsTheOfferedListsAndKeepsOthers(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [1234, 999]];
        $optIn = $this->manage();
        $token = $this->token($optIn);

        $result = $optIn->saveManage(['doi_manage' => $token, 'doi_offered' => ['news', 'events'], 'lists' => ['events'], 'doi_action' => 'save']);

        $this->assertSame('saved', $result->state);
        [, $subscriber, $offered] = $this->manager->calls[0];
        $this->assertSame(['Events group'], $subscriber->groups);
        $this->assertSame([1234, 'Events group'], $offered);
        $this->assertNotNull($subscriber->confirmedAt);
        $this->assertSame([999, 'Events group'], $this->manager->people['ada@example.org']['groups']);
    }

    public function testSavingWritesTheProofFields(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        try {
            $optIn = $this->manage(['proof' => ['confirmedAt' => 'optin-date', 'ip' => 'optin-ip']]);
            $optIn->saveManage(['doi_manage' => $this->token($optIn), 'doi_offered' => ['news'], 'lists' => ['news']]);
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $subscriber = $this->manager->calls[0][1];
        $this->assertSame('203.0.113.9', $subscriber->fields['optin-ip']);
        $this->assertArrayHasKey('optin-date', $subscriber->fields);
    }

    public function testOnlyConfiguredListsCanBeOffered(): void
    {
        $optIn = $this->manage();
        $optIn->saveManage(['doi_manage' => $this->token($optIn), 'doi_offered' => ['news', 'secret'], 'lists' => ['news', 'secret']]);

        $this->assertSame([1234], $this->manager->calls[0][2]);
        $this->assertSame([1234], $this->manager->calls[0][1]->groups);
    }

    public function testUnsubscribeFromAll(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [1234]];
        $optIn  = $this->manage();
        $result = $optIn->saveManage(['doi_manage' => $this->token($optIn), 'doi_offered' => ['news', 'events'], 'lists' => ['news'], 'doi_action' => 'unsubscribe']);

        $this->assertSame('unsubscribed', $result->state);
        $this->assertSame(['unsubscribe'], $this->manager->names());
        $this->assertSame('unsubscribed', $this->manager->people['ada@example.org']['status']);
    }

    public function testSavingWithNothingTickedUnsubscribes(): void
    {
        $optIn  = $this->manage();
        $result = $optIn->saveManage(['doi_manage' => $this->token($optIn), 'doi_offered' => ['news', 'events'], 'doi_action' => 'save']);

        $this->assertSame('unsubscribed', $result->state);
        $this->assertSame(['unsubscribe'], $this->manager->names());
    }

    public function testAnExpiredTokenSavesNothing(): void
    {
        $optIn  = $this->manage();
        $result = $optIn->saveManage(['doi_manage' => $this->token($optIn, createdAt: time() - 30 * 3600), 'doi_offered' => ['news'], 'lists' => ['news']]);

        $this->assertSame('manage-expired', $result->state);
        $this->assertSame([], $this->manager->calls);
    }

    public function testAProviderErrorIsReported(): void
    {
        $manager = new class extends FakeManager {
            public function manage(\TearoomOne\DoubleOptIn\Subscriber $subscriber, array $offered): void
            {
                throw new \TearoomOne\DoubleOptIn\Providers\ProviderException('down', temporary: true);
            }
        };

        $optIn  = new OptIn($this->app(['provider' => $manager]));
        $result = $optIn->saveManage(['doi_manage' => $this->token($optIn), 'doi_offered' => ['news'], 'lists' => ['news']]);

        $this->assertSame('failed', $result->state);
    }

    // Routes

    public function testTheRequestRouteAnswersJsonWithTheAddress(): void
    {
        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        try {
            $app      = $this->manageApp([], ['request' => ['method' => 'POST', 'body' => ['email' => 'ada@example.org', 'doi_return' => '/newsletter', 'doi_lang' => 'en']]]);
            $response = $app->call('double-opt-in/manage/request', 'POST');
        } finally {
            unset($_SERVER['HTTP_ACCEPT']);
        }

        $data = json_decode($response->body(), true);
        $this->assertSame(200, $response->code());
        $this->assertSame('manage-sent', $data['state']);
        $this->assertSame('We have sent you a link to ada@example.org. It is valid for 24 hours.', $data['message']);
    }

    public function testTheRequestRouteRedirectsWithoutJavaScript(): void
    {
        $app      = $this->manageApp([], ['request' => ['method' => 'POST', 'body' => ['email' => 'ada@example.org', 'doi_return' => '/newsletter', 'doi_anchor' => 'manage']]]);
        $response = $app->call('double-opt-in/manage/request', 'POST');

        $this->assertSame(303, $response->code());
        $this->assertSame('https://example.com/newsletter?doi=manage-sent&email=ada%40example.org#manage', $response->header('Location'));
    }

    public function testTheSaveRouteKeepsTheTokenWithoutJavaScript(): void
    {
        $optIn = $this->manage();
        $token = $this->token($optIn);

        $app      = $this->manageApp([], ['request' => ['method' => 'POST', 'body' => ['doi_manage' => $token, 'doi_offered' => ['news'], 'lists' => ['news'], 'doi_return' => '/newsletter', 'doi_anchor' => 'manage']]]);
        $response = $app->call('double-opt-in/manage/save', 'POST');

        $this->assertSame('https://example.com/newsletter?doi_manage=' . $token . '&doi=saved#manage', $response->header('Location'));
    }

    // The snippet

    protected function render(array $query = [], array $options = [], array $data = []): string
    {
        $app = $this->manageApp($options, ['request' => ['method' => 'GET', 'query' => $query]]);

        return html_entity_decode($app->snippet('double-opt-in/manage', ['id' => 'manage', ...$data], true));
    }

    public function testWithAnAddressTheScriptAsksForTheLinkAndNothingIsSentOnRender(): void
    {
        $html = $this->render(['email' => 'ada@example.org']);

        $this->assertStringContainsString('<form class="doi-manage-request" method="post" action="https://example.com/double-opt-in/manage/request" data-doi-auto data-doi-busy="Sending the link …">', $html);
        $this->assertStringContainsString('<input type="hidden" name="email" value="ada@example.org">', $html);
        $this->assertMatchesRegularExpression('!<noscript>.*ada@example\\.org.*<button type="submit" class="doi-submit">Send me the link</button>\\s*</noscript>!s', $html);
        $this->assertStringContainsString('<script', $html);
        $this->assertSame([], Email::$emails);
    }

    public function testWithoutAnAddressThePageAsksForIt(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('<form class="doi-form doi-manage-request"', $html);
        $this->assertStringContainsString('name="email" required', $html);
        $this->assertStringContainsString('Enter your email address', $html);
    }

    public function testAfterTheRequestOnlyTheMessageShows(): void
    {
        $html = $this->render(['doi' => 'manage-sent', 'email' => 'ada@example.org']);

        $this->assertStringContainsString('We have sent you a link to ada@example.org.', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function testWithATokenThePageShowsTheListsTicked(): void
    {
        $this->manager->people['ada@example.org'] = ['status' => 'active', 'groups' => [1234]];
        $optIn = $this->manage();
        $token = $this->token($optIn);

        $html = $this->render(['doi_manage' => $token], [], ['lists' => ['news', 'events']]);

        $this->assertStringContainsString('<form class="doi-form doi-manage-form" method="post" action="https://example.com/double-opt-in/manage/save" data-doi-keep>', $html);
        $this->assertStringContainsString('<input type="hidden" name="doi_manage" value="' . $token . '">', $html);
        $this->assertStringContainsString('<input type="hidden" name="doi_offered[]" value="events">', $html);
        $this->assertStringContainsString('<legend>Your newsletters</legend>', $html);
        $this->assertStringContainsString('value="news" checked>', $html);
        $this->assertStringContainsString('value="events">', $html);
        $this->assertStringContainsString('<button type="submit" name="doi_action" value="save" class="doi-submit">Save</button>', $html);
        $this->assertStringContainsString('<button type="submit" name="doi_action" value="unsubscribe" class="doi-unsubscribe">Unsubscribe from all</button>', $html);
    }

    public function testAfterSavingTheStateShowsAboveTheLists(): void
    {
        $optIn = $this->manage();
        $html  = $this->render(['doi_manage' => $this->token($optIn), 'doi' => 'saved']);

        $this->assertStringContainsString('doi-status--saved', $html);
        $this->assertStringContainsString('Your choice has been saved.', $html);
        $this->assertStringContainsString('doi-manage-form', $html);
    }

    public function testAnExpiredTokenOffersANewLink(): void
    {
        $html = $this->render(['doi_manage' => str_repeat('e', 64)]);

        $this->assertStringContainsString('This link is no longer valid.', $html);
        $this->assertStringContainsString('doi-manage-request', $html);
        $this->assertStringNotContainsString('doi-manage-form', $html);
    }

    public function testShowsSetupProblemsInDebugMode(): void
    {
        $app  = $this->app([], ['options' => ['debug' => true], 'request' => ['method' => 'GET']]);
        $html = $app->snippet('double-opt-in/manage', [], true);

        $this->assertStringContainsString('manage page is not available', $html);
        $this->assertStringNotContainsString('<form', $html);
    }
}
