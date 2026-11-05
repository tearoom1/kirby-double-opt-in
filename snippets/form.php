<?php
/**
 * Newsletter signup form, and the place where the confirmation link lands.
 *
 * snippet('double-opt-in/form', [
 *     'id'     => 'newsletter',      // ID of the wrapper and anchor for the way back
 *     'lists'  => ['news', 'events'], // offered list keys, default all
 *     'fields' => ['firstname'],      // shown extra fields, default all
 *     'class'  => 'my-newsletter',    // extra class on the wrapper
 *     'submit' => 'Subscribe',        // button text, default from the translations
 * ]);
 *
 * With JavaScript the form is sent in the background, and a confirmation
 * link (?doi_confirm=<token>) is confirmed in the background as soon as the
 * page loads (assets/double-opt-in.js). Without JavaScript the form posts and
 * comes back with ?doi=<state>, and the link shows a confirm button.
 * Link scanners run no JavaScript, so they never confirm.
 *
 * Override it by copying this file to site/snippets/double-opt-in/form.php.
 *
 * @var \Kirby\Cms\Page|null $page
 */

use TearoomOne\DoubleOptIn\Assets;
use TearoomOne\DoubleOptIn\OptIn;

$optIn    = OptIn::for();
$texts    = $optIn->texts;
$language = $texts->language(kirby()->language()?->code());
$id       = $id ?? 'newsletter';
$withForm = $form ?? true;
$offered  = isset($lists) ? $optIn->lists->filter((array)$lists) : $optIn->lists->keys();
$shown    = isset($fields) ? array_values(array_intersect((array)$fields, $optIn->fields->names())) : $optIn->fields->names();
$honeypot = $optIn->spam->honeypotName();

// State after a redirect without JavaScript
$state = (string)get('doi');
$state = in_array($state, ['sent', 'invalid', 'failed', 'confirmed', 'already', 'expired'], true) ? $state : null;

// A confirmation link: only look, never confirm while rendering
$token   = (string)get('doi_confirm');
$pending = null;

if (preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $check = $optIn->check($token);

    if ($check === 'pending') {
        $pending = $optIn->pending($token);
    } else {
        $state = $check;
    }
}

$done = $pending !== null || in_array($state, ['sent', 'confirmed', 'already'], true);

// Without the signup form, there is nothing to show outside a confirmation
if ($withForm === false && $pending === null && in_array($state, ['confirmed', 'already', 'expired', 'failed'], true) === false) {
    return;
}

// Field errors after the redirect: name => message
$errors = [];

if ($state === 'invalid') {
    foreach (array_filter(explode(',', (string)get('doi_fields'))) as $name) {
        if ($name === 'email' || $name === 'lists' || in_array($name, $shown, true)) {
            $errors[$name] = $optIn->errorMessage($name, $language);
        }
    }
}

// Attributes for a control with a possible error
$invalid = function (string $name, string $controlId) use ($errors): string {
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . esc($controlId . '-error', 'attr') . '"' : '';
};

$error = function (string $name, string $controlId) use ($errors): string {
    return isset($errors[$name]) ? '<p class="doi-error" id="' . esc($controlId . '-error', 'attr') . '">' . esc($errors[$name]) . '</p>' : '';
};
?>
<?= Assets::styles() ?>
<div
  id="<?= esc($id, 'attr') ?>"
  class="doi<?= isset($class) ? ' ' . esc($class, 'attr') : '' ?>"
  data-doi
  data-doi-failed="<?= esc($texts->get('state.failed', $language), 'attr') ?>"
  data-doi-confirming="<?= esc($texts->get('state.confirming', $language), 'attr') ?>"
