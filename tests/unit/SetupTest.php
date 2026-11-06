<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Kirby\Email\Email;
use TearoomOne\DoubleOptIn\Providers\CallbackProvider;
use TearoomOne\DoubleOptIn\Providers\NeedsLists;
use TearoomOne\DoubleOptIn\Providers\ProviderOptIn;
use TearoomOne\DoubleOptIn\Subscriber;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class SetupTest extends TestCase
{
    public function testWithoutAProviderTheSetupSaysWhatIsMissing(): void
    {
        $optIn = $this->optIn(['provider' => null]);

        $this->assertCount(1, $optIn->problems());
        $this->assertStringContainsString('No provider configured', $optIn->problems()[0]);
        $this->assertStringContainsString('brevo', $optIn->problems()[0]);
    }

    public function testABrokenSetupNeverLooksLikeSuccess(): void
    {
        $optIn  = $this->optIn(['provider' => null]);
        $result = $optIn->request($this->validInput());

        $this->assertSame('failed', $result->state);
        $this->assertSame([], Email::$emails);
        $this->assertSame([], $optIn->store->files());
    }

    public function testRejectsAnUnknownMode(): void
    {
        $problems = $this->optIn(['optIn' => 'double'])->problems();

        $this->assertStringContainsString('optIn must be "plugin"', $problems[0]);
    }

    public function testProviderModeNeedsAProviderWithItsOwnOptIn(): void
    {
        $problems = $this->optIn(['optIn' => 'provider'])->problems();

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('not available for this provider', $problems[0]);
    }

    public function testProviderModeReportsTheProvidersOwnReason(): void
    {
        $problems = $this->optIn(['optIn' => 'provider', 'provider' => $this->optInProvider('template missing')])->problems();

        $this->assertSame(['template missing'], $problems);
    }

    public function testProviderModeHandsOverAtOnceWithoutAPluginMail(): void
    {
        $provider = $this->optInProvider();
        $optIn    = $this->optIn(['optIn' => 'provider', 'provider' => $provider]);
        $result   = $optIn->request($this->validInput());

        $this->assertSame('sent', $result->state);
        $this->assertSame([], Email::$emails);
        $this->assertSame([], $optIn->store->files());
        $this->assertCount(1, $provider->requested);
        $this->assertNull($provider->requested[0]->confirmedAt);
        $this->assertSame([1234, 'Events group'], $provider->requested[0]->groups);
        $this->assertSame(['news', 'events'], $provider->requested[0]->lists);
    }

    public function testProviderModeStillChecksSpamAndInput(): void
    {
        $provider = $this->optInProvider();
        $optIn    = $this->optIn(['optIn' => 'provider', 'provider' => $provider]);

        $this->assertSame('sent', $optIn->request($this->validInput(['website' => 'x']))->state);
        $this->assertSame('invalid', $optIn->request($this->validInput(['email' => 'x']))->state);
        $this->assertSame([], $provider->requested);
    }

    public function testPluginModeMarksTheConfirmationTime(): void
    {
        $optIn = $this->optIn();
        $optIn->request($this->validInput());
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertEqualsWithDelta(time(), $this->subscribed[0]->confirmedAt, 5);
        $this->assertSame(['news', 'events'], $this->subscribed[0]->lists);
    }

    public function testProvidersThatNeedListsRequireThem(): void
    {
        $provider = new class implements NeedsLists, \TearoomOne\DoubleOptIn\Providers\Provider {
            public function subscribe(Subscriber $subscriber): void
            {
            }
        };

        $problems = $this->optIn(['provider' => $provider, 'lists' => []])->problems();
        $this->assertStringContainsString('needs at least one list', $problems[0]);

        $this->assertSame([], $this->optIn(['provider' => $provider])->problems());
    }

    public function testProofAddsTimeAndIpToTheProviderFields(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        try {
            $optIn = $this->optIn(['proof' => ['confirmedAt' => 'optin-date', 'ip' => 'optin-ip', 'format' => 'Y-m-d']]);
            $optIn->request($this->validInput());
            $optIn->confirm($this->tokenFromLastMail());
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $subscriber = $this->subscribed[0];
        $this->assertSame(date('Y-m-d'), $subscriber->fields['optin-date']);
        $this->assertSame('203.0.113.7', $subscriber->fields['optin-ip']);
        $this->assertSame('203.0.113.7', $subscriber->ip);
        $this->assertSame('Ada', $subscriber->fields['firstname']);
    }

    public function testWithoutProofNoIpIsCollected(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        try {
            $optIn = $this->optIn();
            $optIn->request($this->validInput());
            $optIn->confirm($this->tokenFromLastMail());
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $this->assertNull($this->subscribed[0]->ip);
        $this->assertSame(['firstname' => 'Ada', 'city' => 'Bern'], $this->subscribed[0]->fields);
    }

    public function testProofIpTrueOnlyFillsTheProvidersOwnField(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        try {
            $optIn = $this->optIn(['proof' => ['ip' => true]]);
            $optIn->request($this->validInput());
            $optIn->confirm($this->tokenFromLastMail());
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $this->assertSame('203.0.113.7', $this->subscribed[0]->ip);
        $this->assertArrayNotHasKey('1', $this->subscribed[0]->fields);
        $this->assertSame(['firstname' => 'Ada', 'city' => 'Bern'], $this->subscribed[0]->fields);
    }

    public function testProviderModeSendsNoProof(): void
    {
        $provider = $this->optInProvider();
        $optIn    = $this->optIn(['optIn' => 'provider', 'provider' => $provider, 'proof' => ['confirmedAt' => 'optin-date', 'ip' => 'optin-ip']]);
        $optIn->request($this->validInput());

        $this->assertArrayNotHasKey('optin-date', $provider->requested[0]->fields);
        $this->assertNull($provider->requested[0]->ip);
    }

    public function testWithOneListTheMailNamesIt(): void
    {
        $optIn = $this->optIn(['lists' => ['main' => ['label' => 'Monthly letter', 'group' => 5]]]);
        $optIn->request($this->validInput(['lists' => null]));

        $this->assertStringContainsString('- Monthly letter', Email::$emails[0]->body()->text());
    }

    public function testTheMailShowsListLabelsWithoutDescriptions(): void
    {
        $optIn = $this->optIn(['lists' => [
            'news'   => ['label' => 'News', 'description' => 'Once a month', 'group' => 1],
            'events' => ['label' => 'Events', 'description' => 'Courses', 'group' => 2],
        ]]);
        $optIn->request($this->validInput());

        $mail = Email::$emails[0];
        $this->assertStringContainsString('- News', $mail->body()->text());
        $this->assertStringNotContainsString('Once a month', $mail->body()->text());
        $this->assertStringNotContainsString('Once a month', $mail->body()->html());
    }

    public function testWithoutListsTheSignupGoesToTheProviderDefault(): void
    {
        $optIn = $this->optIn(['lists' => []]);
        $optIn->request($this->validInput(['lists' => null]));
        $optIn->confirm($this->tokenFromLastMail());

        $this->assertSame([], $this->subscribed[0]->groups);
    }

    public function testTheFormShowsProblemsInDebugModeOnly(): void
    {
        $debug = $this->app(['provider' => null], ['options' => ['debug' => true]]);
        $html  = $debug->snippet('double-opt-in/form', [], true);
        $this->assertStringContainsString('class="doi-problems" role="alert"', $html);
        $this->assertStringContainsString('No provider configured', $html);

        \TearoomOne\DoubleOptIn\Assets::reset();
        $live = $this->app(['provider' => null]);
        $this->assertStringNotContainsString('doi-problems', $live->snippet('double-opt-in/form', [], true));
    }

    protected function optInProvider(string|null $problem = null): ProviderOptIn
    {
        return new class ($problem) implements ProviderOptIn {
            public array $requested = [];

            public function __construct(protected string|null $problem)
            {
            }

            public function subscribe(Subscriber $subscriber): void
            {
            }

            public function optInProblem(): string|null
            {
                return $this->problem;
            }

            public function requestOptIn(Subscriber $subscriber): void
            {
                $this->requested[] = $subscriber;
            }
        };
    }
}
