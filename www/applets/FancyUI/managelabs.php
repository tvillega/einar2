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

if (!$jailbreak) {
    die("Action forbidden: container isolated from host");
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$socketPath = $settingsData['einard']['socket'] ?? '';
$phpArray   = [];

if ($socketPath !== '') {
    $command  = 'echo exec einar2 labs list --json all | socat - UNIX-CONNECT:' . escapeshellarg($socketPath);
    $response = shell_exec($command);
    if ($response !== null && trim($response) !== '') {
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            $phpArray = $decoded;
        }
    }
}

$labsBasePath  = $docRoot . '/labs';
$availableLabs = [];

if (is_dir($labsBasePath)) {
    $scanDirs = scandir($labsBasePath);
    if (is_array($scanDirs)) {
        foreach ($scanDirs as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }

            $fullPath = $labsBasePath . '/' . $dir;
            if (!is_dir($fullPath)) {
                continue;
            }

            $jsonFile = $fullPath . '/lab.json';
            if (!file_exists($jsonFile)) {
                continue;
            }

            $labData = json_decode(file_get_contents($jsonFile), true);
            if (!is_array($labData)) {
                continue;
            }

            $networksFile = $fullPath . '/networks.json';
            if (file_exists($networksFile)) {
                $netData = json_decode(file_get_contents($networksFile), true);
                if (is_array($netData)) {
                    $labData['networks_data'] = $netData;
                }
            }

            $availableLabs[] = $labData;
        }
    }
}

$groupedContainers = [];
$outcastContainersGroupName = 'System / Chores';

foreach ($phpArray as $row) {
    if (!is_array($row)) {
        continue;
    }
    $nameValue = $row['Name'] ?? '';
    if (preg_match('/^e2-(.+?)-/', $nameValue, $matches)) {
        $labGroupName = $matches[1];
    } else {
        $labGroupName = $outcastContainersGroupName;
    }
    $groupedContainers[$labGroupName][] = $row;
}

