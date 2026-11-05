<?php

namespace TearoomOne\DoubleOptIn\Tests\Unit;

use TearoomOne\DoubleOptIn\Config;
use TearoomOne\DoubleOptIn\Lists;
use TearoomOne\DoubleOptIn\Texts;
use TearoomOne\DoubleOptIn\Tests\TestCase;

class TextsTest extends TestCase
{
    protected function multilang(array $options = []): \Kirby\Cms\App
    {
        return $this->app($options, [
            'languages' => [
                ['code' => 'de', 'default' => true, 'translations' => ['tearoom1.double-opt-in.form.submit' => 'Jetzt eintragen']],
                ['code' => 'en'],
                ['code' => 'it'],
            ],
        ]);
    }

    public function testSingleLanguageSitesUseTheLanguageOption(): void
    {
        $texts = new Texts(new Config($this->app(['language' => 'de'])));

        $this->assertSame('de', $texts->language('fr'));
        $this->assertSame('Anmelden', $texts->get('form.submit'));
    }

    public function testShipsGermanEnglishAndItalian(): void
    {
        $texts = new Texts(new Config($this->multilang()));

        $this->assertSame('Subscribe', $texts->get('form.submit', 'en'));
        $this->assertSame('Iscriversi', $texts->get('form.submit', 'it'));
    }

    public function testEveryLanguageHasEveryKey(): void
    {
        $base = __DIR__ . '/../../translations/';
        $en   = array_keys(require $base . 'en.php');

        foreach (['de', 'it'] as $code) {
            $this->assertSame([], array_values(array_diff($en, array_keys(require $base . $code . '.php'))), $code);
        }
    }

    public function testLanguageVariablesOverrideThePluginStrings(): void
    {
        $texts = new Texts(new Config($this->multilang()));

        $this->assertSame('Jetzt eintragen', $texts->get('form.submit', 'de'));
    }

    public function testTheTextsOptionOverridesEverything(): void
    {
        $texts = new Texts(new Config($this->multilang([
            'texts' => [
                'de'          => ['form.submit' => 'Abonnieren'],
                'form.email'  => ['de' => 'Deine E-Mail', 'en' => 'Your email'],
            ],
        ])));

        $this->assertSame('Abonnieren', $texts->get('form.submit', 'de'));
        $this->assertSame('Deine E-Mail', $texts->get('form.email', 'de'));
        $this->assertSame('Your email', $texts->get('form.email', 'en'));
    }

    public function testUnknownLanguagesFallBackToTheDefault(): void
    {
        $texts = new Texts(new Config($this->multilang()));

        $this->assertSame('de', $texts->language('fr'));
        $this->assertSame('it', $texts->language('it'));
    }

    public function testPlaceholdersAreReplaced(): void
    {
        $texts = new Texts(new Config($this->app()));

        $this->assertSame('The link is valid for 7 days.', $texts->get('mail.expiry', 'en', ['days' => 7]));
    }

    public function testListDescriptionsPerLanguage(): void
    {
        $config = new Config($this->multilang(['lists' => [
            'news'   => ['label' => 'News', 'description' => ['de' => 'Monatlich', 'en' => 'Monthly']],
            'events' => ['label' => 'Events'],
        ]]));
        $lists = new Lists($config, new Texts($config));

        $this->assertSame('Monatlich', $lists->description('news', 'de'));
        $this->assertSame('Monthly', $lists->description('news', 'en'));
        $this->assertSame('Monatlich', $lists->description('news', 'it'));
        $this->assertNull($lists->description('events', 'de'));
    }

    public function testListLabelsPerLanguage(): void
    {
        $config = new Config($this->multilang());
        $lists  = new Lists($config, new Texts($config));

        $this->assertSame('Neuigkeiten', $lists->label('news', 'de'));
        $this->assertSame('News', $lists->label('news', 'en'));
        $this->assertSame('Neuigkeiten', $lists->label('news', 'it'));
        $this->assertSame('Events', $lists->label('events', 'it'));
    }
}