>
  <?php if (kirby()->option('debug') === true && ($problems = $optIn->problems()) !== []): ?>
  <div class="doi-problems" role="alert">
    <p>Double opt-in setup (shown in debug mode only):</p>
    <ul>
      <?php foreach ($problems as $problem): ?>
      <li><?= esc($problem) ?></li>
      <?php endforeach ?>
    </ul>
  </div>
  <?php endif ?>

  <p class="doi-status<?= $state ? ' doi-status--' . esc($state, 'attr') : '' ?>" role="status" tabindex="-1"><?= $state ? esc($texts->get('state.' . $state, $language)) : '' ?></p>

  <?php if ($pending !== null): ?>
  <form class="doi-confirm" method="post" action="<?= esc($optIn->url('confirm/' . $token), 'attr') ?>" data-doi-confirm>
    <noscript>
      <p><?= esc($texts->get('page.confirm.text', $language)) ?></p>
      <ul>
        <?php foreach ($pending->lists as $key): ?>
        <li><?= esc($optIn->lists->label($key, $language)) ?></li>
        <?php endforeach ?>
      </ul>
      <button type="submit" class="doi-submit"><?= esc($texts->get('page.confirm.button', $language)) ?></button>
    </noscript>
  </form>
  <?php endif ?>

  <?php if ($done === false && $withForm === true): ?>
  <form class="doi-form" method="post" action="<?= esc($optIn->url('subscribe'), 'attr') ?>">
    <input type="hidden" name="doi_lang" value="<?= esc($language, 'attr') ?>">
    <input type="hidden" name="doi_return" value="<?= esc(isset($page) ? $page->url() : url(), 'attr') ?>">
    <input type="hidden" name="doi_anchor" value="<?= esc($id, 'attr') ?>">
    <input type="hidden" name="doi_time" value="<?= esc($optIn->spam->stamp(), 'attr') ?>">

    <div class="doi-honeypot" hidden aria-hidden="true">
      <label>
        <?= esc($texts->get('form.honeypot', $language)) ?>
        <input type="text" name="<?= esc($honeypot, 'attr') ?>" value="" tabindex="-1" autocomplete="off">
      </label>
    </div>

    <div class="doi-field doi-field--email">
      <label for="<?= esc($id, 'attr') ?>-email"><?= esc($texts->get('form.email', $language)) ?></label>
      <input
        type="email"
        id="<?= esc($id, 'attr') ?>-email"
        name="email"
        required
        maxlength="254"
        autocomplete="email"<?= $invalid('email', $id . '-email') ?>
      >
      <?= $error('email', $id . '-email') ?>
    </div>

    <?php foreach ($shown as $name): ?>
    <?php $field = $optIn->fields->get($name) ?>
    <div class="doi-field doi-field--<?= esc($name, 'attr') ?>">
      <label for="<?= esc($id . '-' . $name, 'attr') ?>">
        <?= esc($optIn->fields->label($name, $language)) ?>
        <?php if ($field['required'] === false): ?>
        <span class="doi-optional"><?= esc($texts->get('form.optional', $language)) ?></span>
        <?php endif ?>
      </label>
      <input
        type="<?= esc($field['type'], 'attr') ?>"
        id="<?= esc($id . '-' . $name, 'attr') ?>"
        name="<?= esc($name, 'attr') ?>"
        maxlength="<?= TearoomOne\DoubleOptIn\Fields::MAX_LENGTH ?>"
        <?= $field['required'] ? 'required' : '' ?>
        <?= $field['autocomplete'] ? 'autocomplete="' . esc($field['autocomplete'], 'attr') . '"' : '' ?><?= $invalid($name, $id . '-' . $name) ?>
      >
      <?= $error($name, $id . '-' . $name) ?>
    </div>
    <?php endforeach ?>

    <?php if (count($offered) === 1): ?>
    <input type="hidden" name="lists[]" value="<?= esc($offered[0], 'attr') ?>">
    <?php elseif (count($offered) > 1): ?>
    <fieldset class="doi-lists" id="<?= esc($id, 'attr') ?>-lists"<?= $invalid('lists', $id . '-lists') ?>>
      <legend><?= esc($texts->get('form.lists', $language)) ?></legend>
      <?php foreach ($offered as $key): ?>
      <div class="doi-list">
        <input type="checkbox" id="<?= esc($id . '-list-' . $key, 'attr') ?>" name="lists[]" value="<?= esc($key, 'attr') ?>"<?= $optIn->lists->checked($key) ? ' checked' : '' ?>>
        <label for="<?= esc($id . '-list-' . $key, 'attr') ?>">
          <span class="doi-list-label"><?= esc($optIn->lists->label($key, $language)) ?></span>
          <?php if ($description = $optIn->lists->description($key, $language)): ?>
          <span class="doi-list-description"><?= esc($description) ?></span>
          <?php endif ?>
        </label>
      </div>
      <?php endforeach ?>
      <?= $error('lists', $id . '-lists') ?>
    </fieldset>
    <?php endif ?>

    <button type="submit" class="doi-submit"><?= esc($submit ?? $texts->get('form.submit', $language)) ?></button>
  </form>
  <?php endif ?>

  <?php if ($pending !== null || ($done === false && $withForm === true)): ?>
  <?= Assets::script() ?>
  <?php endif ?>
</div>
