<?php
/**
 * Manage subscription: subscribers pick or drop single lists through a
 * link sent by mail.
 *
 * snippet('double-opt-in/manage', [
 *     'id'    => 'manage',             // ID of the wrapper and anchor for the way back
 *     'lists' => ['news', 'events'],   // offered list keys, default all
 *     'class' => 'my-manage',          // extra class on the wrapper
 *     'page'  => $page,                // page the links lead back to, default the current one
 * ]);
 *
 * Opened with ?email=<address> (e.g. from a newsletter footer) the script asks
 * for the link right after loading; without JavaScript one button does it.
 * Link scanners run no JavaScript, so they never trigger a mail. Opened with
 * ?doi_manage=<token> (the link from the mail) it shows the lists.
 */

use TearoomOne\DoubleOptIn\Assets;
use TearoomOne\DoubleOptIn\OptIn;
use TearoomOne\DoubleOptIn\Providers\ProviderException;
use TearoomOne\DoubleOptIn\Result;

$optIn     = OptIn::for();
$texts     = $optIn->texts;
$language  = $texts->language(kirby()->language()?->code());
$id        = $id ?? 'manage';
$offered   = isset($lists) ? $optIn->lists->filter((array)$lists) : $optIn->lists->keys();
$returnUrl = isset($page) && $page instanceof Kirby\Cms\Page ? $page->url() : url(kirby()->request()->path()->toString());
$honeypot  = $optIn->spam->honeypotName();
$problems  = $optIn->manageProblems();

// State after a redirect without JavaScript
$state = (string)get('doi');
$state = in_array($state, ['manage-sent', 'saved', 'unsubscribed', 'manage-expired', 'failed', 'invalid'], true) ? $state : null;

$email = trim((string)get('email'));
$email = Kirby\Toolkit\V::email($email) ? $email : null;

// What the page shows: the lists, the automatic link request, or the email field
$token   = (string)get('doi_manage');
$mode    = 'ask';
$checked = [];

if ($problems !== []) {
    $mode  = 'none';
    $state = 'failed';
} elseif (preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $request = $optIn->manageRequest($token);

    if ($request === null) {
        $state = 'manage-expired';
    } else {
        try {
            $checked = $optIn->receivedLists($request->email, $offered);
            $mode    = 'lists';
        } catch (ProviderException $e) {
            error_log('[double-opt-in] Provider failed: ' . $e->getMessage());
            $mode  = 'none';
            $state = 'failed';
        }
    }
} elseif ($state === 'manage-sent') {
    $mode = 'none';
} elseif ($email !== null && $state === null) {
    $mode = 'auto';
}

$message = $state !== null ? $optIn->message(new Result($state, language: $language, email: $email)) : '';

// Hidden fields every form here carries
$hidden = function () use ($language, $returnUrl, $id): string {
    return '<input type="hidden" name="doi_lang" value="' . esc($language, 'attr') . '">'
        . '<input type="hidden" name="doi_return" value="' . esc($returnUrl, 'attr') . '">'
        . '<input type="hidden" name="doi_anchor" value="' . esc($id, 'attr') . '">';
};

$trap = '<div class="doi-honeypot" hidden aria-hidden="true"><label>' . esc($texts->get('form.honeypot', $language))
    . '<input type="text" name="' . esc($honeypot, 'attr') . '" value="" tabindex="-1" autocomplete="off"></label></div>';
?>
<?= Assets::styles() ?>
<div
  id="<?= esc($id, 'attr') ?>"
  class="doi doi-manage<?= isset($class) ? ' ' . esc($class, 'attr') : '' ?>"
  data-doi
  data-doi-failed="<?= esc($texts->get('state.failed', $language), 'attr') ?>"
>
  <?php if (kirby()->option('debug') === true && $problems !== []): ?>
  <div class="doi-problems" role="alert">
    <p>Double opt-in setup (shown in debug mode only):</p>
    <ul>
      <?php foreach ($problems as $problem): ?>
      <li><?= esc($problem) ?></li>
      <?php endforeach ?>
    </ul>
  </div>
  <?php endif ?>

  <p class="doi-status<?= $state ? ' doi-status--' . esc($state, 'attr') : '' ?>" role="status" tabindex="-1"><?= esc($message) ?></p>

  <?php if ($mode === 'auto'): ?>
  <form class="doi-manage-request" method="post" action="<?= esc($optIn->url('manage/request'), 'attr') ?>" data-doi-auto data-doi-busy="<?= esc($texts->get('state.manage-sending', $language), 'attr') ?>">
    <?= $hidden() ?>
    <input type="hidden" name="email" value="<?= esc($email, 'attr') ?>">
    <?= $trap ?>
    <noscript>
      <p><?= esc($texts->get('manage.for', $language, ['email' => $email])) ?></p>
      <button type="submit" class="doi-submit"><?= esc($texts->get('manage.request', $language)) ?></button>
    </noscript>
  </form>
  <?php elseif ($mode === 'ask'): ?>
  <form class="doi-form doi-manage-request" method="post" action="<?= esc($optIn->url('manage/request'), 'attr') ?>">
    <p class="doi-intro"><?= esc($texts->get('manage.intro', $language)) ?></p>
    <?= $hidden() ?>
    <?= $trap ?>
    <div class="doi-field doi-field--email">
      <label for="<?= esc($id, 'attr') ?>-email"><?= esc($texts->get('form.email', $language)) ?></label>
      <input type="email" id="<?= esc($id, 'attr') ?>-email" name="email" required maxlength="254" autocomplete="email" value="<?= esc($email ?? '', 'attr') ?>">
    </div>
    <button type="submit" class="doi-submit"><?= esc($texts->get('manage.request', $language)) ?></button>
  </form>
  <?php elseif ($mode === 'lists'): ?>
  <form class="doi-form doi-manage-form" method="post" action="<?= esc($optIn->url('manage/save'), 'attr') ?>" data-doi-keep>
    <?= $hidden() ?>
    <input type="hidden" name="doi_manage" value="<?= esc($token, 'attr') ?>">
    <?php foreach ($offered as $key): ?>
    <input type="hidden" name="doi_offered[]" value="<?= esc($key, 'attr') ?>">
    <?php endforeach ?>

    <?php snippet('double-opt-in/lists', [
        'id'       => $id,
        'keys'     => $offered,
        'checked'  => $checked,
        'legend'   => $texts->get('manage.legend', $language),
        'language' => $language,
    ]) ?>

    <div class="doi-actions">
      <button type="submit" name="doi_action" value="save" class="doi-submit"><?= esc($texts->get('manage.save', $language)) ?></button>
      <button type="submit" name="doi_action" value="unsubscribe" class="doi-unsubscribe"><?= esc($texts->get('manage.unsubscribe', $language)) ?></button>
    </div>
  </form>
  <?php endif ?>

  <?php if ($mode !== 'none'): ?>
  <?= Assets::script() ?>
  <?php endif ?>
</div>
