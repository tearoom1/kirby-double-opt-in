<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Cms\App;

/**
 * Tags for the bundled script and default stylesheet,
 * printed once per page even with several forms
 */
class Assets
{
    /** @var array<string, bool> */
    protected static array $printed = [];

    /**
     * The script that sends the form and confirms links in the background
     */
    public static function script(App|null $kirby = null): string
    {
        $url = static::url('script', 'double-opt-in.js', $kirby);

        return $url !== null ? '<script src="' . esc($url, 'attr') . '" defer></script>' : '';
    }

    /**
     * The default stylesheet; sites turn it off with `'styles' => false`
     */
    public static function styles(App|null $kirby = null): string
    {
        $url = static::url('styles', 'double-opt-in.css', $kirby);

        return $url !== null ? '<link rel="stylesheet" href="' . esc($url, 'attr') . '">' : '';
    }

    /**
     * For tests that render several pages in one process
     */
    public static function reset(): void
    {
        static::$printed = [];
    }

    protected static function url(string $option, string $file, App|null $kirby): string|null
    {
        $kirby ??= App::instance();

        if ((static::$printed[$file] ?? false) === true || (new Config($kirby))->get($option, true) !== true) {
            return null;
        }

        $asset = $kirby->plugin('tearoom1/double-opt-in')?->asset($file);

        if ($asset === null) {
            return null;
        }

        static::$printed[$file] = true;

        return $asset->url();
    }
}
