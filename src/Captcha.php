<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Cms\Response;
use Akibeo\Altcha\Altcha;
use Akibeo\Altcha\AltchaException;
use SimpleCaptcha\Builder;

/**
 * Optional captcha for the signup form (ADR 0009): off by default,
 * 'image' (typed characters, package s1syphos/php-simple-captcha) or
 * 'altcha' (proof of work in the browser, plugin akibeo/kirby-altcha).
 * Both load outside the page, so the form page can be cached.
 */
class Captcha
{
    public const FIELD       = 'doi_captcha';
    public const SESSION_KEY = 'tearoom1.double-opt-in.captcha';

    public function __construct(protected Config $config)
    {
    }

    /**
     * 'image', 'altcha' or null when off
     */
    public function mode(): string|null
    {
        $mode = $this->config->get('captcha', false);

        return $mode === false || $mode === null || $mode === '' ? null : (string)$mode;
    }

    /**
     * A setup problem, so a missing package never leaves the form unprotected
     */
    public function problem(): string|null
    {
        return match ($this->mode()) {
            null     => null,
            'image'  => match (true) {
                class_exists(Builder::class) === false          => 'captcha "image" needs the package s1syphos/php-simple-captcha: composer require s1syphos/php-simple-captcha',
                function_exists('imagecreatetruecolor') === false => 'captcha "image" needs the GD extension of PHP',
                default                                          => null,
            },
            'altcha' => match (true) {
                class_exists(Altcha::class) === false => 'captcha "altcha" needs the plugin akibeo/kirby-altcha: composer require akibeo/kirby-altcha',
                static::altchaSecretMissing()         => 'captcha "altcha" needs a secret of at least 32 characters in the option akibeo.altcha.secret',
                default                               => null,
            },
            default  => 'captcha must be false, "image" or "altcha", not "' . $this->mode() . '"',
        };
    }

    /**
     * Null when solved, else the text key of the error to show
     */
    public function check(array $input): string|null
    {
        return match ($this->mode()) {
            'image'  => $this->checkImage($input),
            'altcha' => $this->checkAltcha($input),
            default  => null,
        };
    }

    /**
     * The image route: a new phrase in the session and its picture
     */
    public function image(): Response
    {
        $options = (array)$this->config->get('captchaImage', []);
        $length  = max(3, (int)($options['length'] ?? 5));
        $charset = (string)($options['charset'] ?? 'abcdefghijkmnpqrstuvwxyz23456789');
        $phrase  = static::quietly(fn () => Builder::buildPhrase($length, $charset));

        $this->config->kirby()->session()->set(static::SESSION_KEY, $phrase);

        $image = static::quietly(fn () => Builder::create($phrase)->build(
            (int)($options['width'] ?? 160),
            (int)($options['height'] ?? 48),
        )->fetch(90, 'jpg'));

        return new Response($image, 'image/jpeg', 200, [
            'Cache-Control' => 'no-store, max-age=0',
            'X-Robots-Tag'  => 'noindex',
        ]);
    }

    /**
     * The image route's URL; the time keeps a cached page from showing an old picture
     */
    public function imageUrl(): string
    {
        return $this->config->kirby()->url('index') . '/' . $this->config->routePrefix() . '/captcha';
    }

    protected function checkImage(array $input): string|null
    {
        $answer = trim((string)(is_scalar($input[static::FIELD] ?? null) ? $input[static::FIELD] : ''));

        // Each picture counts once: a wrong answer needs a new one
        $phrase = $this->config->kirby()->session()->pull(static::SESSION_KEY);

        if ($answer === '' || is_string($phrase) === false || static::quietly(fn () => Builder::create()->compare($answer, $phrase)) === false) {
            return 'error.captcha.image';
        }

        return null;
    }

    /**
     * Runs the image library without its PHP 8.4 deprecation notices
     * (lcg_value(), implicitly nullable parameters), which Kirby's error
     * handler would turn into a failed request
     */
    protected static function quietly(callable $callback): mixed
    {
        $level = error_reporting(error_reporting() & ~E_DEPRECATED);

        try {
            return $callback();
        } finally {
            error_reporting($level);
        }
    }

    protected function checkAltcha(array $input): string|null
    {
        $altcha  = Altcha::instance($this->config->kirby());
        $payload = $input[$altcha->fieldName()] ?? null;

        // A misconfigured plugin throws; problem() reports it, this keeps the form closed
        try {
            $verified = $altcha->verify(is_string($payload) ? $payload : '');
        } catch (AltchaException) {
            return 'error.captcha.altcha';
        }

        return match (true) {
            $verified === true                                 => null,
            in_array($altcha->error(), ['expired', 'replay'], true) => 'error.captcha.expired',
            default                                            => 'error.captcha.altcha',
        };
    }

    /**
     * The ALTCHA widget in the form's language. akibeo/kirby-altcha knows
     * the language only on multi-language sites; elsewhere this adds the
     * widget translation for the plugin's own `language` option.
     */
    public function altchaWidget(string $language): string
    {
        $altcha = Altcha::instance($this->config->kirby());
        $code   = strtolower(substr($language, 0, 2));
        $attrs  = [];
        $script = '';

        if ($altcha->language() === null && $code !== 'en') {
            $root = $this->config->kirby()->plugin('akibeo/altcha')?->root();

            if ($root !== null && is_file($root . '/assets/i18n/' . $code . '.js') === true) {
                $attrs['language'] = $code;
                $script = '<script type="module" src="' . esc($altcha->assetUrl('i18n/' . $code . '.js'), 'attr') . '"></script>';
            }
        }

        return $altcha->render($attrs) . $script;
    }

    /**
     * akibeo/kirby-altcha refuses secrets shorter than 32 characters
     */
    protected static function altchaSecretMissing(): bool
    {
        $secret = Altcha::instance()->option('secret', '');

        return strlen(trim(is_string($secret) ? $secret : '')) < 32;
    }
}
