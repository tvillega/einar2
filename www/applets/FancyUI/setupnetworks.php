<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

require_once $docRoot . '/vendor/Cloudflare/ip_in_range.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$validForm      = true;
$formSubmitted  = false;
$queryStringSet = false;
$queryString    = '';
$networksData   = [];

$rawLabParam       = $_GET['laboratory'] ?? '';
$labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', (string)$rawLabParam);
$labPath           = $docRoot . '/labs/' . $labNameNormalized;
$labFile           = $labPath . '/lab.json';

if ($labNameNormalized === '' || !file_exists($labFile)) {
    die("Laboratory configuration not found");
}

$labData = json_decode(file_get_contents($labFile), true);
if (!is_array($labData)) {
    die("Invalid laboratory configuration JSON");
}

$switchesNumber = (int)($labData['switches'] ?? 1) - 1;
if ($switchesNumber < 0) {
    $switchesNumber = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $queryStringSet = true;
    $queryString    = '?laboratory=' . urlencode($labNameNormalized);

    $networks = [];

    for ($i = 0; $i <= $switchesNumber; $i++) {
        $switch = 'switch' . $i;
        if (isset($_POST[$switch]) && is_array($_POST[$switch])) {
            $network = trim((string)($_POST[$switch]['network'] ?? ''));
            $mask    = trim((string)($_POST[$switch]['mask'] ?? ''));
            $gateway = trim((string)($_POST[$switch]['gateway'] ?? ''));

            $networks[$switch] = [
                'network' => $network,
                'mask'    => $mask,
                'gateway' => $gateway,
            ];
        }
    }

    file_put_contents($labPath . '/networks.json', json_encode($networks, JSON_PRETTY_PRINT));

    header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized) . "&submitted");
    exit;
} elseif (isset($_GET['submitted'])) {
    $jsonFile = $labPath . '/networks.json';
    if (file_exists($jsonFile)) {
        $decoded = json_decode(file_get_contents($jsonFile), true);
        if (is_array($decoded)) {
            $networksData = $decoded;
        }
    }

    $queryStringSet = true;
    $queryString    = '?laboratory=' . urlencode($labNameNormalized);
    $formSubmitted  = true;
}

$labDataName     = (string)($labData['lab_name'] ?? $labNameNormalized);
$encodedLabParam = urlencode($labNameNormalized);
$networksFile    = $labPath . '/networks.json';