$reloadTimeout = (int)($settingsData['eworker']['timeout'] ?? 5000);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Labs — Einar 2.0 FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/managelabs.css">
</head>
<body data-reload-timeout="<?= h((string)$reloadTimeout) ?>">
    <div class="container">
        <header class="topbar">
            <div>
                <h1>Manage Labs</h1>
                <p>Available lab definitions and deployed container groups</p>
            </div>
            <div class="path-pill">applets/FancyUI/managelabs.php</div>
        </header>

        <div class="filter-bar">
            <input
                type="search"
                id="lab-search-input"
                class="filter-input"
                placeholder="Filter available labs or deployed containers (name, switch, machine, image, network, state)..."
                aria-label="Filter available labs and deployed containers"
                autocomplete="off"
            >
            <button type="button" id="lab-search-clear" class="action-btn" style="display: none;">Clear</button>
        </div>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Available Laboratories</h2>
                    <span class="section-count" id="available-labs-count" data-total="<?= count($availableLabs) ?>"><?= count($availableLabs) ?></span>
                </div>

                <?php if (!empty($availableLabs)): ?>
                    <div class="labs-table-wrap">
                        <table class="labs-table">
                            <thead>
                                <tr>
                                    <th>Lab Name</th>
                                    <th>Directory</th>
                                    <th>Switches</th>
                                    <th>Machines</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($availableLabs as $lab): ?>
                                    <?php
                                    $labName = $lab['lab_name'] ?? '';
                                    $labDir  = $lab['lab_dir'] ?? '';

                                    if (isset($lab['networks_data']) && is_array($lab['networks_data'])) {
                                        $switchLines = [];
                                        foreach ($lab['networks_data'] as $sDetails) {
                                            if (isset($sDetails['network'])) {
                                                $switchLines[] = h($sDetails['network']) . ' (net)';
                                            }
                                            if (isset($sDetails['gateway'])) {
                                                $switchLines[] = h($sDetails['gateway']) . ' (gw)';
                                            }
                                        }
                                        $switchesHtml = implode('<br>', $switchLines);
                                    } else {
                                        $switchesHtml = isset($lab['switches']) ? h((string)$lab['switches']) : '';
                                    }

                                    $machineLines = [];
                                    if (isset($lab['machines']) && is_array($lab['machines'])) {
                                        foreach ($lab['machines'] as $mName => $mVal) {
                                            $machineLines[] = h((string)$mName) . ' (' . h((string)$mVal) . ')';
                                        }
                                    }
                                    $machinesHtml = implode('<br>', $machineLines);

                                    $startCommand = 'exec einar2 labs start ' . $labName;
                                    $stopCommand  = 'exec einar2 labs stop ' . $labName;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="cell-scroll lab-name-strong"><?= h($labName) ?></div>
                                        </td>
                                        <td>
                                            <div class="cell-scroll cell-mono"><?= h($labDir) ?></div>
                                        </td>
                                        <td>
                                            <div class="cell-scroll cell-mono"><?= $switchesHtml ?></div>
                                        </td>
                                        <td>
                                            <div class="cell-scroll cell-mono"><?= $machinesHtml ?></div>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="row-actions">
                                                <button
                                                    type="button"
                                                    class="action-btn primary"
                                                    data-payload="<?= h($startCommand) ?>"
                                                    onclick="callFancyEinarDaemon(event, this.dataset.payload)"
                                                >Start</button>

                                                <button
                                                    type="button"
                                                    class="action-btn"
                                                    data-payload="<?= h($stopCommand) ?>"
                                                    onclick="callStreamingEinarDaemon(event, this.dataset.payload)"
                                                >Stop</button>

                                                <form method="GET" action="/applets/FancyUI/createlab.php">
                                                    <input type="hidden" name="laboratory" value="<?= h($labName) ?>">
                                                    <button type="submit" class="action-btn">Edit</button>
                                                </form>

                                                <form method="GET" action="/selfdocs.php">
                                                    <input type="hidden" name="laboratory" value="<?= h($labName) ?>">
                                                    <button type="submit" class="action-btn">Docs</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-msg">No available laboratories found.</div>
                <?php endif; ?>
            </section>

            <section class="section-group">
                <div class="section-header">
                    <h2>Deployed Laboratories</h2>
                    <span class="section-count" id="deployed-labs-count" data-total="<?= count($groupedContainers) ?>"><?= count($groupedContainers) ?></span>
                </div>

                <?php if (!empty($groupedContainers)): ?>
                    <div class="sections-stack" style="gap: 1rem;">
                        <?php foreach ($groupedContainers as $labGroupName => $containers): ?>
                            <?php
                            $attachCommand = 'exec einar2 netns attach lab ' . $labGroupName;
                            $detachCommand = 'exec einar2 netns detach lab ' . $labGroupName;
                            ?>
                            <details class="lab-details">
                                <summary class="lab-summary">
                                    <span>Lab: <?= h($labGroupName) ?></span>
                                    <span class="lab-summary-meta">
                                        <span><?= count($containers) ?> containers</span>
                                        <?php if ($labGroupName !== $outcastContainersGroupName): ?>
                                            <span class="netns-links">
                                                <a
                                                    href="#"
                                                    class="netns-link"
                                                    data-payload="<?= h($attachCommand) ?>"
                                                    onclick="event.preventDefault(); event.stopPropagation(); callStreamingEinarDaemon(event, this.dataset.payload);"
                                                >Attach netns</a>
                                                <a
                                                    href="#"
                                                    class="netns-link"
                                                    data-payload="<?= h($detachCommand) ?>"
                                                    onclick="event.preventDefault(); event.stopPropagation(); callStreamingEinarDaemon(event, this.dataset.payload);"
                                                >Detach netns</a>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </summary>

                                <div class="labs-table-wrap" style="border: none; border-top: 1px solid var(--border); border-radius: 0;">
                                    <table class="labs-table">
                                        <thead>
                                            <tr>
                                                <th>Name</th>
                                                <th>Image</th>
                                                <th>Networks</th>
                                                <th>State</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($containers as $row): ?>
                                                <?php
                                                $rawNameValue  = $row['Name'] ?? '';
                                                $imageValue    = $row['Image'] ?? '';
                                                $networksValue = $row['Networks'] ?? '';
                                                $stateValue    = $row['State'] ?? '';

                                                $displayName = $rawNameValue;
                                                if ($labGroupName !== $outcastContainersGroupName) {
                                                    $prefix = 'e2-' . $labGroupName . '-';
                                                    if (strpos($rawNameValue, $prefix) === 0) {
                                                        $displayName = substr($rawNameValue, strlen($prefix));
                                                    }
                                                }

                                                $isRunning = ($stateValue === 'running');
                                                $openCmd   = 'exec einar2 labs open container ' . $rawNameValue;
                                                ?>
                                                <tr>
                                                    <td>
                                                        <div class="cell-scroll lab-name-strong"><?= h($displayName) ?></div>
                                                    </td>
                                                    <td>
                                                        <div class="cell-scroll cell-mono"><?= h($imageValue) ?></div>
                                                    </td>
                                                    <td>
                                                        <div class="cell-scroll cell-mono"><?= h($networksValue) ?></div>
                                                    </td>
                                                    <td>
                                                        <?php if ($isRunning): ?>
                                                            <span class="state-running">running</span>
                                                        <?php else: ?>
                                                            <span class="state-other"><?= h($stateValue) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="text-align: right;">
                                                        <?php if ($rawNameValue === 'einar2-webui'): ?>
                                                            <span class="webui-pill">WEBUI</span>
                                                        <?php else: ?>
                                                            <button
                                                                type="button"
                                                                class="action-btn"
                                                                data-payload="<?= h($openCmd) ?>"
                                                                onclick="callEinarDaemon(event, this.dataset.payload)"
                                                                <?= $isRunning ? '' : 'disabled' ?>
                                                            >Open</button>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-msg">No deployed laboratories found.</div>
                <?php endif; ?>

                <div id="filter-no-matches" class="empty-msg filter-empty-msg">
                    No laboratories or containers match the current filter.
                </div>
            </section>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
        </nav>
    </div>

    <div id="loading-overlay" class="overlay-backdrop overlay-light">
        <div class="spinner"></div>
        <div class="overlay-label">Applying changes...</div>
    </div>

    <div id="streaming-overlay" class="overlay-backdrop overlay-dark">
        <div class="spinner"></div>
        <div class="overlay-label">Applying changes...</div>
        <pre id="terminal-output" class="terminal-box"></pre>
    </div>

    <script src="/applets/FancyUI/assets/managelabs.js"></script>
</body>
</html>
