<?php
/**
 * Standalone page behind the confirmation link: the confirm button,
 * then the result. Copy to site/snippets/double-opt-in/page.php to use
 * the site's own layout; keep the form with the button for the `confirm` state.
 *
 * @var string $state confirm, confirmed, expired or failed
 * @var string|null $action form target for the confirm button
 * @var array $lists labels of the chosen lists
 * @var string $returnUrl
 * @var string $language
 * @var \TearoomOne\DoubleOptIn\Texts $texts
 * @var \Kirby\Cms\Site $site
 */
$title = $texts->get('page.' . $state . '.title', $language);
?>
<!doctype html>
<html lang="<?= esc($language, 'attr') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= esc($title) ?> · <?= esc($site->title()->value()) ?></title>
  <style>
    :root { color-scheme: light dark; --text: #1d1d1b; --muted: #5f5f5a; --bg: #fafaf7; --accent: #2f5d50; --on-accent: #fff; }
    @media (prefers-color-scheme: dark) { :root { --text: #ecebe6; --muted: #a9a8a1; --bg: #1b1b19; --accent: #8fc4b2; --on-accent: #10201b; } }
    body { margin: 0; font: 1.0625rem/1.55 system-ui, sans-serif; color: var(--text); background: var(--bg); }
    main { max-width: 34rem; margin: 0 auto; padding: 4rem 1rem; }
    h1 { font-size: 1.5rem; line-height: 1.25; margin: 0 0 1rem; }
    p, ul { margin: 0 0 1rem; }
    .site { color: var(--muted); font-size: .9375rem; margin-bottom: 2rem; }
    button { font: inherit; padding: .65rem 1.25rem; border: 0; border-radius: .375rem; background: var(--accent); color: var(--on-accent); cursor: pointer; }
    button:focus-visible, a:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
    a { color: inherit; }
  </style>
</head>
<body>
  <main>
    <p class="site"><?= esc($site->title()->value()) ?></p>
    <h1><?= esc($title) ?></h1>

    <?php if ($state === 'confirm'): ?>
    <p><?= esc($texts->get('page.confirm.text', $language)) ?></p>
    <?php if ($lists !== []): ?>
    <ul>
      <?php foreach ($lists as $label): ?>
      <li><?= esc($label) ?></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
    <form method="post" action="<?= esc($action, 'attr') ?>">
      <button type="submit"><?= esc($texts->get('page.confirm.button', $language)) ?></button>
    </form>
    <?php else: ?>
    <p><?= esc($texts->get('page.' . $state . '.text', $language)) ?></p>
    <p><a href="<?= esc($returnUrl, 'attr') ?>"><?= esc($texts->get('page.back', $language)) ?></a></p>
    <?php endif ?>
  </main>
</body>
</html>
