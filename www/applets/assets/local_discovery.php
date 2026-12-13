<?php

declare(strict_types=1);

/**
 * @param string[] $ignoredDirs
 * @return array{items: array<int, array<string, mixed>>, errors: string[]}
 */
function discoverAppletConfigs(string $baseDir, string $webBaseUrl, array $ignoredDirs = []): array
{
    $items = [];
    $errors = [];

    if (!is_dir($baseDir)) {
        return [
            'items' => [],
            'errors' => ["Applets directory not found: {$baseDir}"],
        ];
    }

    $entries = scandir($baseDir);
    if ($entries === false) {
        return [
            'items' => [],
            'errors' => ["Unable to read applets directory: {$baseDir}"],
        ];
    }

    sort($entries, SORT_NATURAL | SORT_FLAG_CASE);

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $subdir = $baseDir . '/' . $entry;
        if (!is_dir($subdir) || in_array($subdir, $ignoredDirs, true)) {
            continue;
        }

        $jsonPath = $subdir . '/applet.json';
        if (!is_file($jsonPath)) {
            $errors[] = "Subdirectory \"{$entry}\": missing applet.json.";
            continue;
        }

        $rawJson = file_get_contents($jsonPath);
        if ($rawJson === false) {
            $errors[] = "Subdirectory \"{$entry}\": unable to read applet.json.";
            continue;
        }

        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $errors[] = "Subdirectory \"{$entry}\": invalid JSON in applet.json ({$e->getMessage()}).";
            continue;
        }

        if (!is_array($decoded)) {
            $errors[] = "Subdirectory \"{$entry}\": applet.json root must be a JSON object.";
            continue;
        }

        $decoded['_dir'] = $entry;
        $decoded['_base_url'] = rtrim($webBaseUrl, '/') . '/' . rawurlencode($entry);
        $items[] = $decoded;
    }

    return ['items' => $items, 'errors' => $errors];
}

/**
 * @param array<string, string> $appletDirs Map of filesystem dir => web base path
 * @param string[] $ignoredDirs
 * @return array{items: array<int, array<string, mixed>>, errors: string[]}
 */
function collectAppletConfigs(array $appletDirs, array $ignoredDirs = []): array
{
    $allItems = [];
    $allErrors = [];

    foreach ($appletDirs as $dir => $webBaseUrl) {
        if (!is_dir($dir)) {
            continue;
        }

        $discovered = discoverAppletConfigs($dir, $webBaseUrl, $ignoredDirs);

        if ($discovered['items'] !== []) {
            array_push($allItems, ...$discovered['items']);
        }

        if ($discovered['errors'] !== []) {
            array_push($allErrors, ...$discovered['errors']);
        }
    }

    return ['items' => $allItems, 'errors' => $allErrors];
}

function validateApplets(array $items, array $discoveryErrors = []): array
{
    $valid = [];
    $invalid = $discoveryErrors;

    foreach ($items as $idx => $item) {
        if (!is_array($item)) {
            $invalid[] = sprintf('Entry #%d: expected object.', $idx + 1);
            continue;
        }

        $name      = trim((string) ($item['name']     ?? ''));
        $summary   = trim((string) ($item['summary']  ?? ''));
        $type      = trim((string) ($item['type']     ?? ''));
        $author    = trim((string) ($item['author']   ?? ''));
        $initials  = trim((string) ($item['initials'] ?? ''));
        $indexFile = trim((string) ($item['index']    ?? ''));
        $icon      = trim((string) ($item['icon']     ?? ''));
        $version   = trim((string) ($item['version']  ?? ''));
        $dir       = trim((string) ($item['_dir']     ?? ''));

        if ($name === '' || $summary === '') {
            $label = $name !== '' ? $name : ($dir !== '' ? $dir : 'missing-name');
            $invalid[] = sprintf('Entry #%d (%s): missing required fields (name or summary).', $idx + 1, $label);
            continue;
        }

        if ($type === '') {
            $type = 'official';
        }

        if ($author === '') {
            $author = 'einar2';
        }

        $indexFile = $indexFile !== '' ? $indexFile : 'index.html';
        $slug = $dir . '/' . $indexFile;

        $initials = strtoupper($initials);
        if ($initials === '') {
            $words = preg_split('/\s+/', $name) ?: [];
            if (count($words) >= 2) {
                $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
            } else {
                $initials = strtoupper(substr($name, 0, 2));
            }
        }

        $baseUrl = rtrim(trim((string) ($item['_base_url'] ?? '')), '/');
        if ($baseUrl === '' && $dir !== '') {
            $baseUrl = '/applets/' . rawurlencode($dir);
        }

        $url = trim((string) ($item['url'] ?? ''));
        if ($url === '') {
            $url = $baseUrl !== '' ? $baseUrl . '/' . ltrim($indexFile, '/') : '#';
        }

        $valid[] = [
            'name' => $name,
            'author' => $author,
            'namespace' => $author,
            'slug' => $slug,
            'type' => $type,
            'index' => $indexFile,
            'icon' => $icon,
            'initials' => $initials,
            'summary' => $summary,
            'version' => $version,
            'url' => $url,
            'base_url' => $baseUrl,
            'dir' => $dir,
        ];
    }

    return ['valid' => $valid, 'invalid' => $invalid];
}

$appletDirs = [
    $_SERVER['DOCUMENT_ROOT'] . '/applets' => '/applets',
    $_SERVER['DOCUMENT_ROOT'] . '/configs/applets' => '/configs/applets',
];

$appletsIgnoredDirs = [
    $_SERVER['DOCUMENT_ROOT'] . '/applets/assets',
];

$collected = collectAppletConfigs($appletDirs, $appletsIgnoredDirs);
$catalog = validateApplets($collected['items'], $collected['errors']);
$validApplets = $catalog['valid'];
$invalidEntries = $catalog['invalid'];
