<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use TearoomOne\DoubleOptIn\Config;
use TearoomOne\DoubleOptIn\SpamGuard;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class SpamGuardTest extends TestCase
{
    protected function guard(array $options = []): SpamGuard
    {
        return new SpamGuard(new Config($this->app(['minSeconds' => 3, ...$options])));
    }

    public function testAcceptsAHumanAfterTheMinimumTime(): void
    {
        $guard = $this->guard();
        $input = ['doi_time' => $guard->stamp(time() - 10), 'website' => ''];

        $this->assertFalse($guard->isSpam($input));
    }

    public function testRejectsAFilledHoneypot(): void
    {
        $guard = $this->guard();
        $input = ['doi_time' => $guard->stamp(time() - 10), 'website' => 'https://spam.example'];

        $this->assertTrue($guard->isSpam($input));
    }

    public function testRejectsASubmissionThatIsTooFast(): void
    {
        $guard = $this->guard();

        $this->assertTrue($guard->isSpam(['doi_time' => $guard->stamp(time() - 1)]));
    }

    public function testRejectsAMissingOrForgedStamp(): void
    {
        $guard = $this->guard();
        $old   = time() - 100;

        $this->assertTrue($guard->isSpam([]));
        $this->assertTrue($guard->isSpam(['doi_time' => (string)$old]));
        $this->assertTrue($guard->isSpam(['doi_time' => $old . '.' . str_repeat('0', 64)]));
    }

    public function testAStampFromAnotherSecretIsInvalid(): void
    {
        $stamp = $this->guard(['secret' => 'one'])->stamp(time() - 10);

        $this->assertTrue($this->guard(['secret' => 'two'])->isSpam(['doi_time' => $stamp]));
    }

    public function testTheTimerCanBeDisabled(): void
    {
        $this->assertFalse($this->guard(['minSeconds' => 0])->isSpam([]));
    }

    public function testTheGeneratedSecretIsKeptInTheStorageFolder(): void
    {
        $guard = $this->guard();
        $stamp = $guard->stamp(time() - 10);

        $this->assertFileExists($this->tempDir . '/pending/.secret');
        $this->assertFalse($this->guard()->isSpam(['doi_time' => $stamp]));
    }

    public function testTheHoneypotNameIsConfigurable(): void
    {
        $guard = $this->guard(['honeypot' => 'url', 'minSeconds' => 0]);

        $this->assertTrue($guard->isSpam(['url' => 'x']));
        $this->assertFalse($guard->isSpam(['website' => 'x']));
    }
}
