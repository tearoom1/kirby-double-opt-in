<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Akibeo\Altcha\Altcha;
use Kirby\Email\Email;
use SimpleCaptcha\Builder;
use TearoomOne\DoubleOptIn\Captcha;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class CaptchaTest extends TestCase
{
    protected function tearDown(): void
    {
        // The image captcha keeps its phrase in a session inside the temp folder,
        // which the parent removes: end the session first
        \Kirby\Cms\App::instance(null, true)?->session()->destroy();

        parent::tearDown();
    }

    protected function requireImage(): void
    {
        if (class_exists(Builder::class) === false || function_exists('imagecreatetruecolor') === false) {
            $this->markTestSkipped('s1syphos/php-simple-captcha or GD is not installed');
        }
    }

    protected function requireAltcha(): void
    {
        if (class_exists(Altcha::class) === false) {
            $this->markTestSkipped('akibeo/kirby-altcha is not installed');
        }
    }

    /**
     * Options for akibeo/kirby-altcha: a valid secret and work cheap enough for a test
     */
    protected function altchaProps(array $options = []): array
    {
        return ['options' => ['akibeo.altcha' => [
            'secret'  => str_repeat('test-secret-', 4),
            'cost'    => 10,
            'counter' => [5, 20],
            ...$options,
        ]]];
    }

    /**
     * Solves a challenge the way the widget does: tries every counter
     * until the derived key starts with the challenge's key prefix
     */
    protected function altchaPayload(): string
    {
        $challenge = Altcha::instance()->createChallenge();
        $solver    = new class (\Kirby\Cms\App::instance()) extends Altcha {
            public static function key(array $parameters, int $counter): string
            {
                return bin2hex(static::deriveKey($parameters, $counter));
            }
        };

        for ($counter = 0; $counter < 100; $counter++) {
            $key = $solver::key($challenge['parameters'], $counter);

            if (str_starts_with($key, $challenge['parameters']['keyPrefix'])) {
                return base64_encode(json_encode([
                    'challenge' => $challenge,
                    'solution'  => ['counter' => $counter, 'derivedKey' => $key],
                ]));
            }
        }

        $this->fail('No solution found');
    }

    public function testIsOffByDefault(): void
    {
        $optIn = $this->optIn();

        $this->assertNull($optIn->captcha->mode());
        $this->assertSame('sent', $optIn->request($this->validInput())->state);
        $this->assertStringNotContainsString('doi-captcha', $this->optIn()->config->kirby()->snippet('double-opt-in/form', [], true));
    }

    public function testAnUnknownCaptchaIsASetupProblem(): void
    {
        $optIn = $this->optIn(['captcha' => 'puzzle']);

        $this->assertContains('captcha must be false, "image" or "altcha", not "puzzle"', $optIn->problems());
        $this->assertSame('failed', $optIn->request($this->validInput())->state);
        $this->assertCount(0, Email::$emails);
    }

    public function testTheImageCaptchaNeedsTheRightAnswer(): void
    {
        $this->requireImage();

        $optIn = $this->optIn(['captcha' => 'image']);
        $optIn->config->kirby()->session()->set(Captcha::SESSION_KEY, 'k7x2m');

        $result = $optIn->request($this->validInput([Captcha::FIELD => 'wrong']));

        $this->assertSame('invalid', $result->state);
        $this->assertSame(['captcha'], array_keys($result->errors));
        $this->assertStringContainsString('characters from the picture', $result->errors['captcha']);
        $this->assertCount(0, Email::$emails);
    }

    public function testTheImageCaptchaAcceptsTheRightAnswerOnce(): void
    {
        $this->requireImage();

        $optIn   = $this->optIn(['captcha' => 'image']);
        $session = $optIn->config->kirby()->session();

        $session->set(Captcha::SESSION_KEY, 'k7x2m');
        $this->assertSame('sent', $optIn->request($this->validInput([Captcha::FIELD => ' K7X2M ']))->state);

        // The same answer does not work a second time
        $this->assertSame('invalid', $optIn->request($this->validInput(['email' => 'grace@example.org', Captcha::FIELD => 'k7x2m']))->state);
    }

    public function testAFieldErrorLeavesThePictureValid(): void
    {
        $this->requireImage();

        $optIn   = $this->optIn(['captcha' => 'image']);
        $session = $optIn->config->kirby()->session();
        $session->set(Captcha::SESSION_KEY, 'k7x2m');

        $result = $optIn->request($this->validInput(['email' => 'not an address', Captcha::FIELD => 'k7x2m']));

        $this->assertSame(['email'], array_keys($result->errors));
        $this->assertSame('k7x2m', $session->get(Captcha::SESSION_KEY));
    }

    public function testTheImageRouteDrawsANewPicture(): void
    {
        $this->requireImage();

        $app      = $this->app(['captcha' => 'image']);
        $response = $app->call('double-opt-in/captcha', 'GET');

        $this->assertSame(200, $response->code());
        $this->assertSame('image/jpeg', $response->type());
        $this->assertStringContainsString('no-store', $response->headers()['Cache-Control']);
        $this->assertMatchesRegularExpression('/^[a-z2-9]{5}$/', $app->session()->get(Captcha::SESSION_KEY));
    }

    public function testTheImageRouteIsGoneWhenTheCaptchaIsOff(): void
    {
        $this->assertFalse($this->app()->call('double-opt-in/captcha', 'GET'));
    }

    public function testTheFormShowsThePictureAndAField(): void
    {
        $this->requireImage();

        $app  = $this->app(['captcha' => 'image']);
        $html = html_entity_decode($app->snippet('double-opt-in/form', ['id' => 'nl'], true));

        $this->assertStringContainsString('data-doi-captcha="image"', $html);
        $this->assertMatchesRegularExpression('!<img\s+src="https://example.com/double-opt-in/captcha\?t=\d+"!', $html);
        $this->assertStringContainsString('name="doi_captcha"', $html);
        $this->assertStringContainsString('<label for="nl-captcha-input">Characters in the picture</label>', $html);
    }

    public function testTheFormShowsTheCaptchaErrorWithoutJavaScript(): void
    {
        $this->requireImage();

        $app  = $this->app(['captcha' => 'image'], ['request' => ['method' => 'GET', 'query' => ['doi' => 'invalid', 'doi_fields' => 'captcha']]]);
        $html = html_entity_decode($app->snippet('double-opt-in/form', ['id' => 'nl'], true));

        $this->assertStringContainsString('aria-describedby="nl-captcha-input-error"', $html);
        $this->assertStringContainsString('<p class="doi-error" id="nl-captcha-input-error">Please type the characters from the picture.', $html);
    }

    public function testAMissingAltchaPluginIsASetupProblem(): void
    {
        if (class_exists(Altcha::class)) {
            $this->markTestSkipped('akibeo/kirby-altcha is installed');
        }

        $this->assertContains('captcha "altcha" needs the plugin akibeo/kirby-altcha: composer require akibeo/kirby-altcha', $this->optIn(['captcha' => 'altcha'])->problems());
    }

    public function testAMissingAltchaSecretIsASetupProblem(): void
    {
        $this->requireAltcha();

        $optIn = $this->optIn(['captcha' => 'altcha'], ['options' => ['akibeo.altcha' => ['secret' => 'too-short']]]);

        $this->assertContains('captcha "altcha" needs a secret of at least 32 characters in the option akibeo.altcha.secret', $optIn->problems());
        $this->assertSame('failed', $optIn->request($this->validInput(['altcha' => 'eyJ9']))->state);
    }

    public function testAltchaAcceptsASolvedChallengeOnce(): void
    {
        $this->requireAltcha();

        $optIn   = $this->optIn(['captcha' => 'altcha'], $this->altchaProps());
        $payload = $this->altchaPayload();

        $this->assertSame([], $optIn->problems());
        $this->assertSame('sent', $optIn->request($this->validInput(['altcha' => $payload]))->state);

        $again = $optIn->request($this->validInput(['email' => 'grace@example.org', 'altcha' => $payload]));
        $this->assertSame('invalid', $again->state);
        $this->assertStringContainsString('expired', $again->errors['captcha']);
    }

    public function testAltchaRejectsAFormWithoutSolution(): void
    {
        $this->requireAltcha();

        $result = $this->optIn(['captcha' => 'altcha'], $this->altchaProps())->request($this->validInput());

        $this->assertSame('invalid', $result->state);
        $this->assertSame('Please confirm that you are not a robot.', $result->errors['captcha']);
    }

    public function testAltchaRejectsAForgedSolution(): void
    {
        $this->requireAltcha();

        $result = $this->optIn(['captcha' => 'altcha'], $this->altchaProps())->request($this->validInput(['altcha' => base64_encode('{"challenge":{}}')]));

        $this->assertSame('invalid', $result->state);
        $this->assertSame('Please confirm that you are not a robot.', $result->errors['captcha']);
    }

    public function testTheFormShowsTheAltchaWidgetInItsLanguage(): void
    {
        $this->requireAltcha();

        $app  = $this->app(['captcha' => 'altcha', 'language' => 'de'], $this->altchaProps());
        $html = html_entity_decode($app->snippet('double-opt-in/form', ['id' => 'nl'], true));

        $this->assertStringContainsString('data-doi-captcha="altcha"', $html);
        $this->assertStringContainsString('<altcha-widget challenge="https://example.com/altcha/challenge" language="de">', $html);
        $this->assertMatchesRegularExpression('!<script type="module" src="[^"]+/i18n/de\.js"></script>!', $html);
    }

    public function testUniformFormsSkipTheCaptcha(): void
    {
        $this->requireImage();

        $result = $this->optIn(['captcha' => 'image'])->request($this->validInput(), ['checkSpam' => false]);

        $this->assertSame('sent', $result->state);
    }
}
