<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Toolkit\I18n;

/**
 * Interface strings in an explicit language. Sites override them
 * through their language variables (multilingual) or the `texts` option.
 */
class Texts
{
    public const PREFIX = 'tearoom1.double-opt-in.';

    public function __construct(protected Config $config)
    {
    }

    /**
     * The language a request runs in: the given code if the site knows it,
     * else the current or default language, else the `language` option
     */
    public function language(string|null $code = null): string
    {
        $kirby = $this->config->kirby();

        if ($kirby->multilang() === true) {
            if ($code !== null && $kirby->language($code) !== null) {
                return $code;
            }

            return ($kirby->language() ?? $kirby->defaultLanguage())->code();
        }

        return (string)$this->config->get('language', 'en');
    }

    public function get(string $key, string|null $language = null, array $replace = []): string
    {
        $language = $this->language($language);

        // Per-site overrides from the `texts` option win
        $custom = $this->config->get('texts', []);
        $text   = $custom[$language][$key] ?? $custom[$key] ?? null;

        if (is_array($text) === true) {
            $text = $text[$language] ?? reset($text);
        }

        // Language variables of the site come next. Kirby itself no longer lets
        // them shadow plugin strings (5.6), so they are read here directly.
        $text ??= $this->config->kirby()->language($language)?->translations()[static::PREFIX . $key] ?? null;

        $text ??= I18n::translate(static::PREFIX . $key, null, $language);
        $text ??= I18n::translate(static::PREFIX . $key, null, 'en');
        $text ??= $key;

        foreach ($replace as $name => $value) {
            $text = str_replace('{' . $name . '}', (string)$value, $text);
        }

        return $text;
    }

    /**
     * Picks one language from a label given as string or language => string
     */
    public function pick(string|array|null $label, string|null $language = null): string|null
    {
        if (is_array($label) === false) {
            return $label;
        }

        $language = $this->language($language);
        $kirby    = $this->config->kirby();
        $default  = $kirby->defaultLanguage()?->code();

        return $label[$language] ?? ($default !== null ? $label[$default] ?? null : null) ?? reset($label) ?: null;
    }
}
