<?php

/**
 * Kirby Double Opt-in: newsletter signup with double opt-in.
 * Visitors choose their lists, the plugin confirms by mail
 * and hands the signup to a provider (Infomaniak first).
 *
 * @author  Mathis Koblin
 * @license MIT
 */

use Kirby\Cms\App as Kirby;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Routes;

// Classes without Composer (git submodule or download)
load([
    'TearoomOne\\DoubleOptIn\\Assets'                          => 'src/Assets.php',
    'TearoomOne\\DoubleOptIn\\Captcha'                         => 'src/Captcha.php',
    'TearoomOne\\DoubleOptIn\\Config'                          => 'src/Config.php',
    'TearoomOne\\DoubleOptIn\\Fields'                          => 'src/Fields.php',
    'TearoomOne\\DoubleOptIn\\Lists'                           => 'src/Lists.php',
    'TearoomOne\\DoubleOptIn\\Mailer'                          => 'src/Mailer.php',
    'TearoomOne\\DoubleOptIn\\OptIn'                           => 'src/OptIn.php',
    'TearoomOne\\DoubleOptIn\\PendingStore'                    => 'src/PendingStore.php',
    'TearoomOne\\DoubleOptIn\\Result'                          => 'src/Result.php',
    'TearoomOne\\DoubleOptIn\\Routes'                          => 'src/Routes.php',
    'TearoomOne\\DoubleOptIn\\Signup'                          => 'src/Signup.php',
    'TearoomOne\\DoubleOptIn\\SpamGuard'                       => 'src/SpamGuard.php',
    'TearoomOne\\DoubleOptIn\\Subscriber'                      => 'src/Subscriber.php',
    'TearoomOne\\DoubleOptIn\\Texts'                           => 'src/Texts.php',
    'TearoomOne\\DoubleOptIn\\Providers\\BrevoProvider'        => 'src/Providers/BrevoProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\CallbackProvider'     => 'src/Providers/CallbackProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\CleverReachProvider'  => 'src/Providers/CleverReachProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\HttpProvider'         => 'src/Providers/HttpProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\MailchimpProvider'    => 'src/Providers/MailchimpProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\MailerLiteProvider'   => 'src/Providers/MailerLiteProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\ManagesSubscribers'   => 'src/Providers/ManagesSubscribers.php',
    'TearoomOne\\DoubleOptIn\\Providers\\NeedsLists'           => 'src/Providers/NeedsLists.php',
    'TearoomOne\\DoubleOptIn\\Providers\\ProviderOptIn'        => 'src/Providers/ProviderOptIn.php',
    'TearoomOne\\DoubleOptIn\\Providers\\RapidmailProvider'    => 'src/Providers/RapidmailProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\SendsJson'            => 'src/Providers/SendsJson.php',
    'TearoomOne\\DoubleOptIn\\Providers\\HttpClient'           => 'src/Providers/HttpClient.php',
    'TearoomOne\\DoubleOptIn\\Providers\\InfomaniakProvider'   => 'src/Providers/InfomaniakProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\LogProvider'          => 'src/Providers/LogProvider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\Provider'             => 'src/Providers/Provider.php',
    'TearoomOne\\DoubleOptIn\\Providers\\ProviderException'    => 'src/Providers/ProviderException.php',
    'TearoomOne\\DoubleOptIn\\Providers\\ProviderFactory'      => 'src/Providers/ProviderFactory.php',
    // Only used when Uniform is installed and the site calls $form->doubleOptInAction()
    'Uniform\\Actions\\DoubleOptInAction'                      => 'src/Uniform/DoubleOptInAction.php',
], __DIR__);

