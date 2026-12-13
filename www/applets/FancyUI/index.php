<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

$settingsFile = $docRoot . '/webui.json';
if (!file_exists($settingsFile)) {
    die("File webui.json missing at document root");
}

$settingsRaw  = file_get_contents($settingsFile);
$settingsData = json_decode($settingsRaw, true) ?: [];
$jailbreak    = !empty($settingsData['einar2']['jailbreak']);

require_once __DIR__ . '/assets/data.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$sections = [
    'tasks'    => 'Tasks',
    'programs' => 'Programs',
    'configs'  => 'Configurations',
    'chores'   => 'Chores',
];

$groupedItems = [];
foreach ($sections as $key => $label) {
    $groupedItems[$key] = [];
}

foreach ($items as $item) {
    $sec = $item['section'] ?? 'tasks';
    $groupedItems[$sec][] = $item;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Einar 2.0 — FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1>Welcome to Einar 2.0</h1>
                <p>Tasks, programs, configurations, and host chores</p>
            </div>
            <div class="path-pill">applets/FancyUI/index.php</div>
        </header>

        <?php if (!$jailbreak): ?>
            <div class="notice">
                <strong>Standard mode active:</strong> Daemon actions and jailbreak-only controls are locked until <code>jailbreak</code> is enabled in <code>webui.json</code>.
            </div>
        <?php endif; ?>

        <div class="toolbar">
            <input
                id="searchInput"
                class="search-input"
                type="search"
                placeholder="Filter by title, command, or tag..."
                aria-label="Filter items"
            >
            <select id="sectionFilter" class="filter-select" aria-label="Filter by section">
                <option value="all">All sections</option>
                <?php foreach ($sections as $key => $label): ?>
                    <option value="<?= h($key) ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="stateFilter" class="filter-select" aria-label="Filter by availability">
                <option value="all">All states</option>
                <option value="enabled">Available</option>
                <option value="disabled">Locked / Legacy</option>
            </select>
        </div>

        <main id="cardGrid" class="sections-stack">
            <?php foreach ($sections as $sectionKey => $sectionLabel): ?>
                <?php if (empty($groupedItems[$sectionKey])) continue; ?>
                <section class="section-group" data-section-group="<?= h($sectionKey) ?>">
                    <div class="section-header">
                        <h2><?= h($sectionLabel) ?></h2>
                        <span class="section-count"><?= count($groupedItems[$sectionKey]) ?></span>
                    </div>

                    <div class="grid">
                        <?php foreach ($groupedItems[$sectionKey] as $item): ?>
                            <?php include __DIR__ . '/assets/item.php'; ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </main>

        <div id="emptyNotice" class="invalid-box" style="display: none;">
            <h2>No matching items</h2>
            <ul>
                <li>Try clearing the search box or resetting the section/state filters.</li>
            </ul>
        </div>
    </div>

    <script src="/applets/FancyUI/assets/daemonCall.js"></script>
</body>
</html>
