<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$validForm      = true;
$formSubmitted  = false;
$queryStringSet = false;
$queryString    = '';
$servicesData   = [];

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $queryStringSet = true;
    $queryString    = '?laboratory=' . urlencode($labNameNormalized);

    $services = $_POST;
    foreach ($services as &$machinesById) {
        if (!is_array($machinesById)) {
            continue;
        }
        foreach ($machinesById as &$interfaceConfig) {
            if (is_array($interfaceConfig) && isset($interfaceConfig['name']) && is_string($interfaceConfig['name'])) {
                $interfaceConfig['name'] = preg_replace('/[^a-zA-Z0-9_]/', '-', $interfaceConfig['name']);
            }
        }
        unset($interfaceConfig);
    }
    unset($machinesById);

    file_put_contents($labPath . '/services.json', json_encode($services, JSON_PRETTY_PRINT));

    header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized) . "&submitted");
    exit;
} elseif (isset($_GET['submitted'])) {
    $jsonFile = $labPath . '/services.json';
    if (file_exists($jsonFile)) {
        $decoded = json_decode(file_get_contents($jsonFile), true);
        if (is_array($decoded)) {
            $servicesData = $decoded;
        }
    }

    $queryStringSet = true;
    $queryString    = '?laboratory=' . urlencode($labNameNormalized);
    $formSubmitted  = true;
}

$labDataName     = (string)($labData['lab_name'] ?? $labNameNormalized);
$encodedLabParam = urlencode($labNameNormalized);
$servicesFile    = $labPath . '/services.json';
$labMachines     = (isset($labData['machines']) && is_array($labData['machines'])) ? $labData['machines'] : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setup Interfaces — Einar 2.0 FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/setupinterfaces.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1><?= ($queryStringSet ? 'Editing ' : 'Setup ') . h($labDataName) . ' interfaces' ?></h1>
                <p>Assign hostnames and switch interface counts per machine instance</p>
            </div>
            <div class="path-pill">applets/FancyUI/setupinterfaces.php</div>
        </header>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Machine Interfaces</h2>
                    <span class="section-count">Step 3 of 4</span>
                </div>

                <form action="<?= h($_SERVER["PHP_SELF"]) ?>?laboratory=<?= h($encodedLabParam) ?>" method="post">
                    <div class="notice">
                        <div class="step-badge">Step 3 of 4</div>
                        <?php if (file_exists($servicesFile) && $formSubmitted): ?>
                            <p class="help-note">
                                Note that the services editor (step 4) relies on the number of interfaces you set here.
                            </p>
                        <?php else: ?>
                            <p class="help-note">
                                Configure a unique name and number of interfaces for each machine in your topology.
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="machine-group-stack">
                        <?php foreach ($labMachines as $machineName => $machineNumber): ?>
                            <?php
                            $machineNameStr = (string)$machineName;
                            $machineCount   = (int)$machineNumber;
                            $machineType    = $machineNameStr . 'Type';
                            $machineTitle   = strtoupper($machineNameStr) . "'s";

                            if ($formSubmitted && isset($servicesData[$machineType]) && is_array($servicesData[$machineType])) {
                                $allSubmittedNames = [];
                                foreach ($servicesData[$machineType] as $machineData) {
                                    if (is_array($machineData) && isset($machineData['name'])) {
                                        $allSubmittedNames[] = $machineData['name'];
                                    }
                                }
                                $duplicatedNames = array_diff_assoc($allSubmittedNames, array_unique($allSubmittedNames));
                            } else {
                                $duplicatedNames = [];
                            }
                            ?>
                            <div class="machine-type-block">
                                <h3 class="machine-type-heading"><?= h($machineTitle) ?></h3>

                                <div class="interfaces-grid">
                                    <?php for ($i = 0; $i <= $machineCount - 1; $i++): ?>
                                        <?php
                                        $machineID = $machineNameStr . $i;

                                        $nameId  = $machineID . '_name';
                                        $nameVal = ($formSubmitted && isset($servicesData[$machineType][$machineID]['name']))
                                            ? (string)$servicesData[$machineType][$machineID]['name']
                                            : '';
                                        $nameAttr = $machineType . '[' . $machineID . '][name]';

                                        $ifId       = $machineID . '_ifnumber';
                                        $ifSavedVal = ($formSubmitted && isset($servicesData[$machineType][$machineID]['if_number']))
                                            ? $servicesData[$machineType][$machineID]['if_number']
                                            : null;
                                        $ifAttr = $machineType . '[' . $machineID . '][if_number]';
                                        ?>
                                        <fieldset class="iface-card">
                                            <div class="iface-header">
                                                <legend class="iface-title"><?= h($machineID) ?></legend>
                                            </div>

                                            <div class="iface-rows">
                                                <div class="iface-row">
                                                    <label class="iface-label" for="<?= h($nameId) ?>">Name:</label>
                                                    <input
                                                        type="text"
                                                        class="iface-input"
                                                        value="<?= h($nameVal) ?>"
                                                        id="<?= h($nameId) ?>"
                                                        name="<?= h($nameAttr) ?>"
                                                        pattern=".*\S.*"
                                                        required
                                                    >
                                                    <?php if ($formSubmitted): ?>
                                                        <?php
                                                        $submittedName = $servicesData[$machineType][$machineID]['name'] ?? null;
                                                        if (!is_string($submittedName) || trim($submittedName) === '') {
                                                            $validForm = false;
                                                            echo '<span class="status-pill status-bad">EMPTY</span>';
                                                        } elseif (in_array($submittedName, $duplicatedNames, true)) {
                                                            $validForm = false;
                                                            echo '<span class="status-pill status-dup">DUP</span>';
                                                        } else {
                                                            echo '<span class="status-pill status-ok">OK</span>';
                                                        }
                                                        ?>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="iface-row">
                                                    <label class="iface-label" for="<?= h($ifId) ?>">Interfaces:</label>
                                                    <select
                                                        id="<?= h($ifId) ?>"
                                                        name="<?= h($ifAttr) ?>"
                                                        class="iface-select"
                                                        required
                                                    >
                                                        <?php for ($j = 1; $j <= $switchesNumber; $j++): ?>
                                                            <?php $isSelected = ($formSubmitted && $ifSavedVal !== null && $ifSavedVal == $j) ? 'selected' : ''; ?>
                                                            <option value="<?= $j ?>" <?= $isSelected ?>><?= $j ?></option>
                                                        <?php endfor; ?>
                                                    </select>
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
                        <?php if (file_exists($servicesFile)): ?>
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
                        <h2>Interfaces Loaded</h2>
                        <span class="section-count"><?= $validForm ? 'Valid' : 'Check Fields' ?></span>
                    </div>
                    <div class="notice">
                        <p class="help-note">
                            To update its values, fill the form and submit it again.
                        </p>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/setupnetworks.php?laboratory=<?= h($encodedLabParam) ?>">Previous (Edit Networks)</a>
            <span>|</span>
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
            <span>|</span>
            <?php if ($queryStringSet && $validForm): ?>
                <a href="/applets/FancyUI/setupservices.php<?= h($queryString) ?>">Next (Setup Services)</a>
            <?php elseif (!$validForm): ?>
                <span class="footer-disabled" title="One or more fields are not valid">Next (Setup Services)</span>
            <?php else: ?>
                <span class="footer-disabled" title="Submit services first">Next (Setup Services)</span>
            <?php endif; ?>
        </nav>
    </div>
</body>
</html>
