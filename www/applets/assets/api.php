<?php
declare(strict_types=1);

require_once __DIR__ . '/methods.php';

/**
 * Execute an `exec einar2 ...` command over the einard Unix socket via socat
 * and parse a JSON payload when present.
 *
 * @return array<string, mixed>
 */
function applet_api_exec_einar2(string $subcommand): array
{
    $socketPath = applet_einard_socket();
    $cleanSub = str_replace(array("\r", "\n"), ' ', trim($subcommand));

    if ($cleanSub === '') {
        return array(
            'ok' => false,
            'error' => 'Empty einar2 subcommand',
            'socket' => $socketPath,
        );
    }

    if (!file_exists($socketPath)) {
        return array(
            'ok' => false,
            'error' => "einard socket not found: {$socketPath}",
            'socket' => $socketPath,
        );
    }

    $cmd = 'printf "exec einar2 %s\\n" ' . escapeshellarg($cleanSub)
    . ' | socat - UNIX-CONNECT:' . escapeshellarg($socketPath) . ' 2>&1';

    $raw = shell_exec($cmd);
    if (!is_string($raw) || trim($raw) === '') {
        return array(
            'ok' => false,
            'error' => 'Empty response from einard socket',
            'socket' => $socketPath,
        );
    }

    $trimmed = trim($raw);
    $decoded = json_decode($trimmed, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return array(
            'ok' => true,
            'data' => $decoded,
            'raw' => $trimmed,
        );
    }

    $firstBrace = strpos($trimmed, '{');
    $firstBracket = strpos($trimmed, '[');
    $startPos = false;

    if ($firstBrace !== false && $firstBracket !== false) {
        $startPos = min($firstBrace, $firstBracket);
    } elseif ($firstBrace !== false) {
        $startPos = $firstBrace;
    } elseif ($firstBracket !== false) {
        $startPos = $firstBracket;
    }

    if ($startPos !== false) {
        $candidate = substr($trimmed, $startPos);
        $decodedCandidate = json_decode($candidate, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return array(
                'ok' => true,
                'data' => $decodedCandidate,
                'raw' => $candidate,
            );
        }
    }

    return array(
        'ok' => false,
        'error' => 'Non-JSON response from einard',
        'socket' => $socketPath,
        'raw' => $trimmed,
    );
}

/**
 * Execute a non-JSON `exec einar2 labs <start|stop> <lab>` command over the socket.
 *
 * @return array<string, mixed>
 */
function applet_api_lab_lifecycle(string $verb, string $labName): array
{
    $allowedVerbs = array('start', 'stop');
    if (!in_array($verb, $allowedVerbs, true)) {
        return array('ok' => false, 'error' => 'Unsupported lifecycle verb');
    }

    $safeLab = preg_replace('/[^A-Za-z0-9_-]/', '', $labName);
    $safeLab = is_string($safeLab) ? $safeLab : '';
    if ($safeLab === '') {
        return array('ok' => false, 'error' => 'Missing or invalid lab name');
    }

    $socketPath = applet_einard_socket();
    if (!file_exists($socketPath)) {
        return array(
            'ok' => false,
            'error' => "einard socket not found: {$socketPath}",
            'socket' => $socketPath,
        );
    }

    $cmd = 'printf "exec einar2 labs %s %s\\n" '
    . escapeshellarg($verb) . ' ' . escapeshellarg($safeLab)
    . ' | socat - UNIX-CONNECT:' . escapeshellarg($socketPath) . ' 2>&1';

    $raw = shell_exec($cmd);
    if (!is_string($raw)) {
        return array(
            'ok' => false,
            'error' => 'Failed to run socat command',
            'socket' => $socketPath,
        );
    }

    $trimmed = trim($raw);
    $looksFailed = (
        preg_match('/(^|\n)\s*(err:|FAILED|ERROR|usage:)/i', $trimmed) === 1
        || stripos($trimmed, 'no such file or directory') !== false
    );

    if ($looksFailed) {
        return array(
            'ok' => false,
            'lab' => $safeLab,
            'action' => $verb,
            'error' => $trimmed !== '' ? $trimmed : "Failed to {$verb} lab '{$safeLab}'",
            'raw' => $trimmed,
        );
    }

    return array(
        'ok' => true,
        'lab' => $safeLab,
        'action' => $verb,
        'output' => $trimmed !== '' ? $trimmed : "Lab '{$safeLab}' {$verb} command sent.",
        'raw' => $trimmed,
    );
}