$duplicatedNets = [];
if ($formSubmitted && is_array($networksData)) {
    $allSubmittedNets = [];
    foreach ($networksData as $switchData) {
        if (is_array($switchData) && isset($switchData['network'])) {
            $allSubmittedNets[] = $switchData['network'];
        }
    }
    $duplicatedNets = array_diff_assoc($allSubmittedNets, array_unique($allSubmittedNets));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setup Networks — Einar 2.0 FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/setupnetworks.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1><?= $queryStringSet ? 'Editing ' . h($labDataName) . ' networks' : 'Setup ' . h($labDataName) . ' networks' ?></h1>
                <p>Assign IPv4 networks, subnet masks, and gateways per switch</p>
            </div>
            <div class="path-pill">applets/FancyUI/setupnetworks.php</div>
        </header>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Switch Networks</h2>
                    <span class="section-count">Step 2 of 4</span>
                </div>

                <form action="<?= h($_SERVER["PHP_SELF"]) ?>?laboratory=<?= h($encodedLabParam) ?>" method="post">
                    <div class="notice">
                        <div class="step-badge">Step 2 of 4</div>
                        <p class="help-note">
                            Note that a network gateway is what allows your laboratory to reach the internet e.g. yahoo.com
                        </p>
                        <p class="help-note" style="margin-bottom: 0;">
                            For example if your network is <code>n.n.n.n</code> you can set <code>n.n.n.244</code> as network gateway.
                        </p>
                    </div>

                    <div class="switches-stack">
                        <?php for ($i = 0; $i <= $switchesNumber; $i++): ?>
                            <?php
                            $switch = 'switch' . $i;

                            $netId    = 'network' . $i;
                            $netVal   = ($formSubmitted && isset($networksData[$switch]['network']))
                                ? (string)$networksData[$switch]['network']
                                : '';
                            $netName  = $switch . '[network]';

                            $maskId   = 'mask' . $i;
                            $maskVal  = ($formSubmitted && isset($networksData[$switch]['mask']))
                                ? (string)$networksData[$switch]['mask']
                                : '';
                            $maskName = $switch . '[mask]';

                            $gwId     = 'gateway' . $i;
                            $gwVal    = ($formSubmitted && isset($networksData[$switch]['gateway']))
                                ? (string)$networksData[$switch]['gateway']
                                : '';
                            $gwName   = $switch . '[gateway]';

                            $validMask = true;
                            ?>
                            <fieldset class="switch-card">
                                <div class="switch-header">
                                    <legend class="switch-title"><?= h($switch) ?></legend>
                                </div>

                                <div class="net-rows">
                                    <div class="net-row">
                                        <label class="net-label" for="<?= h($netId) ?>">Network:</label>
                                        <input
                                            type="text"
                                            class="net-input"
                                            value="<?= h($netVal) ?>"
                                            id="<?= h($netId) ?>"
                                            name="<?= h($netName) ?>"
                                            required
                                        >
                                        <?php if ($formSubmitted): ?>
                                            <?php
                                            if (!filter_var($netVal, FILTER_VALIDATE_IP)) {
                                                $validForm = false;
                                                echo '<span class="status-pill status-bad">INVALID</span>';
                                            } elseif (in_array($netVal, $duplicatedNets, true)) {
                                                $validForm = false;
                                                echo '<span class="status-pill status-dup">DUP</span>';
                                            } else {
                                                echo '<span class="status-pill status-ok">OK</span>';
                                            }
                                            ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="net-row">
                                        <label class="net-label" for="<?= h($maskId) ?>">Mask:</label>
                                        <input
                                            type="text"
                                            class="net-input"
                                            value="<?= h($maskVal) ?>"
                                            id="<?= h($maskId) ?>"
                                            name="<?= h($maskName) ?>"
                                            required
                                        >
                                        <?php if ($formSubmitted): ?>
                                            <?php
                                            if (!is_numeric($maskVal) || (int)$maskVal < 0 || (int)$maskVal > 32) {
                                                $validForm = false;
                                                $validMask = false;
                                                echo '<span class="status-pill status-bad">INVALID</span>';
                                            } else {
                                                echo '<span class="status-pill status-ok">OK</span>';
                                            }
                                            ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="net-row">
                                        <label class="net-label" for="<?= h($gwId) ?>">Gateway:</label>
                                        <input
                                            type="text"
                                            class="net-input"
                                            value="<?= h($gwVal) ?>"
                                            id="<?= h($gwId) ?>"
                                            name="<?= h($gwName) ?>"
                                            required
                                        >
                                        <?php if ($formSubmitted): ?>
                                            <?php
                                            $networkCidr = $netVal . '/' . $maskVal;
                                            if (!$validMask) {
                                                $validForm = false;
                                                echo '<span class="status-pill status-bad">ERROR</span>';
                                            } elseif (!filter_var($gwVal, FILTER_VALIDATE_IP)) {
                                                $validForm = false;
                                                echo '<span class="status-pill status-bad">INVALID</span>';
                                            } elseif (!ipv4_in_range($gwVal, $networkCidr)) {
                                                $validForm = false;
                                                echo '<span class="status-pill status-bad">FAILED</span>';
                                            } else {
                                                echo '<span class="status-pill status-ok">OK</span>';
                                            }
                                            ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </fieldset>
                        <?php endfor; ?>
                    </div>

                    <div class="actions-bar">
                        <button type="submit" class="action-btn primary">Submit</button>
                        <?php if (file_exists($networksFile)): ?>
                            <a
                                class="saved-link"
                                href="<?= h($_SERVER['PHP_SELF']) ?>?laboratory=<?= h($encodedLabParam) ?>&submitted"
                            >(load saved configuration)</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <?php if ($formSubmitted): ?>
                <section class="section-group">
                    <div class="section-header">
                        <h2>Networks Loaded</h2>
                        <span class="section-count"><?= $validForm ? 'Valid' : 'Check Fields' ?></span>
                    </div>
                    <div class="notice">
                        <p class="help-note" style="margin-bottom: 0;">
                            To update its values, fill the form and submit it again.
                        </p>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/createlab.php?laboratory=<?= h($encodedLabParam) ?>">Previous (Edit Lab)</a>
            <span>|</span>
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
            <span>|</span>
            <?php if ($queryStringSet && $validForm): ?>
                <a href="/applets/FancyUI/setupinterfaces.php<?= h($queryString) ?>">Next (Setup Interfaces)</a>
            <?php elseif (!$validForm): ?>
                <span class="footer-disabled" title="One or more fields are not valid">Next (Setup Interfaces)</span>
            <?php else: ?>
                <span class="footer-disabled" title="Submit networks first">Next (Setup Interfaces)</span>
            <?php endif; ?>
        </nav>
    </div>
</body>
</html>
