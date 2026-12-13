<?php

declare(strict_types=1);

require_once __DIR__ . '/assets/local_discovery.php';

$allTypes = [];
$allTags = [];

foreach ($validApplets as $image) {
    $typeVal = (string) ($image['type'] ?? '');
    if ($typeVal !== '') {
        $allTypes[$typeVal] = true;
    }

    foreach ($image['tags'] as $tag) {
        $allTags[(string) $tag] = true;
    }
}

$uniqueTypes = array_map('strval', array_keys($allTypes));
sort($uniqueTypes, SORT_NATURAL | SORT_FLAG_CASE);

$uniqueTags = array_map('strval', array_keys($allTags));
sort($uniqueTags, SORT_NATURAL | SORT_FLAG_CASE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Einar2 Applet Catalog</title>
  <link rel="stylesheet" href="assets/main.css" />
</head>
<body>
  <div class="container">
    <header class="topbar">
      <div>
        <h1>Einar2 Applets</h1>
        <p>Navigate the catalog of available applets.</p>
      </div>
      <div class="path-pill">applets/index.php</div>
    </header>

    <div class="toolbar">
      <input
        id="searchInput"
        class="search-input"
        type="search"
        placeholder="Search by name, author, version, status, or description..."
        aria-label="Search applets"
      />
      <select id="typeFilter" class="filter-select" aria-label="Filter by applet type">
        <option value="all">All Types</option>
        <?php foreach ($uniqueTypes as $typeOption): ?>
          <option value="<?= htmlspecialchars(strtolower($typeOption), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <?= htmlspecialchars($typeOption, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
      <select id="tagFilter" class="filter-select" aria-label="Filter by tag or version">
        <option value="all">All Tags</option>
        <?php foreach ($uniqueTags as $tag): ?>
          <?php $tagStr = (string) $tag; ?>
          <option value="<?= htmlspecialchars(strtolower($tagStr), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <?= htmlspecialchars($tagStr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <main id="grid" class="grid" aria-live="polite">
      <?php foreach ($validApplets as $applet): ?>
        <?php require __DIR__ . '/assets/card.php'; ?>
      <?php endforeach; ?>
    </main>

    <div id="emptyNotice" class="notice" style="margin-top: 1.15rem;" hidden>
      No matching applets found for your current filters.
    </div>

    <?php if ($invalidEntries !== []): ?>
      <section id="invalidBox" class="invalid-box">
        <h2>Skipped Invalid Entries</h2>
        <ul id="invalidList">
          <?php foreach ($invalidEntries as $msg): ?>
            <li><?= htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </div>

  <script src="assets/filter.js" defer></script>
</body>
</html>
