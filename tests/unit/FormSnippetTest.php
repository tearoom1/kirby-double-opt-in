<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use TearoomOne\DoubleOptIn\Tests\TestCase;

class FormSnippetTest extends TestCase
{
    /**
     * Renders the form as on a page opened with the given query
     */
    protected function render(array $query = [], array $options = [], array $data = []): string
    {
        $app = $this->app($options, ['request' => ['method' => 'GET', 'query' => $query]]);

        return html_entity_decode($app->snippet('double-opt-in/form', ['id' => 'nl', ...$data], true));
    }

    public function testRendersTheFormWithAnEmptyLiveRegion(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('id="nl"', $html);
        $this->assertStringContainsString('data-doi-failed="Something went wrong. Please try again later."', $html);
        $this->assertMatchesRegularExpression('!<p class="doi-status" role="status" tabindex="-1"></p>!', $html);
        $this->assertStringContainsString('<form class="doi-form"', $html);
        $this->assertStringNotContainsString('doi-error', $html);
    }

    public function testIncludesTheScriptOncePerPage(): void
    {
        $first = $this->render();
        $this->assertMatchesRegularExpression('!<script src="[^"]*/media/plugins/tearoom1/double-opt-in/[^"]*double-opt-in\.js" defer></script>!', $first);

        $second = html_entity_decode(\Kirby\Cms\App::instance()->snippet('double-opt-in/form', ['id' => 'nl2'], true));
        $this->assertStringNotContainsString('<script', $second);
    }

    public function testTheScriptCanBeTurnedOff(): void
    {
        $this->assertStringNotContainsString('<script', $this->render([], ['script' => false]));
    }

