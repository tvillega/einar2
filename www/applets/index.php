<?php
declare(strict_types=1);

require_once __DIR__ . '/assets/methods.php';

if (isset($_GET['asset'], $_GET['file']) && is_string($_GET['asset']) && is_string($_GET['file'])) {
    applet_stream_asset($_GET['asset'], $_GET['file']);
    exit;
}

$state = applet_discover_all();
$appletsDir = $state['dir'];
$rootError = $state['rootError'];
$validApplets = $state['valid'];
$invalidEntries = $state['invalid'];

$validBySlug = array();
foreach ($validApplets as $item) {
    $validBySlug[$item['slug']] = $item;
}

$launchFeedback = null;

if (isset($_GET['open']) && is_string($_GET['open'])) {
    $openSlug = basename($_GET['open']);
    if (isset($validBySlug[$openSlug])) {
        $target = $validBySlug[$openSlug];
        $entryFile = ltrim(str_replace('\\', '/', $target['index']), '/');
        if ($entryFile === '') {
            $entryFile = 'index.html';
        }
        header('Location: /configs/applets/' . rawurlencode($target['slug']) . '/' . str_replace('%2F', '/', rawurlencode($entryFile)));
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'launch_applet') {
    $reqSlug = is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '';

    if (!isset($validBySlug[$reqSlug])) {
        $launchFeedback = array('ok' => false, 'message' => 'Unknown or invalid applet');
    } else {
        $targetApplet = $validBySlug[$reqSlug];
        if ($targetApplet['type'] !== 'external') {
            $entryFile = ltrim(str_replace('\\', '/', $targetApplet['index']), '/');
            if ($entryFile === '') {
                $entryFile = 'index.html';
            }
            header('Location: /configs/applets/' . rawurlencode($targetApplet['slug']) . '/' . str_replace('%2F', '/', rawurlencode($entryFile)));
            exit;
        }

        $res = applet_launch_via_einard($targetApplet['slug'], $targetApplet['index']);
        $launchFeedback = array(
            'ok' => $res['ok'],
            'message' => $res['ok']
                ? "einard responded: {$res['reply']} for {$targetApplet['name']}"
                : "einard launch failed: {$res['error']}",
        );
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Einar2 Applet Hub</title>
  <link rel="stylesheet" href="assets/main.css" />
</head>
<body>
  <div class="container">
    <header class="topbar">
      <div>
        <h1>Einar2 Applet Hub</h1>
        <p>Extensions stored in <code>config/applets/&lt;name&gt;/applet.json</code> without modifying core Einar2 binaries.</p>
      </div>
      <div class="path-pill"><?= applet_h($appletsDir) ?></div>
    </header>

    <div
      id="launchBanner"
      class="notice"
      role="status"
      style="<?= $launchFeedback !== null ? '' : 'display: none;' ?>"
    ><?= $launchFeedback !== null ? applet_h($launchFeedback['message']) : '' ?></div>

    <?php if ($rootError !== null): ?>
      <div class="notice"><?= applet_h($rootError) ?></div>
    <?php elseif (empty($validApplets)): ?>
      <div class="notice">
        No valid applets found yet. Create a folder under <code><?= applet_h($appletsDir) ?></code> containing a valid <code>applet.json</code>.
      </div>
    <?php else: ?>
      <div class="toolbar">
        <input
          id="appletSearch"
          class="search-input"
          type="search"
          placeholder="Search applets by name, folder, or summary..."
          aria-label="Search applets"
        />
        <select id="appletTypeFilter" class="filter-select" aria-label="Filter by applet type">
          <option value="all">All types</option>
          <option value="webui">WebUI</option>
          <option value="external">External</option>
        </select>
      </div>

      <div id="emptyFilterNotice" class="notice" style="display: none;">
        No applets match the current search or type filter.
      </div>

      <main class="grid">
        <?php foreach ($validApplets as $applet): ?>
          <?php
            $iconSrc = $applet['has_icon']
              ? '?asset=' . urlencode($applet['slug']) . '&file=' . urlencode($applet['icon'])
              : '';
            $isExternal = $applet['type'] === 'external';
            $entryFile = ltrim(str_replace('\\', '/', $applet['index']), '/');
            if ($entryFile === '') {
                $entryFile = 'index.html';
            }
            $directHref = '/configs/applets/' . rawurlencode($applet['slug']) . '/' . str_replace('%2F', '/', rawurlencode($entryFile));
          ?>
          <article
            class="card"
            data-name="<?= applet_h(strtolower($applet['name'])) ?>"
            data-slug="<?= applet_h(strtolower($applet['slug'])) ?>"
            data-summary="<?= applet_h(strtolower($applet['summary'])) ?>"
            data-type="<?= applet_h($applet['type']) ?>"
          >
            <div>
              <div class="card-head">
                <div class="icon-box">
                  <?php if ($iconSrc !== ''): ?>
                    <img src="<?= applet_h($iconSrc) ?>" alt="<?= applet_h($applet['name']) ?> icon" />
                  <?php else: ?>
                    <?= applet_h(strtoupper(substr($applet['name'], 0, 2))) ?>
                  <?php endif; ?>
                </div>
                <div class="title-wrap">
                  <div class="ns-row">
                    <span><?= applet_h($applet['author']) ?> /</span>
                    <span class="type-badge <?= $isExternal ? 'external' : '' ?>">
                      <?= applet_h($applet['type']) ?>
                    </span>
                  </div>
                  <h2 class="applet-title"><?= applet_h($applet['name']) ?></h2>
                  <div class="slug-line">dir: <?= applet_h($applet['slug']) ?>/</div>
                </div>
              </div>
              <p class="summary"><?= applet_h($applet['summary']) ?></p>
            </div>

            <div>
              <div class="tags-line">
                <span class="tag"><?= applet_h($applet['version']) ?></span>
                <span class="tag">index: <?= applet_h($applet['index']) ?></span>
                <span><?= applet_h($applet['updated']) ?></span>
              </div>

              <div class="card-foot">
                <div class="metrics">
                  <span>&#8595; <?= applet_h($applet['pulls']) ?></span>
                  <span>&#9733; <?= applet_h($applet['stars']) ?></span>
                </div>
                <?php if (!$isExternal): ?>
                  <a class="launch-btn" href="<?= applet_h($directHref) ?>">Open UI</a>
                <?php else: ?>
                  <form method="post" action="" class="launch-form" data-launch-form>
                    <input type="hidden" name="action" value="launch_applet" />
                    <input type="hidden" name="slug" value="<?= applet_h($applet['slug']) ?>" />
                    <button type="submit" class="launch-btn">Launch Applet</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </main>
    <?php endif; ?>

    <?php if (!empty($invalidEntries)): ?>
      <section class="invalid-box">
        <h2>Ignored Directories (Failed applet.json Validation)</h2>
        <ul>
          <?php foreach ($invalidEntries as $bad): ?>
            <li><strong><?= applet_h($bad['slug']) ?></strong>: <?= applet_h($bad['reason']) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  </div>

  <script src="assets/main.js"></script>
</body>
</html>
