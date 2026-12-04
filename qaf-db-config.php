<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$CONFIG_FILE = __DIR__ . '/qaf-db-config.json';

function jsonOut($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!is_file($CONFIG_FILE)) {
        jsonOut(['success' => true, 'config' => null, 'exists' => false]);
    }
    $raw = @file_get_contents($CONFIG_FILE);
    $cfg = json_decode($raw, true);
    if (!is_array($cfg)) {
        jsonOut(['success' => true, 'config' => null, 'exists' => false]);
    }
    $safe = $cfg;
    if (!empty($safe['password'])) $safe['password'] = '●●●●●●●●';
    jsonOut(['success' => true, 'config' => $safe, 'exists' => true]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input)) jsonOut(['success' => false, 'error' => 'invalid_json'], 400);

    $host = trim($input['host'] ?? '');
    $port = (int)($input['port'] ?? 3306);
    $user = trim($input['user'] ?? '');
    $pass = (string)($input['password'] ?? '');
    $name = trim($input['database'] ?? '');

    if ($host === '' || $user === '' || $name === '') {
        jsonOut(['success' => false, 'error' => 'missing_fields'], 400);
    }

    if ($pass === '●●●●●●●●' && is_file($CONFIG_FILE)) {
        $existing = json_decode(@file_get_contents($CONFIG_FILE), true);
        if (is_array($existing) && !empty($existing['password'])) {
            $pass = $existing['password'];
        }
    }

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5
        ]);
    } catch (Exception $e) {
        jsonOut(['success' => false, 'error' => 'connection_failed', 'message' => $e->getMessage()], 400);
    }

    $cfg = [
        'host' => $host, 'port' => $port, 'user' => $user,
        'password' => $pass, 'database' => $name,
        'savedAt' => date('c')
    ];
    $ok = @file_put_contents($CONFIG_FILE, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if (!$ok) jsonOut(['success' => false, 'error' => 'write_failed'], 500);

    @chmod($CONFIG_FILE, 0600);
    jsonOut(['success' => true, 'message' => 'connected']);
}

jsonOut(['success' => false, 'error' => 'method_not_allowed'], 405);