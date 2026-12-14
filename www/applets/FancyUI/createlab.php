<?php

$docRoot = !empty($_SERVER['DOCUMENT_ROOT'])
    ? rtrim($_SERVER['DOCUMENT_ROOT'], '/')
    : dirname(__DIR__, 2);

require $docRoot . '/createcomposefileAux.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fancyGetFilesByPattern(string $pattern): array
{
    $files = glob($pattern);

    if ($files === false) {
        return [];
    }

    return array_values(array_filter(
        $files,
        static fn(string $path): bool => is_file($path)
    ));
}

function fancyGetPathsForBase(
    string $basePath,
    string $filePattern,
    string $prefix,
    string $suffix
): array {
    $normalizedBase = rtrim($basePath, '/');
    $fullPrefix     = $normalizedBase . '/' . $prefix;
    $paths          = [];

    $pattern = $normalizedBase . '/' . ltrim($filePattern, '/');
    foreach (fancyGetFilesByPattern($pattern) as $filePath) {
        $machine = substr(
            $filePath,
            strlen($fullPrefix),
            -strlen($suffix)
        );
        $paths[$machine] = $filePath;
    }

    return $paths;
}

function fancyGetServiceArchetypePaths(string $docRoot): array
{
    $root  = rtrim($docRoot, '/');
    $paths = fancyGetPathsForBase($root . '/archetypes', 'service-*.yml', 'service-', '.yml');

    if (is_dir($root . '/config/archetypes')) {
        $paths = array_merge(
            $paths,
            fancyGetPathsForBase($root . '/config/archetypes', 'service-*.yml', 'service-', '.yml')
        );
    }

    return $paths;
}

function fancyGetServiceIniPaths(string $docRoot): array
{
    $root  = rtrim($docRoot, '/');
    $paths = fancyGetPathsForBase($root . '/machines', '*.ini', '', '.ini');

    if (is_dir($root . '/config/machines')) {
        $paths = array_merge(
            $paths,
            fancyGetPathsForBase($root . '/config/machines', '*.ini', '', '.ini')
        );
    }

    return $paths;
}

$labDataExists  = false;
$queryStringSet = false;
$queryString    = '';
$labData        = [];
$machines       = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $labName           = $_POST['lab_name'] ?? '';
    $labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', $labName);
    $labDir            = $docRoot . '/labs/' . $labNameNormalized;

    if (!is_dir($labDir)) {
        mkdir($labDir, 0755, true);
    }

    $switches = isset($_POST['switches']) ? (int)$_POST['switches'] : 0;
    $machines = isset($_POST['machines']) && is_array($_POST['machines']) ? $_POST['machines'] : [];

    if ($switches === 0) {
        $switches = 1;
    }

    $data = [
        'lab_name'       => $labName,
        'lab_normalized' => $labNameNormalized,
        'lab_dir'        => $labDir,
        'switches'       => $switches,
        'machines'       => $machines,
    ];

    file_put_contents($labDir . '/lab.json', json_encode($data, JSON_PRETTY_PRINT));

    header("Location: " . $_SERVER['PHP_SELF'] . "?laboratory=" . urlencode($labNameNormalized));
    exit;
} elseif (isset($_GET['laboratory'])) {
    $labNameNormalized = preg_replace('/[^a-zA-Z0-9-]/', '_', $_GET['laboratory']);
    $jsonPath          = $docRoot . '/labs/' . $labNameNormalized . '/lab.json';

    if (file_exists($jsonPath)) {
        $decoded = json_decode(file_get_contents($jsonPath), true);
        if (is_array($decoded)) {
            $labDataExists  = true;
            $labData        = $decoded;
            $queryStringSet = true;
            $queryString    = '?laboratory=' . urlencode($labNameNormalized);
        }
    }
}

$archetypePaths = fancyGetServiceArchetypePaths($docRoot);
unset($archetypePaths['custom']);
$iniPaths = fancyGetServiceIniPaths($docRoot);
$paths    = array_merge($archetypePaths, $iniPaths);
$machines = array_keys($paths);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $queryStringSet ? 'Editing Lab — Einar 2.0 FancyUI' : 'Create a New Lab — Einar 2.0 FancyUI' ?></title>
    <link rel="stylesheet" href="/applets/FancyUI/assets/main.css">
    <link rel="stylesheet" href="/applets/FancyUI/assets/createlab.css">
