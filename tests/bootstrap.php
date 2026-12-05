<?php

error_reporting(E_ALL);
ini_set('display_errors', 'on');

// The plugin logs provider and mail failures; keep test output clean
ini_set('error_log', getenv('DOI_TEST_LOG') ?: '/dev/null');

// Local PHP may be newer than Kirby's checked upper bound
define('KIRBY_PHP_VERSION_CHECK', false);

// A standalone checkout has its own vendor folder; inside a Kirby site
// (site/plugins/double-opt-in) the site's autoloader provides Kirby
$autoloadFiles = [
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../../vendor/autoload.php',
];

foreach ($autoloadFiles as $autoloadFile) {
    if (is_file($autoloadFile)) {
        require_once $autoloadFile;
        break;
    }
}

if (class_exists(\Kirby\Cms\App::class) !== true) {
    throw new RuntimeException('Unable to locate a Composer autoloader with Kirby CMS classes.');
}

// Plugin and test classes, also when the site's autoloader does not know them
spl_autoload_register(function (string $class): void {
    $map = [
        'TearoomOne\\DoubleOptIn\\Tests\\' => __DIR__ . '/',
        'TearoomOne\\DoubleOptIn\\'        => __DIR__ . '/../src/',
    ];

    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require_once $file;
            }

            return;
        }
    }
});

// The ALTCHA plugin for the captcha tests: next to this one inside a Kirby
// site, or installed by Composer into site/plugins of a standalone checkout
foreach ([__DIR__ . '/../../kirby-altcha/index.php', __DIR__ . '/../site/plugins/kirby-altcha/index.php'] as $altcha) {
    if (is_file($altcha) && \Kirby\Cms\App::plugin('akibeo/altcha') === null) {
        require_once $altcha;
    }
}

// Registers the plugin (options, routes, snippets, templates, translations)
require_once __DIR__ . '/../index.php';