/**
 * Execute `exec einar2 labs open container <container-name>` over the einard socket.
 *
 * @return array<string, mixed>
 */
function applet_api_open_container(string $containerName): array
{
    $cleanName = ltrim(trim($containerName), '/');
    $safeContainer = preg_replace('/[^A-Za-z0-9_.-]/', '', $cleanName);
    $safeContainer = is_string($safeContainer) ? $safeContainer : '';

    if ($safeContainer === '') {
        return array('ok' => false, 'error' => 'Missing or invalid container name');
    }

    $socketPath = applet_einard_socket();
    if (!file_exists($socketPath)) {
        return array(
            'ok' => false,
            'error' => "einard socket not found: {$socketPath}",
            'socket' => $socketPath,
        );
    }

    $cmd = 'printf "exec einar2 labs open container %s\\n" '
    . escapeshellarg($safeContainer)
    . ' | socat - UNIX-CONNECT:' . escapeshellarg($socketPath) . ' 2>&1';

    $raw = shell_exec($cmd);
    if (!is_string($raw)) {
        return array(
            'ok' => false,
            'error' => 'Failed to run socat command',
            'socket' => $socketPath,
        );
    }

    $trimmed = trim($raw);
    $looksFailed = (
        preg_match('/(^|\n)\s*(err:|FAILED|ERROR|usage:)/i', $trimmed) === 1
        || stripos($trimmed, 'no such container') !== false
    );

    if ($looksFailed) {
        return array(
            'ok' => false,
            'container' => $safeContainer,
            'action' => 'open_container',
            'error' => $trimmed !== '' ? $trimmed : "Failed to open container '{$safeContainer}'",
            'raw' => $trimmed,
        );
    }

    return array(
        'ok' => true,
        'container' => $safeContainer,
        'action' => 'open_container',
        'output' => $trimmed !== '' ? $trimmed : "Opened terminal for container '{$safeContainer}'.",
        'raw' => $trimmed,
    );
}

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    header('Content-Type: application/json; charset=utf-8');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = '';

    if ($method === 'POST') {
        $action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : '';
    } else {
        $action = is_string($_GET['action'] ?? null) ? trim($_GET['action']) : 'labs_list';
    }

    if ($action === 'labs_list') {
        $res = applet_api_exec_einar2('labs list --json all');
        if (!$res['ok']) {
            http_response_code(502);
        }
        echo json_encode($res);
        exit;
    }

    if ($action === 'lab_list') {
        $labName = is_string($_GET['lab'] ?? ($_POST['lab'] ?? null))
        ? trim((string)($_GET['lab'] ?? $_POST['lab']))
        : '';
        $safeLab = preg_replace('/[^A-Za-z0-9_-]/', '', $labName);
        $safeLab = is_string($safeLab) ? $safeLab : '';

        if ($safeLab === '') {
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Missing or invalid lab name'));
            exit;
        }

        $res = applet_api_exec_einar2('labs list --json ' . escapeshellarg($safeLab));
        if (!$res['ok']) {
            http_response_code(502);
        }
        echo json_encode($res);
        exit;
    }

    if (($action === 'start_lab' || $action === 'stop_lab') && $method === 'POST') {
        $verb = $action === 'start_lab' ? 'start' : 'stop';
        $labName = is_string($_POST['lab'] ?? null) ? trim($_POST['lab']) : '';
        $res = applet_api_lab_lifecycle($verb, $labName);
        if (!$res['ok']) {
            http_response_code(502);
        }
        echo json_encode($res);
        exit;
    }

    if ($action === 'open_container' && $method === 'POST') {
        $containerName = is_string($_POST['container'] ?? null) ? trim($_POST['container']) : '';
        $res = applet_api_open_container($containerName);
        if (!$res['ok']) {
            http_response_code(502);
        }
        echo json_encode($res);
        exit;
    }

    if ($action === 'launch_applet' && $method === 'POST') {
        $slug = is_string($_POST['slug'] ?? null) ? trim($_POST['slug']) : '';
        $index = is_string($_POST['index'] ?? null) ? trim($_POST['index']) : '';
        $res = applet_launch_via_einard($slug, $index);
        if (!$res['ok']) {
            http_response_code(502);
        }
        echo json_encode($res);
        exit;
    }

    http_response_code(400);
    echo json_encode(array(
        'ok' => false,
        'error' => 'Unsupported action',
        'action' => $action,
    ));
}