</head>
<body>
    <div class="container">
        <header class="topbar">
            <div>
                <h1><?= $queryStringSet ? 'Editing lab ' . h((string)($labData['lab_name'] ?? '')) : 'Create a new lab' ?></h1>
                <p>Configure switches and machine counts for your lab definition</p>
            </div>
            <div class="path-pill">applets/FancyUI/createlab.php</div>
        </header>

        <main class="sections-stack">
            <section class="section-group">
                <div class="section-header">
                    <h2>Lab Configuration</h2>
                    <span class="section-count">Step 1 of 4</span>
                </div>

                <form action="<?= h($_SERVER["PHP_SELF"]) ?>" method="post" class="lab-panel">
                    <div class="step-badge">Step 1 of 4</div>
                    <p class="help-note">
                        Note that you need a switch to connect two devices. Think of it as if you have no crossover cables and surplus of switches.
                    </p>

                    <div id="form-items" class="form-grid">
                        <div class="form-row">
                            <div class="form-label-col">
                                <label for="lab_name">Lab name:</label>
                            </div>
                            <div class="form-input-col">
                                <input
                                    type="text"
                                    id="lab_name"
                                    name="lab_name"
                                    class="lab-input"
                                    value="<?= $labDataExists ? h((string)($labData['lab_name'] ?? '')) : '' ?>"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-label-col">
                                <label for="switches">Number of switches:</label>
                            </div>
                            <div class="form-input-col">
                                <input
                                    type="number"
                                    min="0"
                                    id="switches"
                                    name="switches"
                                    class="lab-input"
                                    value="<?= $labDataExists ? h((string)($labData['switches'] ?? '')) : '' ?>"
                                    required
                                >
                            </div>
                        </div>

                        <?php if (!empty($labData['machines']) && is_array($labData['machines'])): ?>
                            <?php foreach ($labData['machines'] as $name => $num): ?>
                                <?php $safeName = h((string)$name); ?>
                                <div class="form-row">
                                    <div class="form-label-col">
                                        <label for="machine-<?= $safeName ?>">Number of <?= $safeName ?>'s:</label>
                                    </div>
                                    <div class="form-input-col">
                                        <input
                                            type="number"
                                            min="0"
                                            id="machine-<?= $safeName ?>"
                                            class="lab-input"
                                            name="machines[<?= $safeName ?>]"
                                            value="<?= h((string)$num) ?>"
                                            required
                                        >
                                        <button
                                            type="button"
                                            class="action-btn"
                                            onclick="removeMachineFormRow(this, '<?= $safeName ?>')"
                                        >Remove</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="controls-row">
                        <div class="machine-picker">
                            <button type="button" id="add-machine-btn" class="action-btn" onclick="addMachineFormRow()">Add machine type</button>
                            <select id="machine-type-select" class="lab-select">
                                <?php foreach ($machines as $machine): ?>
                                    <option value="<?= h((string)$machine) ?>"><?= h((string)$machine) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="action-btn primary">Submit</button>
                    </div>
                </form>
            </section>

            <?php if ($labDataExists): ?>
                <section id="results" class="section-group">
                    <div class="section-header">
                        <h2>Laboratory Loaded</h2>
                        <span class="section-count">Saved</span>
                    </div>

                    <div class="lab-panel">
                        <p class="help-note">
                            The following configuration has been saved. To update its values, fill the form and submit it again.
                        </p>

                        <table class="summary-table">
                            <tbody>
                                <tr>
                                    <th>Name:</th>
                                    <td><?= h((string)($labData['lab_name'] ?? '')) ?></td>
                                </tr>
                                <tr>
                                    <th>Directory:</th>
                                    <td><?= h((string)($labData['lab_dir'] ?? '')) ?></td>
                                </tr>
                                <tr>
                                    <th>Switches:</th>
                                    <td><?= h((string)($labData['switches'] ?? '')) ?></td>
                                </tr>
                                <?php if (!empty($labData['machines']) && is_array($labData['machines'])): ?>
                                    <?php foreach ($labData['machines'] as $name => $num): ?>
                                        <tr>
                                            <th><?= h((string)$name) ?>'s:</th>
                                            <td><?= h((string)$num) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <nav class="footer-nav">
            <a href="/applets/FancyUI/index.php">FancyUI Home</a>
            <span>|</span>
            <?php if ($queryStringSet): ?>
                <a href="/applets/FancyUI/setupnetworks.php<?= h($queryString) ?>">Next (Setup Interfaces)</a>
            <?php else: ?>
                <span class="footer-disabled" title="Submit a laboratory first">Next (Setup Interfaces)</span>
            <?php endif; ?>
        </nav>
    </div>

    <script src="/applets/FancyUI/assets/createlab.js"></script>
</body>
</html>
