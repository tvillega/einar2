<?php

declare(strict_types=1);

/** @var array<string, mixed> $applet */
$h = static fn(string $val): string => htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$name = (string) $applet['name'];
$author = (string) $applet['author'];
$slug = (string) $applet['slug'];
$url = (string) ($applet['url'] ?? $slug);
$type = strtolower((string) $applet['type']);
$badgeClass = $type !== 'official' ? 'type-badge external' : 'type-badge';
$icon = (string) ($applet['icon'] ?? '');
$dir = (string) ($applet['dir'] ?? '');
$baseUrl = rtrim((string) ($applet['base_url'] ?? ''), '/');
if ($baseUrl === '' && $dir !== '') {
    $baseUrl = '/applets/' . rawurlencode($dir);
}

$iconSrc = '';
if ($icon !== '') {
    $iconSrc = preg_match('#^(https?:)?//#i', $icon) || str_starts_with($icon, '/')
    ? $icon
    : ($baseUrl !== '' ? $baseUrl . '/' . ltrim($icon, '/') : $icon);
}

$index = (string) ($applet['index'] ?? 'index.html');
$index = $index !== '' ? $index : 'index.html';
$defaultHref = $baseUrl !== '' ? $baseUrl . '/' . ltrim($index, '/') : $slug;
$href = (string) ($applet['url'] ?? '');
if ($href === '') {
    $href = $defaultHref;
}

$version = (string) ($applet['version'] ?? '');
$updated = (string) ($applet['updated'] ?? '');
$searchBlob = strtolower(implode(' ', array_filter([
    $name,
    $author,
    $slug,
    $type,
    $version,
    $updated,
    (string) $applet['summary'],
])));
?>
<article
  class="card"
  data-type="<?= $h($type) ?>"
  data-search="<?= $h($searchBlob) ?>"
>
  <div>
    <div class="card-head">
      <div class="icon-box" aria-hidden="true">
        <?php if ($iconSrc !== ''): ?>
          <img src="<?= $h($iconSrc) ?>" alt="<?= $h($name) ?>" />
        <?php else: ?>
          <?= $h((string) $applet['initials']) ?>
        <?php endif; ?>
      </div>
      <div class="title-wrap">
        <div class="ns-row">
          <span><?= $h($author) ?>/</span>
          <span class="<?= $h($badgeClass) ?>"><?= $h($type) ?></span>
        </div>
        <h2 class="applet-title"><?= $h($name) ?></h2>
        <div class="slug-line"></div>
      </div>
    </div>
    <p class="summary"><?= $h((string) $applet['summary']) ?></p>
  </div>

  <div class="card-foot">
    <div class="metrics">
      <span class="tag">v<?= $h(ltrim($version, 'vV')) ?></span>
    </div>
    <a class="launch-btn" href="<?= $h($href) ?>">Open</a>
  </div>
</article>
