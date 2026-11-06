<?php
/**
 * The list choice, shared by the signup form and the manage page.
 *
 * @var string $id         wrapper ID, used for the control IDs
 * @var array $keys        list keys to show
 * @var array $checked     list keys that are ticked
 * @var string $legend
 * @var string $language
 * @var string $invalid    attributes for an invalid fieldset, or ''
 * @var string $error      error paragraph, or ''
 */

use TearoomOne\DoubleOptIn\OptIn;

$optIn = OptIn::for();
?>
<fieldset class="doi-lists" id="<?= esc($id, 'attr') ?>-lists"<?= $invalid ?? '' ?>>
  <legend><?= esc($legend) ?></legend>
  <?php foreach ($keys as $key): ?>
  <div class="doi-list">
    <input type="checkbox" id="<?= esc($id . '-list-' . $key, 'attr') ?>" name="lists[]" value="<?= esc($key, 'attr') ?>"<?= in_array($key, $checked, true) ? ' checked' : '' ?>>
    <label for="<?= esc($id . '-list-' . $key, 'attr') ?>">
      <span class="doi-list-label"><?= esc($optIn->lists->label($key, $language)) ?></span>
      <?php if ($description = $optIn->lists->description($key, $language)): ?>
      <span class="doi-list-description"><?= esc($description) ?></span>
      <?php endif ?>
    </label>
  </div>
  <?php endforeach ?>
  <?= $error ?? '' ?>
</fieldset>