    public function testTheBundledScriptExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../assets/double-opt-in.js');
    }

    public function testAfterASentSignupOnlyTheMessageStays(): void
    {
        $html = $this->render(['doi' => 'sent']);

        $this->assertStringContainsString('doi-status--sent', $html);
        $this->assertStringContainsString('Almost done', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testAfterAConfirmationTheFormIsHiddenToo(): void
    {
        $this->assertStringNotContainsString('<form', $this->render(['doi' => 'confirmed']));
    }

    public function testOtherStatesKeepTheForm(): void
    {
        foreach (['invalid', 'failed', 'expired'] as $state) {
            $this->assertStringContainsString('<form', $this->render(['doi' => $state]), $state);
        }
    }

    public function testUnknownStatesAreIgnored(): void
    {
        $html = $this->render(['doi' => '<script>']);

        $this->assertMatchesRegularExpression('!<p class="doi-status" role="status" tabindex="-1"></p>!', $html);
        $this->assertStringContainsString('<form', $html);
    }

    public function testShowsFieldErrorsAfterTheRedirect(): void
    {
        $html = $this->render(['doi' => 'invalid', 'doi_fields' => 'email,lists,place,role']);

        $this->assertStringContainsString('Please check the marked fields.', $html);

        $this->assertStringContainsString('aria-invalid="true" aria-describedby="nl-email-error"', $html);
        $this->assertStringContainsString('<p class="doi-error" id="nl-email-error">Please enter a valid email address.</p>', $html);

        $this->assertStringContainsString('id="nl-lists" aria-invalid="true" aria-describedby="nl-lists-error"', $html);
        $this->assertStringContainsString('<p class="doi-error" id="nl-lists-error">Please choose at least one newsletter.</p>', $html);

        $this->assertStringContainsString('<p class="doi-error" id="nl-place-error">Please fill in: Place.</p>', $html);
        $this->assertStringNotContainsString('role-error', $html);
    }

    public function testFieldErrorsNeedTheInvalidState(): void
    {
        $this->assertStringNotContainsString('doi-error', $this->render(['doi_fields' => 'email']));
    }

    public function testListsAreOneCheckboxPerLineWithALabel(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('<legend>Which newsletters would you like to receive?</legend>', $html);
        $this->assertMatchesRegularExpression('!<div class="doi-list">\s*<input type="checkbox" id="nl-list-news" name="lists\[\]" value="news">\s*<label for="nl-list-news">\s*<span class="doi-list-label">News</span>\s*</label>\s*</div>!', $html);
        $this->assertMatchesRegularExpression('!<label for="nl-list-events">\s*<span class="doi-list-label">Events</span>\s*</label>!', $html);
        $this->assertStringNotContainsString('doi-list-description', $html);
        $this->assertStringContainsString('<button type="submit" class="doi-submit">Subscribe</button>', $html);
    }

    public function testAListDescriptionSitsInsideTheLabel(): void
    {
        $html = $this->render([], ['lists' => [
            'news'   => ['label' => 'News', 'description' => ['en' => 'Once a month', 'de' => 'Einmal im Monat'], 'group' => 1],
            'events' => ['label' => 'Events', 'description' => '  ', 'group' => 2],
        ]]);

        $this->assertMatchesRegularExpression('!<label for="nl-list-news">\s*<span class="doi-list-label">News</span>\s*<span class="doi-list-description">Once a month</span>\s*</label>!', $html);

        // An empty description adds nothing
        $this->assertMatchesRegularExpression('!<label for="nl-list-events">\s*<span class="doi-list-label">Events</span>\s*</label>!', $html);
    }

    public function testTheConfirmStepShowsOnlyListLabels(): void
    {
        $token = $this->pending();
        $html  = $this->render(['doi_confirm' => $token], ['lists' => ['news' => ['label' => 'News', 'description' => 'Once a month', 'group' => 1], 'events' => 'Events']]);

        $this->assertStringContainsString('<li>News</li>', $html);
        $this->assertStringNotContainsString('Once a month', $html);
    }

    public function testIncludesTheStylesheetOncePerPage(): void
    {
        $first = $this->render();
        $this->assertMatchesRegularExpression('!<link rel="stylesheet" href="[^"]*/double-opt-in\.css">!', $first);
        $this->assertFileExists(__DIR__ . '/../../assets/double-opt-in.css');

        $second = html_entity_decode(\Kirby\Cms\App::instance()->snippet('double-opt-in/form', ['id' => 'nl2'], true));
        $this->assertStringNotContainsString('<link', $second);
    }

    public function testTheStylesheetCanBeTurnedOff(): void
    {
        $this->assertStringNotContainsString('<link', $this->render([], ['styles' => false]));
    }

    public function testAConfirmationLinkShowsOnlyTheConfirmStep(): void
    {
        $token = $this->pending();
        $html  = $this->render(['doi_confirm' => $token]);

        $this->assertStringContainsString('<form class="doi-confirm" method="post" action="https://example.com/double-opt-in/confirm/' . $token . '" data-doi-confirm>', $html);
        $this->assertStringContainsString('data-doi-confirming="Confirming your subscription …"', $html);
        $this->assertStringNotContainsString('<form class="doi-form"', $html);
        $this->assertStringContainsString('<script', $html);

        // The button is only there without JavaScript
        $this->assertMatchesRegularExpression('!<noscript>.*<li>News</li>.*<button type="submit" class="doi-submit">Confirm subscription</button>\s*</noscript>!s', $html);
    }

    public function testRenderingTheLinkNeverConfirms(): void
    {
        $token = $this->pending();
        $this->render(['doi_confirm' => $token]);
        $this->render(['doi_confirm' => $token]);

        $this->assertSame([], $this->subscribed);
        $this->assertSame('pending', \TearoomOne\DoubleOptIn\OptIn::for()->check($token));
    }

    public function testAnUsedLinkSaysAlreadyConfirmed(): void
    {
        $token = $this->pending();
        (new \TearoomOne\DoubleOptIn\OptIn(\Kirby\Cms\App::instance()))->confirm($token);

        $html = $this->render(['doi_confirm' => $token]);

        $this->assertStringContainsString('doi-status--already', $html);
        $this->assertStringContainsString('Your subscription is already confirmed.', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function testAnUnknownLinkSaysExpiredAndOffersTheForm(): void
    {
        $html = $this->render(['doi_confirm' => str_repeat('d', 64)]);

        $this->assertStringContainsString('doi-status--expired', $html);
        $this->assertStringContainsString('<form class="doi-form"', $html);
        $this->assertStringNotContainsString('class="doi-confirm"', $html);
    }

    public function testTheConfirmSnippetShowsNothingWithoutALink(): void
    {
        $app = $this->app([], ['request' => ['method' => 'GET']]);

        $this->assertSame('', trim($app->snippet('double-opt-in/confirm', [], true)));
    }

    public function testTheConfirmSnippetShowsTheConfirmStep(): void
    {
        $token = $this->pending();
        $app   = $this->app([], ['request' => ['method' => 'GET', 'query' => ['doi_confirm' => $token]]]);
        $html  = $app->snippet('double-opt-in/confirm', ['id' => 'nl'], true);

        $this->assertStringContainsString('class="doi-confirm"', $html);
        $this->assertStringNotContainsString('doi-form', $html);
    }

    /**
     * A pending signup in the test storage, with its token
     */
    protected function pending(): string
    {
        $optIn = new \TearoomOne\DoubleOptIn\OptIn($this->app());

        return $optIn->store->create(new \TearoomOne\DoubleOptIn\Signup('ada@example.org', ['news'], ['place' => 'Bern'], 'en', '/newsletter', time(), 'nl'));
    }

    public function testNoExtraFieldIsShownByDefault(): void
    {
        $html = $this->render([], ['fields' => []]);

        $this->assertStringContainsString('name="email"', $html);
        $this->assertSame(1, substr_count($html, 'class="doi-field '));
    }

    public function testOptionalFieldsAreMarked(): void
    {
        $html = $this->render();

        // firstname is optional, place is required in the test setup
        $this->assertMatchesRegularExpression('!for="nl-firstname">\s*First name\s*<span class="doi-optional">\(optional\)</span>!', $html);
        $this->assertDoesNotMatchRegularExpression('!for="nl-place">[^<]*<span class="doi-optional">!', $html);
        $this->assertMatchesRegularExpression('!name="place"[^>]*required!s', $html);
    }

    public function testFieldsTakeLabelAndTypeFromTheConfig(): void
    {
        $html = $this->render([], ['fields' => ['phone' => ['label' => ['en' => 'Phone'], 'type' => 'tel', 'key' => 'PHONE']]]);

        $this->assertMatchesRegularExpression('!for="nl-phone">\s*Phone!', $html);
        $this->assertStringContainsString('type="tel"', $html);
    }

    public function testTheClassGoesOnTheWrapper(): void
    {
        $this->assertStringContainsString('class="doi signup"', $this->render([], [], ['class' => 'signup']));
    }
}
