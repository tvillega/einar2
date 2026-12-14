<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

require $docRoot . '/createcomposefileAux.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$settingsFile = $docRoot . '/webui.json';
if (!file_exists($settingsFile)) {
    die("File webui.json missing at document root");
}
$settingsRaw  = file_get_contents($settingsFile);
$settingsData = json_decode($settingsRaw, true) ?: [];

$formSubmitted = false;

$rawLabParam       = $_GET['laboratory'] ?? '';
$labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', (string)$rawLabParam);
$labPath           = $docRoot . '/labs/' . $labNameNormalized;
$labDataFile       = $labPath . '/lab.json';

if ($labNameNormalized === '' || !file_exists($labDataFile)) {
    die("Error: Laboratory has not been created or initialized.");
}

$labData = json_decode(file_get_contents($labDataFile), true);
if (!is_array($labData)) {
    die("Error: Invalid laboratory configuration.");
}

$networksPath = $labPath . '/networks.json';
$servicesPath = $labPath . '/services.json';

if (file_exists($networksPath)) {
    $networks = json_decode(file_get_contents($networksPath), true);
} else {
    die("Error: Laboratory networks have not been created or initialized.");
}

if (file_exists($servicesPath)) {
    $services = json_decode(file_get_contents($servicesPath), true);
} else {
    die("Error: Laboratory services have not been created or initialized.");
}

$outputComposeServicesFile = $labPath . '/docker-compose.yml';
$outputComposeNetworksFile = $labPath . '/docker-compose-networks.yml';
$outputJsonFile            = $labPath . '/docker-compose.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $archetypeDir = $docRoot . '/archetypes';

    $archetypeComposeNetworksPath = $archetypeDir . '/compose-networks.yml';
    $archetypeComposeServicesPath = $archetypeDir . '/compose-services.yml';
    $archetypeJoinNetworkPath     = $archetypeDir . '/join-network.yml';
    $archetypeNetworkBridgePath   = $archetypeDir . '/network-bridge.yml';

    $archetypeComposeNetworksString = stripComments(file_get_contents($archetypeComposeNetworksPath));
    $archetypeComposeServicesString = stripComments(file_get_contents($archetypeComposeServicesPath));
    $archetypeJoinNetworkString     = stripComments(file_get_contents($archetypeJoinNetworkPath));
    $archetypeNetworkBridgeString   = stripComments(file_get_contents($archetypeNetworkBridgePath));

    $archetypeComposeServicesString = str_replace(
        '{{ LabName }}',
        (string)($labData['lab_name'] ?? ''),
        $archetypeComposeServicesString
    );

    file_put_contents($outputComposeServicesFile, $archetypeComposeServicesString);
    file_put_contents($outputComposeNetworksFile, $archetypeComposeNetworksString);

    serviceBlockAppender(
        is_array($networks) ? $networks : [],
        is_array($services) ? $services : [],
        $settingsData,
        $archetypeJoinNetworkString,
        $outputComposeServicesFile
    );

    networkBlockAppender(
        is_array($networks) ? $networks : [],
        $archetypeNetworkBridgeString,
        $outputComposeNetworksFile
    );

    header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized) . "&submitted");
    exit;
} elseif (isset($_GET['submitted'])) {
    $formSubmitted = true;
}

$encodedLabParam = urlencode($labNameNormalized);
$labDataName     = (string)($labData['lab_name'] ?? $labNameNormalized);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Docker Compose — Einar 2.0 FancyUI</title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/createcomposefile.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1>Docker Compose — <?= h($labDataName) ?></h1>
                <p>Generate Compose service and network files from your saved lab configuration</p>
            </div>
            <div class="path-pill">applets/FancyUI/createcomposefile.php</div>
        </header>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Generate Docker Compose File</h2>
                    <span class="section-count">Compose</span>
                </div>

                <form action="<?= h($_SERVER["PHP_SELF"]) ?>?laboratory=<?= h($encodedLabParam) ?>" method="post" class="compose-panel">
                    <div class="step-badge">Generate</div>
                    <p class="help-note">
                        Build <code>docker-compose.yml</code> and <code>docker-compose-networks.yml</code> in <code><?= h($labPath) ?></code>.
                    </p>

                    <div class="actions-bar">
                        <button type="submit" class="action-btn primary">Submit</button>
                    </div>
                </form>
            </section>

            <?php if ($formSubmitted): ?>
                <section class="section-group">
                    <div class="section-header">
                        <h2>Generated Files</h2>
                        <span class="section-count">Saved</span>
                    </div>

                    <div class="notice">
                        <p class="help-note">
                            Files have been saved on directory <code><?= h($labPath) ?></code>.
                        </p>
                    </div>

                    <div class="output-stack">
                        <div class="output-card">
                            <div class="output-card-header">
                                <h3 class="output-filename">docker-compose.yml</h3>
                            </div>
                            <pre class="compose-pre"><?= h(trim((string)@file_get_contents($outputComposeServicesFile))) ?></pre>
                        </div>

                        <div class="output-card">
                            <div class="output-card-header">
                                <h3 class="output-filename">docker-compose-networks.yml</h3>
                            </div>
                            <pre class="compose-pre"><?= h(trim((string)@file_get_contents($outputComposeNetworksFile))) ?></pre>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/setupservices.php?laboratory=<?= h($encodedLabParam) ?>">Previous (Edit Services)</a>
            <span>|</span>
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
            <span>|</span>
            <a href="/applets/FancyUI/managelabs.php">Go to lab manager</a>
        </nav>
    </div>
</body>
</html>
