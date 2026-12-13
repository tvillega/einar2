<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

require_once $docRoot . '/vendor/Cloudflare/ip_in_range.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$machinesHaveIflistSet = false;
$validForm             = true;
$formSubmitted         = false;
$queryStringSet        = false;
$queryString           = '';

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

$switchesNumber = (int)($labData['switches'] ?? 1);
if ($switchesNumber < 1) {
    $switchesNumber = 1;
}

$networksPath = $labPath . '/networks.json';
$servicesPath = $labPath . '/services.json';

$networks = file_exists($networksPath)
    ? (json_decode(file_get_contents($networksPath), true) ?: [])
    : [];
$services = file_exists($servicesPath)
    ? (json_decode(file_get_contents($servicesPath), true) ?: [])
    : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $labMachines = (isset($labData['machines']) && is_array($labData['machines'])) ? $labData['machines'] : [];
    foreach ($labMachines as $machineName => $machineNumber) {
        $machineType = (string)$machineName . 'Type';
        if (isset($_POST[$machineType]) && is_array($_POST[$machineType])) {
            $existingType = (isset($services[$machineType]) && is_array($services[$machineType]))
                ? $services[$machineType]
                : [];
            $services[$machineType] = array_replace_recursive($existingType, $_POST[$machineType]);
        }
    }

    file_put_contents($servicesPath, json_encode($services, JSON_PRETTY_PRINT));

    header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized) . "&submitted");
    exit;
} elseif (isset($_GET['submitted'])) {
    if (file_exists($servicesPath)) {
        $formSubmitted  = true;
        $queryStringSet = true;
        $queryString    = '?laboratory=' . urlencode($labNameNormalized);
    }
}

$labDataName     = (string)($labData['lab_name'] ?? $labNameNormalized);
$encodedLabParam = urlencode($labNameNormalized);
$labMachines     = (isset($labData['machines']) && is_array($labData['machines'])) ? $labData['machines'] : [];

