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

    public function testTheClassGoesOnTheWrapper(): void
    {
        $this->assertStringContainsString('class="doi signup"', $this->render([], [], ['class' => 'signup']));
    }
}
