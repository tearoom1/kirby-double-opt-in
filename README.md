# Kirby Double Opt-in

Newsletter signup with double opt-in for [Kirby](https://getkirby.com). Visitors choose one or more newsletters in a single form, confirm by email, and only then does the plugin hand the signup to your newsletter service. [Infomaniak Newsletter](https://www.infomaniak.com/en/marketing-events/newsletter) is the first provider; others can be added with a small class or a closure.

Why: the embeddable forms of many newsletter services fix the groups per form, so visitors cannot pick which lists they want. And APIs such as Infomaniak's add subscribers as active at once, without a confirmation step. This plugin does the confirmation itself and calls the API only for confirmed addresses.

## How it works

1. The form posts email, chosen lists and extra fields to `/double-opt-in/subscribe`.
2. The plugin checks the honeypot and the minimum fill-in time, validates the input and stores the signup as a pending entry with a single-use token, outside the content folder.
3. It sends a confirmation mail through Kirby's mailer, in the visitor's language.
4. The link in the mail leads back to the page with the form (`?doi_confirm=<token>#newsletter`). There the snippet confirms in the background as soon as the page loads and shows the result in the site's layout; the visitor clicks nothing. Mail scanners fetch links but run no JavaScript, so they never confirm. Without JavaScript the page shows one confirm button instead.
5. On confirmation, the plugin maps lists to provider groups and fields to provider field keys, calls the provider and deletes the pending entry. A second click on the link says "already confirmed".

Pending entries expire after 7 days (configurable) and are cleaned up on every signup, or with a CLI command.

## Requirements

- Kirby 5
- PHP 8.2 or newer
- A working mail setup in Kirby (`email.transport`)

## Installation

### Composer

```text
composer require tearoom1/kirby-double-opt-in
```

### Git submodule

```text
git submodule add https://github.com/tearoom1/kirby-double-opt-in.git site/plugins/double-opt-in
```

### Download

Download this repository and copy it to `site/plugins/double-opt-in`.

## Quick start

`site/config/config.php`:

```php
return [
    'tearoom1.double-opt-in' => [
        'provider' => 'infomaniak',
        'infomaniak' => [
            // Leave out to read INFOMANIAK_NEWSLETTER_TOKEN and INFOMANIAK_NEWSLETTER_DOMAIN from the environment
            'token'  => getenv('INFOMANIAK_NEWSLETTER_TOKEN'),
            'domain' => getenv('INFOMANIAK_NEWSLETTER_DOMAIN'),
        ],
        'from' => 'newsletter@example.com',
        'lists' => [
            'news'   => ['label' => ['en' => 'News', 'de' => 'Neuigkeiten'], 'group' => 12345, 'checked' => true],
            'events' => ['label' => ['en' => 'Events', 'de' => 'Termine'], 'group' => 12346],
        ],
        'fields' => [
            'firstname' => ['key' => 'firstname', 'autocomplete' => 'given-name'],
            'place'     => ['key' => 'city', 'label' => ['en' => 'Place', 'de' => 'Wohnort']],
        ],
    ],
];
```

In a template:

```php
<?php snippet('double-opt-in/form') ?>
```

Keep the token out of the repository: set it as an environment variable on the server, or in a config file that is not committed (for example `site/config/config.<host>.php`).

While you build the form, use the dry-run provider. It writes confirmed signups to `site/logs/double-opt-in.log` instead of calling a service:

```php
'provider' => 'log',
```

## The form

```php
<?php snippet('double-opt-in/form', [
    'id'     => 'newsletter',       // ID of the wrapper and anchor for the way back, default 'newsletter'
    'lists'  => ['news', 'events'], // offered lists, default all
    'fields' => ['firstname'],      // shown extra fields, default all
    'class'  => 'newsletter-signup',// extra class on the wrapper
    'submit' => 'Sign up',          // button text, default from the translations
]) ?>
```

- With one list, the form shows no checkboxes and subscribes to that list.
- With several lists, at least one must be chosen.
- With JavaScript, the bundled script sends the form in the background: no page load, the button is disabled while sending, the message appears in the status line (a live region), and field errors appear below their fields. Focus moves to the first invalid field, or to the message.
- After a successful signup only the message stays; the form is removed.
- Without JavaScript, the form posts normally and the visitor lands back on the same page with `?doi=sent` (or `invalid`, `failed`). The snippet then shows the message, hides the form after `sent`, and shows the field errors after `invalid`.
- The same snippet is where the confirmation link lands. It shows "Confirming your subscription …", then "Thank you, your subscription is confirmed." (or already confirmed, link no longer valid, try again later). Opening the page never confirms on the server; only the script's background request or the button does. For an expired link the form is shown again.

The script and the stylesheet are served from the plugin's assets (`/media/plugins/tearoom1/double-opt-in/…`) and printed once per page. Turn the script off with `'script' => false` if you bundle your own; the JSON answers below have everything it needs. Without the script, links still work through the confirm button.

Copy `snippets/form.php` to `site/snippets/double-opt-in/form.php` to change the markup. Keep the `data-doi` wrapper with its status line, the `doi-confirm` form, the hidden fields `doi_lang`, `doi_return`, `doi_anchor`, `doi_time` and the honeypot.

### Styles

The default stylesheet (`assets/double-opt-in.css`) lays the form out as one column: labels above fields, the list choice as a fieldset with its legend and one checkbox per line, and an outlined button. Colours follow the site's text colour, so light and dark themes work without changes. Text fields use zero-specificity selectors, so your own field styles win.

Adjust it with custom properties on `.doi`:

| Property | Default | Use |
|---|---|---|
| `--doi-space` | `1.25rem` | Space between fields |
| `--doi-space-small` | `0.5rem` | Label to field, between checkboxes |
| `--doi-radius` | `0.375rem` | Corners of fields and button |
| `--doi-border` | text colour at 35 % | Field borders |
| `--doi-accent` | `currentColor` | Checkboxes and focus ring |
| `--doi-error` | red mixed with the text colour | Error messages |
| `--doi-label-weight` | `500` | Labels, legend, button |
| `--doi-small` | `0.875em` | Error messages |
| `--doi-button-bg` | `transparent` | Button background; set it for a filled button |
| `--doi-button-text` | `currentColor` | Button text |
| `--doi-button-border` | `currentColor` | Button border |

```css
.doi {
  --doi-accent: #2f5d50;
  --doi-button-bg: #2f5d50;
  --doi-button-text: #fff;
  --doi-button-border: #2f5d50;
}
```

Or turn it off with `'styles' => false` and style the classes yourself: `doi` (wrapper), `doi-status` and `doi-status--{state}` (empty until there is a message), `doi-form`, `doi-field`, `doi-error`, `doi-lists`, `doi-list`, `doi-submit` and `doi-confirm`. Invalid controls carry `aria-invalid="true"`; the honeypot sits in a `hidden` wrapper.

### Your own JavaScript

Post the same fields with `Accept: application/json` and you get JSON instead of a redirect:

```json
{"ok": false, "state": "invalid", "errors": {"email": "Please enter a valid email address."}, "message": "Please check the marked fields."}
```

Status codes: 200 for `sent`, 422 for `invalid`, 500 for `failed`.

To confirm a link yourself, POST to `/double-opt-in/confirm/<token>` with `Accept: application/json`. The answer has the same shape; states are `confirmed`, `already` (200), `expired` (410) and `failed` (503).

## Options

All options live under `tearoom1.double-opt-in`.

| Option | Default | Description |
|---|---|---|
| `provider` | `null` | `'infomaniak'`, `'log'`, a name from `providers`, a `Provider` instance or a closure returning one |
| `providers` | `[]` | Your own providers: `name => fn (array $options, Kirby $kirby): Provider` |
| `infomaniak` | `[]` | `token`, `domain`, `timeout` (seconds, default 10) |
| `log` | `[]` | `file` for the dry run, default `site/logs/double-opt-in.log` |
| `lists` | `[]` | `key => ['label' => string or [lang => string], 'group' => ID or name, 'checked' => bool]` |
| `fields` | `[]` | `name => ['label' => …, 'key' => provider field key, 'required' => bool, 'type' => 'text', 'autocomplete' => …]` |
| `from` | `no-reply@<host>` | Sender address of the confirmation mail |
| `fromName` | site title | Sender name |
| `replyTo` | `from` | Reply-to address |
| `expiry` | `7` | Days until a pending signup and its link expire |
| `resendMinutes` | `10` | A repeated signup for the same address within this time updates the pending entry without a new mail |
| `minSeconds` | `3` | Minimum time between rendering and sending the form; `0` disables it |
| `honeypot` | `'website'` | Name of the honeypot field |
| `secret` | `null` | Secret for signing the time field; by default a random one is created in the storage folder |
| `storage` | see below | Folder for pending signups |
| `route` | `'double-opt-in'` | Path prefix of the plugin routes |
| `script` | `true` | Print the bundled script that sends the form in the background |
| `styles` | `true` | Print the bundled default stylesheet |
| `confirmStep` | `'button'` | Only for the fallback page (see below): `'button'` shows a confirm button, `'direct'` confirms when the link opens |
| `page` | `null` | Page ID that receives the final states of the no-JavaScript button (`?doi=confirmed`, …) instead of the form's own page |
| `language` | `'en'` | Language of single-language sites (`de`, `en`, `it` are included) |
| `texts` | `[]` | Text overrides, see [Texts](#texts-and-languages) |

Options that take values (`lists`, `fields`, `texts`, …) also accept a closure that receives the Kirby instance, so lists can come from site content:

```php
'lists' => function ($kirby) {
    $lists = [];

    foreach ($kirby->site()->newsletters()->toStructure() as $item) {
        $lists[$item->key()->value()] = ['label' => $item->label()->value(), 'group' => $item->group()->value()];
    }

    return $lists;
},
```

Keep list keys stable: pending signups store the keys, not the groups.

### Lists and fields

Visitors only ever send list keys. The plugin turns them into provider groups, so nobody can add themselves to a group you did not offer. A plain string is short for label and group name: `'events' => 'Events'`.

Extra fields are trimmed, cut to 200 characters and passed to the provider under their `key`. A plain string is short for the provider key: `'firstname' => 'firstname'`. Labels come from the field definition or from the translation `tearoom1.double-opt-in.field.<name>` (`name`, `firstname`, `lastname`, `place` are included).

## Providers

### Infomaniak

Uses [`POST /1/newsletters/{domain}/subscribers`](https://developer.infomaniak.com/docs/api/post/1/newsletters/%7Bdomain%7D/subscribers). The call is non-destructive: an existing subscriber is updated and the given groups are added, existing groups stay.

You need:

- **API token** from the Infomaniak Manager (Profile → Developer → API tokens) with access to the Newsletter product.
- **Domain ID**: the numeric ID of your newsletter domain. It is part of the Manager URL when you open the newsletter tool, and the API lists it.
- **Group IDs** for `lists`: list them with `GET https://api.infomaniak.com/1/newsletters/{domain}/groups`. Group names work too, but Infomaniak creates a new group when a name does not exist yet, so IDs are safer.
- **Field keys** for `fields`: `GET https://api.infomaniak.com/1/newsletters/{domain}/fields`.

```text
curl -H "Authorization: Bearer $TOKEN" https://api.infomaniak.com/1/newsletters/$DOMAIN/groups
```

Errors from Infomaniak (`{"result": "error", "error": {"code", "description", "errors": [...]}}`) are written to the PHP error log. When the call fails, the visitor sees "not confirmed yet" and the pending entry stays, so the same link works again once the service answers.

### Dry run

`'provider' => 'log'` appends each confirmed subscriber as a JSON line to the log file. Nothing leaves your server.

### Your own provider

Implement `TearoomOne\DoubleOptIn\Providers\Provider`:

```php
use TearoomOne\DoubleOptIn\Providers\Provider;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Subscriber;

class BrevoProvider implements Provider
{
    public function __construct(protected string $apiKey) {}

    public function subscribe(Subscriber $subscriber): void
    {
        // $subscriber->email, ->groups, ->fields, ->language
        // throw new ProviderException('…', temporary: true) when the service fails
    }
}
```

Register it:

```php
'provider'  => 'brevo',
'brevo'     => ['apiKey' => getenv('BREVO_KEY')],
'providers' => [
    'brevo' => fn (array $options) => new BrevoProvider($options['apiKey']),
],
```

For a quick integration, a closure is enough:

```php
'provider' => fn () => new \TearoomOne\DoubleOptIn\Providers\CallbackProvider(function ($subscriber) {
    // …
}),
```

## Texts and languages

The plugin includes German, English and Italian. On multilingual sites, the form and the mail use the current language; the confirmation page and the result use the language of the signup.

Change a text in one of these ways:

- **Language variables** of a multilingual site (`site/languages/de.php`), with the full key. Since Kirby 5.6, Kirby itself no longer lets language variables override plugin strings, so the plugin reads them directly:

  ```php
  'translations' => [
      'tearoom1.double-opt-in.form.submit' => 'Eintragen',
  ],
  ```

- **The `texts` option**, per language or per key:

  ```php
  'texts' => [
      'de'          => ['form.submit' => 'Eintragen'],
      'mail.intro'  => ['de' => 'Schön, dass du dabei bist:', 'en' => 'Glad to have you:'],
  ],
  ```

All keys are in `translations/en.php`. Placeholders: `{site}` in `mail.subject` and `mail.intro`, `{days}` in `mail.expiry`, `{field}` in `error.required`.

### Confirmation mail

The mail uses the templates `emails/double-opt-in/confirm` (text) and `emails/double-opt-in/confirm.html`. Override them in `site/templates/emails/double-opt-in/confirm.php` and `confirm.html.php`. They receive `$link`, `$site`, `$lists` (labels), `$fields`, `$days`, `$language` and `$texts`.

### Confirmation page

Normally there is none: the link leads back to the form's page. Only when the signup came without a page to return to (a Uniform form without `returnUrl`, or your own JavaScript without `doi_return`), the link opens a small standalone page with a confirm button (`snippets/page.php`). To use your site's layout there, copy it to `site/snippets/double-opt-in/page.php` and keep the form with the button for the `confirm` state.

## Uniform

If your site uses [Kirby Uniform](https://github.com/mzur/kirby-uniform), start the opt-in as an action. Uniform's guards protect the form, so the plugin's own spam check is skipped:

```php
use Uniform\Form;

$form = new Form([
    'email' => ['rules' => ['required', 'email']],
    'firstname' => [],
]);

if ($kirby->request()->is('POST')) {
    $form->honeypotGuard()->doubleOptInAction([
        'lists'      => ['news'],    // offered list keys, default all
        'emailField' => 'email',     // default 'email'
        'listsField' => 'lists',     // default 'lists' (checkboxes named lists[])
        'returnUrl'  => $page->url(), // the confirmation link comes back here
        'anchor'     => 'newsletter', // and scrolls to this element
    ]);
}
```

With `returnUrl`, place the confirmation part on that page, where the link lands:

```php
<?php snippet('double-opt-in/confirm', ['id' => 'newsletter']) ?>
```

It shows nothing unless the page was opened from a confirmation link. Without `returnUrl`, the link opens the plugin's fallback page.

## Hooks

```php
'hooks' => [
    'double-opt-in.request:after' => function ($signup) {
        // a confirmation mail was sent
    },
    'double-opt-in.confirm:after' => function ($subscriber, $signup) {
        // the provider accepted the subscriber, e.g. notify the site owner
    },
],
```

## Privacy and security

- Pending signups hold the email address, chosen lists, extra fields, language and return URL. Nothing else, no IP address.
- They live in `storage/double-opt-in` if your site defines a `storage` root, else in `site/cache/double-opt-in`. The folder gets a `.htaccess` (`Require all denied`) and a `.gitignore`. Kirby's cache flush does not touch it.
- Files are named by the SHA-256 hash of the token; the token itself is never stored.
- Tokens are single-use and expire after `expiry` days. After a confirmation, a small marker (token hash, time, return URL, language, no address) remembers it until the expiry, so a second click says "already confirmed".
- Opening the link never confirms by itself: the form page confirms through a background request from its script, or through the button without JavaScript. Link scanners do neither. After confirming, the script removes the token from the address bar.
- Return URLs are limited to your own site.
- The fallback confirmation page sends `Cache-Control: no-store`, `X-Robots-Tag: noindex` and `Referrer-Policy: no-referrer`. On your own form page, the token is in the address until the script removes it; browsers send only the origin to other sites by default.
- Spam submissions get the same answer as real ones.

Delete expired entries from a cron job, if you want them gone without waiting for the next signup:

```text
kirby double-opt-in:cleanup
```

## Development

```text
composer install
composer test
```

The tests use a fake provider and a fake HTTP transport; no request leaves the machine. Inside a Kirby site (`site/plugins/double-opt-in`), the tests also run with the site's own `vendor` folder.

## License

[MIT](LICENSE)

## Support

If the plugin is useful to you, you can [support its development](https://www.tearoom.one/en/kirby-plugins/support).
