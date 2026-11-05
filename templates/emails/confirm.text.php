<?php
/**
 * Confirmation mail, plain text. Override with
 * site/templates/emails/double-opt-in/confirm.php
 *
 * @var string $link
 * @var string $site
 * @var array $lists labels of the chosen lists
 * @var int $days
 * @var string $language
 * @var \TearoomOne\DoubleOptIn\Texts $texts
 */
?>
<?= $texts->get('mail.greeting', $language) ?>


<?= $texts->get('mail.intro', $language, ['site' => $site]) ?>

<?php if ($lists !== []): ?>

<?php foreach ($lists as $label): ?>
- <?= $label ?>

<?php endforeach ?>
<?php endif ?>

<?= $texts->get('mail.action', $language) ?>

<?= $link ?>


<?= $texts->get('mail.expiry', $language, ['days' => $days]) ?>

<?= $texts->get('mail.ignore', $language) ?>


<?= $site ?>