Kirby::plugin('tearoom1/double-opt-in', [
    'options' => [
        'provider'      => null,          // required: infomaniak, brevo, mailchimp, mailerlite, cleverreach, rapidmail, http, log,
                                          // a name from `providers`, a Provider or a closure
        'optIn'         => 'plugin',      // 'plugin': the plugin confirms by mail; 'provider': the provider's own double opt-in
        'providers'     => [],            // name => fn (array $options, Kirby $kirby): Provider
        'infomaniak'    => [],            // token, domain (default: env INFOMANIAK_NEWSLETTER_TOKEN / _DOMAIN), timeout
        'brevo'         => [],            // apiKey; for optIn 'provider': templateId, redirectionUrl
        'mailchimp'     => [],            // apiKey, audience; groups as 'interests' (default) or 'tags'
        'mailerlite'    => [],            // token
        'cleverreach'   => [],            // clientId, clientSecret
        'rapidmail'     => [],            // username, password (API user)
        'http'          => [],            // url, method, headers, body, format, perGroup, doi
        'log'           => [],            // file (default: site logs/double-opt-in.log)
        'lists'         => [],            // key => ['label' => string|array, 'group' => id|name, 'checked' => bool]
        'proof'         => [],            // consent proof after the plugin's confirmation: confirmedAt => field key,
                                          // ip => field key (or true for the provider's own field), format => date format
        'fields'        => [],            // name => ['label' => string|array, 'key' => provider key, 'required' => bool, 'type' => 'text']
        'from'          => null,          // sender address, default no-reply@<host>
        'fromName'      => null,          // sender name, default site title
        'replyTo'       => null,
        'expiry'        => 7,             // days until a pending signup and its link expire
        'manageExpiry'  => 24,            // hours a link to the manage page stays valid (usable many times)
        'resendMinutes' => 10,            // a repeated signup within this time sends no new mail
        'minSeconds'    => 3,             // minimum fill-in time, 0 disables the timer
        'honeypot'      => 'website',     // name of the honeypot field
        'captcha'       => false,         // false, 'image' (needs s1syphos/php-simple-captcha) or 'altcha' (needs akibeo/kirby-altcha)
        'captchaImage'  => [],            // image captcha: width, height, length, charset
        'secret'        => null,          // signing secret, default a random one in the storage folder
        'storage'       => null,          // folder for pending signups, default storage/ or cache/ root + /double-opt-in
        'route'         => 'double-opt-in',
        'script'        => true,          // bundled script: sends the form and confirms links in the background
        'styles'        => true,          // bundled default stylesheet for the form
        'confirmStep'   => 'button',      // fallback page without a form page: 'button' or 'direct' (the link confirms)
        'page'          => null,          // page ID for the final states instead of the form's own page
        'language'      => 'en',          // language of single-language sites
        'texts'         => [],            // per-site text overrides: [lang => [key => text]] or [key => [lang => text]]
    ],
    'routes' => fn (Kirby $kirby) => Routes::all($kirby),
    'snippets' => [
        'double-opt-in/form'    => __DIR__ . '/snippets/form.php',
        'double-opt-in/confirm' => __DIR__ . '/snippets/confirm.php',
        'double-opt-in/manage'  => __DIR__ . '/snippets/manage.php',
        'double-opt-in/lists'   => __DIR__ . '/snippets/lists.php',
        'double-opt-in/status'  => __DIR__ . '/snippets/status.php',
        'double-opt-in/captcha' => __DIR__ . '/snippets/captcha.php',
        'double-opt-in/page'    => __DIR__ . '/snippets/page.php',
    ],
    'templates' => [
        'emails/double-opt-in/confirm'      => __DIR__ . '/templates/emails/confirm.text.php',
        'emails/double-opt-in/confirm.html' => __DIR__ . '/templates/emails/confirm.html.php',
        'emails/double-opt-in/manage'       => __DIR__ . '/templates/emails/manage.text.php',
        'emails/double-opt-in/manage.html'  => __DIR__ . '/templates/emails/manage.html.php',
    ],
    'translations' => [
        'de' => require __DIR__ . '/translations/de.php',
        'en' => require __DIR__ . '/translations/en.php',
        'it' => require __DIR__ . '/translations/it.php',
    ],
    'commands' => [
        'double-opt-in:cleanup' => [
            'description' => 'Deletes expired pending signups',
            'args'        => [],
            'command'     => static function ($cli): void {
                $count = OptIn::for($cli->kirby())->cleanup();
                $cli->success($count . ' expired pending signup(s) deleted');
            },
        ],
    ],
]);
