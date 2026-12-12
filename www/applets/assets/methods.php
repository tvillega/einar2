<?php
declare(strict_types=1);

/**
 * Resolve einard Unix socket path from webui.json in document root,
 * with environment and default fallbacks.
 */
function applet_einard_socket(): string
{
    $candidates = array();

    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $candidates[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/webui.json';
    }

    // Fallback when DOCUMENT_ROOT is unset (e.g. CLI) or applets/ sits inside www/
    $candidates[] = dirname(dirname(__DIR__)) . '/webui.json';

    foreach ($candidates as $configPath) {
        if (!is_file($configPath)) {
            continue;
        }

        $raw = file_get_contents($configPath);
        if (!is_string($raw)) {
            continue;
        }

        $decoded = json_decode($raw, true);
        if (
            is_array($decoded)
            && json_last_error() === JSON_ERROR_NONE
            && !empty($decoded['einard']['socket'])
            && is_string($decoded['einard']['socket'])
        ) {
            return $decoded['einard']['socket'];
        }
    }

    $envSock = getenv('EINARD_SOCKET');
    if (is_string($envSock) && $envSock !== '') {
        return $envSock;
    }

    return '/var/run/einard.sock';
}

/**
 * Send a single-line instruction to einard over its Unix socket via socat.
 *
 * @return array<string, mixed>
 */
function applet_einard_send(string $instruction): array
{
    $socketPath = applet_einard_socket();

    // Strip newlines so a single protocol line is always sent
    $cleanInstruction = str_replace(array("\r", "\n"), ' ', trim($instruction));
    if ($cleanInstruction === '') {
        return array('ok' => false, 'raw' => '', 'error' => 'Empty instruction');
    }

    if (!file_exists($socketPath)) {
        return array(
            'ok' => false,
            'raw' => '',
            'error' => "einard socket not found: {$socketPath}",
        );
    }

    $cmd = 'printf "%s\\n" ' . escapeshellarg($cleanInstruction)
    . ' | socat - UNIX-CONNECT:' . escapeshellarg($socketPath) . ' 2>&1';

    $output = shell_exec($cmd);
    if (!is_string($output)) {
        return array(
            'ok' => false,
            'raw' => '',
            'error' => 'Failed to execute socat command',
        );
    }

    $trimmed = trim($output);
    $needle = 'DONE';
    $needleLen = strlen($needle);
    $ok = ($trimmed === $needle)
    || (strlen($trimmed) >= $needleLen && substr_compare($trimmed, $needle, -$needleLen) === 0);

    return array(
        'ok' => $ok,
        'raw' => $trimmed,
        'error' => $ok ? null : ($trimmed !== '' ? $trimmed : 'No response from einard'),
    );
}

/**
 * Trigger `launch applet <slug> <index>` via parser_launch -> parser_applet.
 *
 * @return array<string, mixed>
 */
function applet_launch_via_einard(string $slug, string $index): array
{
    $safeSlug = preg_replace('/[^A-Za-z0-9_.-]/', '', $slug);
    $safeSlug = is_string($safeSlug) ? $safeSlug : '';
    $safeIndex = trim(str_replace(array("\r", "\n", ' '), '', $index));

    if ($safeSlug === '' || $safeIndex === '') {
        return array('ok' => false, 'reply' => '', 'error' => 'Invalid applet slug or index');
    }

    $instruction = "launch applet {$safeSlug} {$safeIndex}";
    $res = applet_einard_send($instruction);

    return array(
        'ok' => $res['ok'],
        'reply' => $res['raw'],
        'error' => $res['error'],
    );
}

/**
 * Example query using the exact exec pattern from the ticket.
 */
function applet_list_labs_json(): ?string
{
    $socketPath = applet_einard_socket();
    $command = 'echo exec einar2 labs list --json all | socat - UNIX-CONNECT:' . escapeshellarg($socketPath);
    $response = shell_exec($command);
    return is_string($response) ? $response : null;
}

/**
 * Resolve the applets config directory:
 * Primary: /root/Desktop/config/applets
 * Fallback: <docroot>/config/applets or <parent_of_applets>/config/applets
 */
function applet_resolve_config_dir(): string
{
    $candidates = array('/root/Desktop/configs/applets');

    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $candidates[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/configs/applets';
    }

    $candidates[] = dirname(dirname(__DIR__)) . '/configs/applets';

    foreach ($candidates as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }

    return $candidates[0];
}

/**
 * Resolve a safe path inside an applet directory (blocks ../ traversal).
 */
function applet_safe_file_path(string $baseDir, string $relativeFile): ?string
{
    $cleanRel = ltrim(str_replace('\\', '/', $relativeFile), '/');
    if ($cleanRel === '') {
        return null;
    }

    $realBase = realpath($baseDir);
    $realTarget = realpath($baseDir . DIRECTORY_SEPARATOR . $cleanRel);

    if ($realBase === false || $realTarget === false) {
        return null;
    }

    $prefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($realTarget . DIRECTORY_SEPARATOR, $prefix) !== 0 && $realTarget !== $realBase) {
        return null;
    }

    return is_file($realTarget) ? $realTarget : null;
}

