<?php
/**
 * The message after a signup or confirmation, read from `?doi=`.
 * The form shows it itself; use this snippet on a page set as `page`.
 */

use TearoomOne\DoubleOptIn\OptIn;

$state = (string)get('doi');

if (in_array($state, ['sent', 'invalid', 'failed', 'confirmed', 'expired'], true) === false) {
    return;
}

$texts    = OptIn::for()->texts;
$language = $language ?? kirby()->language()?->code();
$alert    = in_array($state, ['invalid', 'failed', 'expired'], true);
?>
<p class="doi-status doi-status--<?= esc($state, 'attr') ?>" role="<?= $alert ? 'alert' : 'status' ?>">
  <?= esc($texts->get('state.' . $state, $language)) ?>
</p>
