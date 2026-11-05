<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use Kirby\Email\Email;
use TearoomOne\DoubleOptIn\Tests\TestCase;
use Uniform\Actions\DoubleOptInAction;
use Uniform\Exceptions\PerformerException;
use Uniform\Form;

class UniformActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (class_exists(Form::class) === false) {
            $this->markTestSkipped('Uniform is not installed');
        }
    }

    protected function form(array $body): Form
    {
        $this->app([], ['request' => ['method' => 'POST', 'body' => $body]]);

        return new Form(['email' => ['rules' => ['required', 'email']], 'place' => []]);
    }

    public function testStartsTheOptInFromAUniformForm(): void
    {
        $action = new DoubleOptInAction($this->form($this->validInput(['lists' => ['events']])), ['returnUrl' => '/kontakt']);
        $action->perform();

        $this->assertCount(1, Email::$emails);
        $this->assertStringContainsString('Events', Email::$emails[0]->body()->text());
    }

    public function testFailsWithTheFieldThatIsWrong(): void
    {
        $action = new DoubleOptInAction($this->form($this->validInput(['lists' => []])));

        try {
            $action->perform();
            $this->fail('Expected a PerformerException');
        } catch (PerformerException $e) {
            $this->assertSame('lists', $e->getKey());
        }
    }

    public function testCanOfferFixedLists(): void
    {
        $action = new DoubleOptInAction($this->form($this->validInput(['lists' => null])), ['lists' => ['news']]);
        $action->perform();

        $this->assertCount(1, Email::$emails);
    }
}