/**
 * Stream an asset or WebUI file from a valid applet directory.
 */
function applet_stream_asset(string $slug, string $relativeFile): void
{
    $appletsRoot = applet_resolve_config_dir();
    $cleanSlug = basename($slug);
    $appletDir = $appletsRoot . DIRECTORY_SEPARATOR . $cleanSlug;
    $filePath = applet_safe_file_path($appletDir, $relativeFile);

    if ($filePath === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Asset not found';
        return;
    }

    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeMap = array(
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
        'html' => 'text/html; charset=utf-8',
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
    );

    header('Content-Type: ' . (isset($mimeMap[$ext]) ? $mimeMap[$ext] : 'application/octet-stream'));
    header('Content-Length: ' . (string)filesize($filePath));
    readfile($filePath);
}

/**
 * Scan config/applets for subdirectories and validate each applet.json.
 *
 * @return array<string, mixed>
 */
function applet_discover_all(): array
{
    $appletsDir = applet_resolve_config_dir();
    $valid = array();
    $invalid = array();
    $rootError = null;

    if (!is_dir($appletsDir)) {
        $rootError = "Applets directory not found at: {$appletsDir}";
        return array(
            'dir' => $appletsDir,
            'rootError' => $rootError,
            'valid' => $valid,
            'invalid' => $invalid,
        );
    }

    $items = scandir($appletsDir);
    if ($items === false) {
        $rootError = "Failed to read applets directory: {$appletsDir}";
        return array(
            'dir' => $appletsDir,
            'rootError' => $rootError,
            'valid' => $valid,
            'invalid' => $invalid,
        );
    }

    foreach ($items as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $entryPath = $appletsDir . DIRECTORY_SEPARATOR . $entry;
        if (!is_dir($entryPath)) {
            continue;
        }

        $manifestPath = $entryPath . DIRECTORY_SEPARATOR . 'applet.json';
        if (!is_file($manifestPath)) {
            $invalid[] = array(
                'slug' => $entry,
                'reason' => 'Missing applet.json',
            );
            continue;
        }

        $rawJson = file_get_contents($manifestPath);
        $data = is_string($rawJson) ? json_decode($rawJson, true) : null;

        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            $invalid[] = array(
                'slug' => $entry,
                'reason' => 'Malformed JSON in applet.json',
            );
            continue;
        }

        $required = array('name', 'type', 'index', 'icon');
        $missing = array();
        foreach ($required as $field) {
            if (!isset($data[$field]) || !is_string($data[$field]) || trim($data[$field]) === '') {
                $missing[] = $field;
            }
        }

        if (!empty($missing)) {
            $invalid[] = array(
                'slug' => $entry,
                'reason' => 'Missing or invalid fields: ' . implode(', ', $missing),
            );
            continue;
        }

        $typeLower = strtolower(trim($data['type']));
        $iconReal = applet_safe_file_path($entryPath, $data['icon']);
        $indexReal = applet_safe_file_path($entryPath, $data['index']);

        if ($typeLower === 'webui' && $indexReal === null) {
            $invalid[] = array(
                'slug' => $entry,
                'reason' => "WebUI entry point not found: {$data['index']}",
            );
            continue;
        }

        $valid[] = array(
            'slug'     => $entry,
            'name'     => trim($data['name']),
                         'type'     => $typeLower,
                         'index'    => trim($data['index']),
                         'icon'     => trim($data['icon']),
                         'has_icon' => $iconReal !== null,
                         'summary'  => (isset($data['summary']) && is_string($data['summary']) && trim($data['summary']) !== '')
                         ? trim($data['summary'])
                         : "Custom Einar2 applet in config/applets/{$entry}/.",
                         'author'   => (isset($data['author']) && is_string($data['author']) && trim($data['author']) !== '')
                         ? trim($data['author'])
                         : 'local-user',
                         'version'  => (isset($data['version']) && is_string($data['version']) && trim($data['version']) !== '')
                         ? trim($data['version'])
                         : 'latest',
                         'pulls'    => (isset($data['pulls']) && is_string($data['pulls'])) ? $data['pulls'] : '12.4K',
                         'stars'    => (isset($data['stars']) && is_string($data['stars'])) ? $data['stars'] : '84',
                         'updated'  => (isset($data['updated']) && is_string($data['updated'])) ? $data['updated'] : 'Config backed up',
        );
    }

    usort($valid, function (array $a, array $b): int {
        return strnatcasecmp($a['name'], $b['name']);
    });

    return array(
        'dir' => $appletsDir,
        'rootError' => null,
        'valid' => $valid,
        'invalid' => $invalid,
    );
}

function applet_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
