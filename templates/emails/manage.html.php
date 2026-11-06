<?php
/**
 * Link to the manage page, HTML. Override with
 * site/templates/emails/double-opt-in/manage.html.php
 *
 * @var string $link
 * @var string $site
 * @var int $hours
 * @var string $language
 * @var \TearoomOne\DoubleOptIn\Texts $texts
 */
?>
<!doctype html>
<html lang="<?= esc($language, 'attr') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($texts->get('mail.manage.subject', $language, ['site' => $site])) ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f4f1;">
  <div style="max-width:520px;margin:0 auto;padding:32px 20px;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;font-size:16px;line-height:1.55;color:#1d1d1b;">
    <p style="margin:0 0 16px;"><?= esc($texts->get('mail.greeting', $language)) ?></p>
    <p style="margin:0 0 16px;"><?= esc($texts->get('mail.manage.intro', $language, ['site' => $site])) ?></p>
    <p style="margin:24px 0;">
      <a href="<?= esc($link, 'attr') ?>" style="display:inline-block;padding:12px 22px;background:#2f5d50;color:#ffffff;text-decoration:none;border-radius:6px;"><?= esc($texts->get('mail.manage.button', $language)) ?></a>
    </p>
    <p style="margin:0 0 16px;font-size:14px;color:#5f5f5a;"><?= esc($texts->get('mail.fallback', $language)) ?><br><a href="<?= esc($link, 'attr') ?>" style="color:#2f5d50;word-break:break-all;"><?= esc($link) ?></a></p>
    <p style="margin:0 0 16px;font-size:14px;color:#5f5f5a;"><?= esc($texts->get('mail.manage.expiry', $language, ['hours' => $hours])) ?> <?= esc($texts->get('mail.manage.ignore', $language)) ?></p>
    <p style="margin:24px 0 0;"><?= esc($site) ?></p>
  </div>
</body>
</html>
