<?php
/**
 * Link to the manage page, plain text. Override with
 * site/templates/emails/double-opt-in/manage.php
 *
 * @var string $link
 * @var string $site
 * @var int $hours
 * @var string $language
 * @var \TearoomOne\DoubleOptIn\Texts $texts
 */
?>
<?= $texts->get('mail.greeting', $language) ?>


<?= $texts->get('mail.manage.intro', $language, ['site' => $site]) ?>


<?= $link ?>


<?= $texts->get('mail.manage.expiry', $language, ['hours' => $hours]) ?>

<?= $texts->get('mail.manage.ignore', $language) ?>


<?= $site ?>
