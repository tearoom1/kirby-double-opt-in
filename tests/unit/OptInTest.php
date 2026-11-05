<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Kirby\Email\Email;
use TearoomOne\DoubleOptIn\Providers\CallbackProvider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Signup;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class OptInTest extends TestCase
{
    public function testASignupStoresAPendingEntryAndSendsTheMail(): void
    {
        $optIn  = $this->optIn();
        $result = $optIn->request($this->validInput(), ['returnUrl' => '/newsletter']);

        $this->assertSame('sent', $result->state);
        $this->assertCount(1, $optIn->store->files());
        $this->assertCount(1, Email::$emails);

        $mail = Email::$emails[0];
        $this->assertSame(['ada@example.org'], array_keys($mail->to()));
        $this->assertSame('newsletter@example.com', $mail->from());
        $this->assertStringContainsString('Example Site', $mail->subject());
        $this->assertStringContainsString('News', $mail->body()->text());
        $this->assertStringContainsString('Events', $mail->body()->text());
        // The link leads back to the page with the form
        $this->assertMatchesRegularExpression('!https://example\.com/newsletter\?doi_confirm=[a-f0-9]{64}!', $mail->body()->text());

        // Nothing reaches the provider before the confirmation
        $this->assertSame([], $this->subscribed);
    }

    public function testConfirmingHandsTheSignupToTheProviderAndDeletesIt(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(), ['returnUrl' => '/newsletter']);
        $token = $this->tokenFromLastMail();

        $result = $optIn->confirm($token);

        $this->assertSame('confirmed', $result->state);
        $this->assertSame('/newsletter', $result->returnUrl);
        $this->assertCount(1, $this->subscribed);

        $subscriber = $this->subscribed[0];
        $this->assertSame('ada@example.org', $subscriber->email);
        $this->assertSame([1234, 'Events group'], $subscriber->groups);
        $this->assertSame(['firstname' => 'Ada', 'city' => 'Bern'], $subscriber->fields);
        $this->assertSame([], $optIn->store->files());
    }

    public function testATokenWorksOnlyOnce(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput());
        $token = $this->tokenFromLastMail();

        $this->assertSame('confirmed', $optIn->confirm($token)->state);

        // A second click is recognised, but nothing is sent again
        $again = $optIn->confirm($token);
        $this->assertSame('already', $again->state);
        $this->assertTrue($again->ok());
        $this->assertCount(1, $this->subscribed);
    }

    public function testTheConfirmationMarkerHoldsNoPersonalData(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(), ['returnUrl' => '/newsletter', 'anchor' => 'nl']);
        $optIn->confirm($this->tokenFromLastMail());

        $markers = glob($optIn->store->root() . '/*.done');
        $this->assertCount(1, $markers);
        $this->assertStringNotContainsString('ada@example.org', file_get_contents($markers[0]));
        $this->assertStringNotContainsString('Bern', file_get_contents($markers[0]));
    }

    public function testOldConfirmationMarkersExpire(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput());
        $token = $this->tokenFromLastMail();
        $optIn->confirm($token);

        // Age the marker beyond the expiry
        $marker = glob($optIn->store->root() . '/*.done')[0];
        file_put_contents($marker, json_encode(['confirmedAt' => time() - 8 * 86400]));

        $this->assertSame('expired', $optIn->confirm($token)->state);
        $optIn->cleanup();
        $this->assertSame([], glob($optIn->store->root() . '/*.done'));
    }

    public function testCheckLooksWithoutConfirming(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput());
        $token = $this->tokenFromLastMail();

        $this->assertSame('pending', $optIn->check($token));
        $this->assertSame('pending', $optIn->check($token));
        $this->assertSame([], $this->subscribed);

        $optIn->confirm($token);
        $this->assertSame('already', $optIn->check($token));
        $this->assertSame('expired', $optIn->check(str_repeat('b', 64)));
    }

    public function testTheLinkCarriesTheAnchor(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(), ['returnUrl' => 'https://example.com/de/kurse?x=1', 'anchor' => 'signup']);

        $this->assertMatchesRegularExpression('!https://example\.com/de/kurse\?x=1&doi_confirm=[a-f0-9]{64}#signup!', end(Email::$emails)->body()->text());
    }

    public function testWithoutAFormPageTheLinkUsesThePluginPage(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput());

        $this->assertMatchesRegularExpression('!https://example\.com/double-opt-in/confirm/[a-f0-9]{64}!', end(Email::$emails)->body()->text());
    }

    public function testInvalidAnchorsAreDropped(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(), ['returnUrl' => '/newsletter', 'anchor' => '"><x']);

        $this->assertMatchesRegularExpression('!/newsletter\?doi_confirm=[a-f0-9]{64}\s!', end(Email::$emails)->body()->text());
    }

    public function testAnExpiredLinkIsRejectedAndRemoved(): void
    {
        $optIn = $this->optIn(['expiry' => 7]);
        $token = $optIn->store->create(new Signup('ada@example.org', ['news'], createdAt: time() - 8 * 86400));

        $this->assertNull($optIn->pending($token));
        $this->assertSame('expired', $optIn->confirm($token)->state);
        $this->assertSame([], $optIn->store->files());
        $this->assertSame([], $this->subscribed);
    }

    public function testTheExpiryIsConfigurable(): void
    {
        $optIn = $this->optIn(['expiry' => 30]);
        $token = $optIn->store->create(new Signup('ada@example.org', ['news'], ['place' => 'Bern'], createdAt: time() - 8 * 86400));

        $this->assertSame('confirmed', $optIn->confirm($token)->state);
    }

    public function testAProviderFailureKeepsTheEntryForAnotherTry(): void
    {
        $calls = 0;
        $optIn = $this->optIn(['provider' => new CallbackProvider(function () use (&$calls) {
            $calls++;

            if ($calls === 1) {
                throw new ProviderException('Service down', temporary: true);
            }
        })]);

        $optIn->request($this->validInput());
        $token = $this->tokenFromLastMail();

        $this->assertSame('failed', $optIn->confirm($token)->state);
        $this->assertCount(1, $optIn->store->files());

        $this->assertSame('confirmed', $optIn->confirm($token)->state);
        $this->assertSame([], $optIn->store->files());
    }

    public function testCleanupRunsOnEachSignup(): void
    {
        $optIn = $this->optIn();
        $old   = $optIn->store->create(new Signup('old@example.org', createdAt: time() - 30 * 86400));

        $optIn->request($this->validInput());

        $this->assertNull($optIn->store->find($old));
        $this->assertCount(1, $optIn->store->files());
    }

    public function testRejectsAnInvalidEmail(): void
    {
        $optIn  = $this->optIn();
        $result = $optIn->request($this->validInput(['email' => 'not-an-email']));

        $this->assertSame('invalid', $result->state);
        $this->assertArrayHasKey('email', $result->errors);
        $this->assertSame([], Email::$emails);
        $this->assertSame([], $optIn->store->files());
    }

    public function testRequiresAtLeastOneList(): void
    {
        $result = $this->optIn()->request($this->validInput(['lists' => []]));

        $this->assertSame('invalid', $result->state);
        $this->assertArrayHasKey('lists', $result->errors);
    }

    public function testVisitorsCannotAddUnknownGroups(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(['lists' => ['news', 'Secret VIP group', '1', ['x']]]));
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame([1234], $this->subscribed[0]->groups);
    }

    public function testAFormCanOfferASubsetOfLists(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(['lists' => ['news', 'events']]), ['lists' => ['events']]);
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame(['Events group'], $this->subscribed[0]->groups);
    }

    public function testASingleListNeedsNoChoice(): void
    {
        $optIn = $this->optIn(['lists' => ['main' => ['label' => 'Newsletter', 'group' => 99]]]);
        $optIn->request($this->validInput(['lists' => null]));
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame([99], $this->subscribed[0]->groups);
    }

    public function testRequiredFieldsMustBeFilled(): void
    {
        $result = $this->optIn()->request($this->validInput(['place' => '  ']));

        $this->assertSame('invalid', $result->state);
        $this->assertArrayHasKey('place', $result->errors);
    }

    public function testUnknownFieldsAreDroppedAndValuesCleaned(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(['firstname' => " Ada\nLovelace ", 'role' => 'admin']));
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame(['firstname' => 'Ada Lovelace', 'city' => 'Bern'], $this->subscribed[0]->fields);
    }

    public function testSpamLooksLikeSuccessButDoesNothing(): void
    {
        $optIn  = $this->optIn();
        $result = $optIn->request($this->validInput(['website' => 'https://spam.example']));

        $this->assertSame('sent', $result->state);
        $this->assertSame([], Email::$emails);
        $this->assertSame([], $optIn->store->files());
    }

    public function testTheSpamCheckCanBeSkippedForUniform(): void
    {
        $optIn  = $this->optIn(['minSeconds' => 5]);
        $result = $optIn->request($this->validInput(), ['checkSpam' => false]);

        $this->assertSame('sent', $result->state);
        $this->assertCount(1, Email::$emails);
    }

    public function testARepeatedSignupSoonAfterUpdatesWithoutANewMail(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput(['lists' => ['news']]));
        $token = $this->tokenFromLastMail();

        $optIn->request($this->validInput(['lists' => ['events']]));

        $this->assertCount(1, Email::$emails);
        $this->assertCount(1, $optIn->store->files());

        $optIn->confirm($token);
        $this->assertSame(['Events group'], $this->subscribed[0]->groups);
    }

    public function testARepeatedSignupLaterSendsANewMailAndDropsTheOldLink(): void
    {
        $optIn = $this->optIn(['resendMinutes' => 10]);
        $old   = $optIn->store->create(new Signup('ada@example.org', ['news'], ['place' => 'Bern'], createdAt: time() - 3600));

        $optIn->request($this->validInput());

        $this->assertCount(1, Email::$emails);
        $this->assertCount(1, $optIn->store->files());
        $this->assertNull($optIn->store->find($old));
    }

    public function testAFailedMailLeavesNoPendingEntry(): void
    {
        $optIn  = $this->optIn(['from' => 'not a valid sender']);
        $result = $optIn->request($this->validInput());

        $this->assertSame('failed', $result->state);
        $this->assertSame([], $optIn->store->files());
    }

    public function testAcceptsOnlyReturnUrlsOnThisSite(): void
    {
        $optIn = $this->optIn();

        $this->assertSame('/de/newsletter', $optIn->safeReturnUrl('/de/newsletter'));
        $this->assertSame('https://example.com/page?x=1', $optIn->safeReturnUrl('https://example.com/page?x=1'));
        $this->assertNull($optIn->safeReturnUrl('https://evil.example/'));
        $this->assertNull($optIn->safeReturnUrl('//evil.example/'));
        $this->assertNull($optIn->safeReturnUrl('/\\evil.example'));
        $this->assertNull($optIn->safeReturnUrl('javascript:alert(1)'));
        $this->assertNull($optIn->safeReturnUrl('relative/path'));
        $this->assertNull($optIn->safeReturnUrl(['/array']));
    }

    public function testHooksRunAfterRequestAndConfirm(): void
    {
        $events = [];
        $app    = $this->app([], [
            'hooks' => [
                'double-opt-in.request:after' => function ($signup) use (&$events) {
                    $events[] = 'request:' . $signup->email;
                },
                'double-opt-in.confirm:after' => function ($subscriber) use (&$events) {
                    $events[] = 'confirm:' . $subscriber->email;
                },
            ],
        ]);

        $optIn = new \TearoomOne\DoubleOptIn\OptIn($app);
        $optIn->request($this->validInput());
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame(['request:ada@example.org', 'confirm:ada@example.org'], $events);
    }
}
