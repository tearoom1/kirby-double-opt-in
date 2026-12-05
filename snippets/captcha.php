<?php
/**
 * The captcha of the signup form, when the `captcha` option is on:
 * 'image' shows a picture and a field, 'altcha' the ALTCHA widget.
 * Both load outside the page, so a cached form page stays valid.
 *
 * @var string $id        ID of the form wrapper
 * @var string $language  language code
 * @var string $invalid   attributes for an invalid control
 * @var string $error     error message markup
 */

use TearoomOne\DoubleOptIn\Captcha;
use TearoomOne\DoubleOptIn\OptIn;

$optIn = OptIn::for();
$mode  = $optIn->captcha->mode();
$texts = $optIn->texts;

if ($mode === null || $optIn->captcha->problem() !== null) {
    return;
}
?>
<?php if ($mode === 'image'): ?>
<div class="doi-field doi-captcha doi-captcha--image" id="<?= esc($id, 'attr') ?>-captcha" data-doi-captcha="image">
  <label for="<?= esc($id, 'attr') ?>-captcha-input"><?= esc($texts->get('form.captcha', $language)) ?></label>
  <div class="doi-captcha-picture">
    <img
      src="<?= esc($optIn->captcha->imageUrl() . '?t=' . time(), 'attr') ?>"
      data-doi-captcha-src="<?= esc($optIn->captcha->imageUrl(), 'attr') ?>"
      alt="<?= esc($texts->get('form.captcha.image', $language), 'attr') ?>"
      width="160"
      height="48"
    >
    <button type="button" class="doi-captcha-reload" data-doi-captcha-reload hidden><?= esc($texts->get('form.captcha.reload', $language)) ?></button>
  </div>
  <input
    type="text"
    id="<?= esc($id, 'attr') ?>-captcha-input"
    name="<?= Captcha::FIELD ?>"
    required
    maxlength="12"
    autocomplete="off"
    autocapitalize="off"
    spellcheck="false"<?= $invalid ?>
  >
  <?= $error ?>
</div>
<?php else: ?>
<div class="doi-field doi-captcha doi-captcha--altcha" id="<?= esc($id, 'attr') ?>-captcha" data-doi-captcha="altcha"<?= $invalid ?>>
  <?= $optIn->captcha->altchaWidget($language) ?>
  <?= $error ?>
</div>
<?php endif ?>