$duplicatedIpAddresses = [];
if ($formSubmitted) {
    $allSubmittedIpAddresses = [];
    foreach ($services as $machineType) {
        if (!is_array($machineType)) {
            continue;
        }
        foreach ($machineType as $machineEntry) {
            if (!is_array($machineEntry) || !isset($machineEntry['if_list']) || !is_array($machineEntry['if_list'])) {
                continue;
            }
            foreach ($machineEntry['if_list'] as $interface) {
                if (is_array($interface) && isset($interface['ip'])) {
                    $allSubmittedIpAddresses[] = $interface['ip'];
                }
            }
        }
    }
    $duplicatedIpAddresses = array_diff_assoc($allSubmittedIpAddresses, array_unique($allSubmittedIpAddresses));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setup Services — Einar 2.0 FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/setupservices.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1><?= (($queryStringSet ? 'Editing ' : 'Setup ') . h($labDataName) . ' services') ?></h1>
                <p>Wire each machine interface to a switch subnet, IP address, and gateway</p>
            </div>
            <div class="path-pill">applets/FancyUI/setupservices.php</div>
        </header>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Service Networking</h2>
                    <span class="section-count">Step 4 of 4</span>
                </div>

                <form action="<?= h($_SERVER["PHP_SELF"]) ?>?laboratory=<?= h($encodedLabParam) ?>" method="post">
                    <div class="notice">
                        <div class="step-badge">Step 4 of 4</div>
                        <p class="help-note">
                            Select the switch subnet for each interface, assign an IPv4 address within that range, and set the default gateway.
                        </p>
                    </div>

                    <div class="machine-group-stack">
                        <?php foreach ($labMachines as $machineName => $machineNumber): ?>
                            <?php
                            $machineNameStr = (string)$machineName;
                            $machineCount   = (int)$machineNumber;
                            $machineType    = $machineNameStr . 'Type';
                            $machineTitle   = strtoupper($machineNameStr) . "'s";
                            ?>
                            <div class="machine-type-block">
                                <h3 class="machine-type-heading"><?= h($machineTitle) ?></h3>

                                <div class="services-grid">
                                    <?php for ($i = 0; $i <= $machineCount - 1; $i++): ?>
                                        <?php
                                        $machineID          = $machineNameStr . $i;
                                        $rawIfNumber      = (int)($services[$machineType][$machineID]['if_number'] ?? 1);
                                        $machineIfnumber    = max(0, $rawIfNumber - 1);
                                        $machineDisplayName = (string)($services[$machineType][$machineID]['name'] ?? $machineID);

                                        $machineIflist = [];
                                        if (isset($services[$machineType][$machineID]['if_list']) && is_array($services[$machineType][$machineID]['if_list'])) {
                                            $machineIflist         = $services[$machineType][$machineID]['if_list'];
                                            $machinesHaveIflistSet = true;
                                        }

                                        if ($formSubmitted && $machinesHaveIflistSet) {
                                            $allSubmittedIfs = [];
                                            foreach ($machineIflist as $machineIf) {
                                                if (is_array($machineIf) && isset($machineIf['if'])) {
                                                    $allSubmittedIfs[] = $machineIf['if'];
                                                }
                                            }
                                            $duplicatedIfs = array_diff_assoc($allSubmittedIfs, array_unique($allSubmittedIfs));
                                        } else {
                                            $duplicatedIfs = [];
                                        }
                                        ?>
                                        <fieldset class="service-card">
                                            <div class="service-header">
                                                <legend class="service-title">
                                                    <?= h($machineDisplayName) ?>
                                                    <span class="service-id-muted">(<?= h($machineID) ?>)</span>
                                                </legend>
                                            </div>

                                            <?php for ($j = 0; $j <= $machineIfnumber; $j++): ?>
                                                <?php
                                                $eth = 'eth' . $j;

                                                $ifconnId   = $machineID . '_if' . $j;
                                                $ifconnName = $machineType . '[' . $machineID . '][if_list][' . $j . '][if]';
                                                $ifconnVal  = ($formSubmitted && isset($services[$machineType][$machineID]['if_list'][$j]['if']))
                                                    ? $services[$machineType][$machineID]['if_list'][$j]['if']
                                                    : null;

                                                $ipId   = $machineID . '_ip' . $j;
                                                $ipName = $machineType . '[' . $machineID . '][if_list][' . $j . '][ip]';
                                                $ipVal  = ($formSubmitted && isset($services[$machineType][$machineID]['if_list'][$j]['ip']))
                                                    ? (string)$services[$machineType][$machineID]['if_list'][$j]['ip']
                                                    : '';
                                                ?>
                                                <div class="iface-slot">
                                                    <div class="eth-label"><?= h($eth) ?></div>

                                                    <div class="svc-rows">
                                                        <div class="svc-row">
                                                            <label class="svc-label" for="<?= h($ifconnId) ?>">Connected to:</label>
                                                            <select
                                                                id="<?= h($ifconnId) ?>"
                                                                name="<?= h($ifconnName) ?>"
                                                                class="svc-select"
                                                                required
                                                            >
                                                                <?php for ($k = 0; $k <= $switchesNumber - 1; $k++): ?>
                                                                    <?php
                                                                    $isSelected = ($formSubmitted && $ifconnVal !== null && (string)$ifconnVal === (string)$k) ? 'selected' : '';
                                                                    $switch     = 'switch' . $k;
                                                                    $swNet      = (string)($networks[$switch]['network'] ?? '');
                                                                    $swMask     = (string)($networks[$switch]['mask'] ?? '');
                                                                    $cidr       = $swNet . '/' . $swMask;
                                                                    ?>
                                                                    <option value="<?= $k ?>" <?= $isSelected ?>><?= h($cidr) ?></option>
                                                                <?php endfor; ?>
                                                            </select>

                                                            <?php if ($formSubmitted): ?>
                                                                <?php
                                                                if (!$machinesHaveIflistSet) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-unset">UNSET</span>';
                                                                } elseif (in_array($ifconnVal, $duplicatedIfs, true)) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-dup">DUP</span>';
                                                                } else {
                                                                    echo '<span class="status-pill status-ok">OK</span>';
                                                                }
                                                                ?>
                                                            <?php endif; ?>
                                                        </div>

                                                        <div class="svc-row">
                                                            <label class="svc-label" for="<?= h($ipId) ?>">ip:</label>
                                                            <input
                                                                type="text"
                                                                class="svc-input"
                                                                value="<?= h($ipVal) ?>"
                                                                id="<?= h($ipId) ?>"
                                                                name="<?= h($ipName) ?>"
                                                                required
                                                            >

                                                            <?php if ($formSubmitted): ?>
                                                                <?php
                                                                $cidr = null;
                                                                if ($machinesHaveIflistSet && $ifconnVal !== null && $ifconnVal !== '') {
                                                                    $switch = 'switch' . $ifconnVal;
                                                                    if (isset($networks[$switch]['network'], $networks[$switch]['mask'])) {
                                                                        $cidr = $networks[$switch]['network'] . '/' . $networks[$switch]['mask'];
                                                                    }
                                                                }

                                                                if (!$machinesHaveIflistSet) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-unset">UNSET</span>';
                                                                } elseif (!filter_var($ipVal, FILTER_VALIDATE_IP)) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-bad">INVALID</span>';
                                                                } elseif ($cidr !== null && !ipv4_in_range($ipVal, $cidr)) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-bad">FAILED</span>';
                                                                } elseif (in_array($ipVal, $duplicatedIpAddresses, true)) {
                                                                    $validForm = false;
                                                                    echo '<span class="status-pill status-dup">DUP</span>';
                                                                } else {
                                                                    echo '<span class="status-pill status-ok">OK</span>';
                                                                }
                                                                ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endfor; ?>

                                            <div class="gw-section">
                                                <?php
                                                $gwId   = $machineID . '_gw';
                                                $gwName = $machineType . '[' . $machineID . '][gw]';
                                                $gwVal  = ($formSubmitted && isset($services[$machineType][$machineID]['gw']))
                                                    ? (string)$services[$machineType][$machineID]['gw']
                                                    : '';
                                                ?>
                                                <div class="svc-row">
                                                    <label class="svc-label" for="<?= h($gwId) ?>">Default gateway:</label>
                                                    <input
                                                        type="text"
                                                        class="svc-input"
                                                        value="<?= h($gwVal) ?>"
                                                        id="<?= h($gwId) ?>"
                                                        name="<?= h($gwName) ?>"
                                                        required
                                                    >

                                                    <?php if ($formSubmitted): ?>
                                                        <?php
                                                        if (!filter_var($gwVal, FILTER_VALIDATE_IP)) {
                                                            $validForm = false;
                                                            echo '<span class="status-pill status-bad">INVALID</span>';
                                                        } else {
                                                            echo '<span class="status-pill status-ok">VALID</span>';
                                                        }
                                                        ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </fieldset>
                                    <?php endfor; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="actions-bar">
                        <button type="submit" class="action-btn primary">Submit</button>
                        <?php if (file_exists($servicesPath) && $machinesHaveIflistSet): ?>
                            <a
                                class="saved-link"
                                href="<?= h($_SERVER['PHP_SELF']) ?>?laboratory=<?= h($encodedLabParam) ?>&submitted"
                            >(load saved configurations)</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <?php if ($formSubmitted): ?>
                <section class="section-group">
                    <div class="section-header">
                        <h2><?= $machinesHaveIflistSet ? 'Services Loaded' : 'Interfaces Changed' ?></h2>
                        <span class="section-count"><?= $validForm ? 'Valid' : 'Check Fields' ?></span>
                    </div>
                    <div class="notice">
                        <p class="help-note">
                            <?= $machinesHaveIflistSet
                                ? 'To update its values, fill the form and submit it again.'
                                : 'Please fill the form and submit it again.' ?>
                        </p>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/setupinterfaces.php?laboratory=<?= h($encodedLabParam) ?>">Previous (Edit Interfaces)</a>
            <span>|</span>
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
            <span>|</span>
            <?php if ($queryStringSet && $validForm): ?>
                <a href="/applets/FancyUI/createcomposefile.php<?= h($queryString) ?>">Next (Create Compose File)</a>
            <?php elseif (!$validForm): ?>
                <span class="footer-disabled" title="One or more fields are not valid">Next (Create Compose File)</span>
            <?php else: ?>
                <span class="footer-disabled" title="Submit services first">Next (Create Compose File)</span>
            <?php endif; ?>
        </nav>
    </div>
</body>
</html>
