<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$dataFile  = __DIR__ . '/projects.json';
$backupDir = __DIR__ . '/backups/';

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function atomicWrite($file, $content) {
    $tmp = $file . '.tmp.' . uniqid('', true);
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
    return @rename($tmp, $file);
}

function rotateBackups($file, $backupDir, $keep = 20) {
    if (!is_file($file)) return;
    if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
    @copy($file, $backupDir . 'projects_' . date('Ymd_His') . '.json');
    $files = glob($backupDir . 'projects_*.json') ?: [];
    if (count($files) > $keep) {
        sort($files);
        foreach (array_slice($files, 0, count($files) - $keep) as $f) @unlink($f);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!is_file($dataFile)) jsonResponse(['success' => true, 'projects' => [], 'meta' => ['empty' => true]]);
    $raw = @file_get_contents($dataFile);
    $projects = json_decode($raw, true);
    if (!is_array($projects)) $projects = [];
    jsonResponse([
        'success' => true,
        'projects' => $projects,
        'meta' => [
            'count'    => count($projects),
            'modified' => date('c', filemtime($dataFile) ?: time()),
            'size'     => filesize($dataFile) ?: 0,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    if (strlen($rawInput) > 5 * 1024 * 1024) jsonResponse(['success' => false, 'error' => 'payload_too_large'], 413);
    $input = json_decode($rawInput, true);
    if (!is_array($input) || !isset($input['projects'])) jsonResponse(['success' => false, 'error' => 'no_projects'], 400);
    $projects = $input['projects'];
    if (!is_array($projects)) jsonResponse(['success' => false, 'error' => 'invalid_projects'], 400);

    if (!empty($input['merge']) && is_file($dataFile)) {
        $existing = json_decode(@file_get_contents($dataFile), true);
        if (is_array($existing)) $projects = array_merge($existing, $projects);
    }

    rotateBackups($dataFile, $backupDir, 20);
    $json = json_encode($projects, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (atomicWrite($dataFile, $json) === false) jsonResponse(['success' => false, 'error' => 'write_failed'], 500);
    jsonResponse(['success' => true, 'saved' => count($projects), 'at' => date('c')]);
}

jsonResponse(['success' => false, 'error' => 'method_not_allowed'], 405);