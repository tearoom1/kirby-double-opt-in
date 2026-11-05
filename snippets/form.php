<?php
/**
 * Newsletter signup form.
 *
 * snippet('double-opt-in/form', [
 *     'id'     => 'newsletter',      // form ID and anchor for the way back
 *     'lists'  => ['news', 'events'], // offered list keys, default all
 *     'fields' => ['firstname'],      // shown extra fields, default all
 *     'class'  => 'my-form',
 *     'submit' => 'Subscribe',        // button text, default from the translations
 * ]);
 *
 * Override it by copying this file to site/snippets/double-opt-in/form.php.
 *
 * @var \Kirby\Cms\Page|null $page
 */

use TearoomOne\DoubleOptIn\OptIn;

$optIn    = OptIn::for();
$texts    = $optIn->texts;
$language = $texts->language(kirby()->language()?->code());
$id       = $id ?? 'newsletter';
$offered  = isset($lists) ? $optIn->lists->filter((array)$lists) : $optIn->lists->keys();
$shown    = isset($fields) ? array_values(array_intersect((array)$fields, $optIn->fields->names())) : $optIn->fields->names();
$invalid  = array_filter(explode(',', (string)get('doi_fields')));
$honeypot = $optIn->spam->honeypotName();
?>
<form
  id="<?= esc($id, 'attr') ?>"
  class="doi-form<?= isset($class) ? ' ' . esc($class, 'attr') : '' ?>"
  method="post"
  action="<?= esc($optIn->url('subscribe'), 'attr') ?>"
>
  <?php snippet('double-opt-in/status', ['language' => $language]) ?>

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
      autocomplete="email"
      <?= in_array('email', $invalid, true) ? 'aria-invalid="true"' : '' ?>
    >
  </div>

  <?php foreach ($shown as $name): ?>
  <?php $field = $optIn->fields->get($name) ?>
  <div class="doi-field doi-field--<?= esc($name, 'attr') ?>">
    <label for="<?= esc($id . '-' . $name, 'attr') ?>"><?= esc($optIn->fields->label($name, $language)) ?></label>
    <input
      type="<?= esc($field['type'], 'attr') ?>"
      id="<?= esc($id . '-' . $name, 'attr') ?>"
      name="<?= esc($name, 'attr') ?>"
      maxlength="<?= TearoomOne\DoubleOptIn\Fields::MAX_LENGTH ?>"
      <?= $field['required'] ? 'required' : '' ?>
      <?= $field['autocomplete'] ? 'autocomplete="' . esc($field['autocomplete'], 'attr') . '"' : '' ?>
      <?= in_array($name, $invalid, true) ? 'aria-invalid="true"' : '' ?>
    >
  </div>
  <?php endforeach ?>

  <?php if (count($offered) === 1): ?>
  <input type="hidden" name="lists[]" value="<?= esc($offered[0], 'attr') ?>">
  <?php elseif (count($offered) > 1): ?>
  <fieldset class="doi-lists"<?= in_array('lists', $invalid, true) ? ' aria-invalid="true"' : '' ?>>
    <legend><?= esc($texts->get('form.lists', $language)) ?></legend>
    <?php foreach ($offered as $key): ?>
    <label class="doi-list">
      <input type="checkbox" name="lists[]" value="<?= esc($key, 'attr') ?>"<?= $optIn->lists->checked($key) ? ' checked' : '' ?>>
      <span><?= esc($optIn->lists->label($key, $language)) ?></span>
    </label>
    <?php endforeach ?>
  </fieldset>
  <?php endif ?>

  <button type="submit" class="doi-submit"><?= esc($submit ?? $texts->get('form.submit', $language)) ?></button>
</form>
