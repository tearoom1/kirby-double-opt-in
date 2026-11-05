<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Cms\App;

/**
 * The script tag for sending the form in the background,
 * printed once per page even with several forms
 */
class Assets
{
    protected static bool $printed = false;

    public static function script(App|null $kirby = null): string
    {
        $kirby ??= App::instance();

        if (static::$printed === true || (new Config($kirby))->get('script', true) !== true) {
            return '';
        }

        $asset = $kirby->plugin('tearoom1/double-opt-in')?->asset('double-opt-in.js');

        if ($asset === null) {
            return '';
        }

        static::$printed = true;

        return '<script src="' . esc($asset->url(), 'attr') . '" defer></script>';
    }

    /**
     * For tests that render several pages in one process
     */
    public static function reset(): void
    {
        static::$printed = false;
    }
}
