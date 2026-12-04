<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/qaf-auth-core.php';
qafAuthRequire(false);
$CONFIG_FILE = __DIR__ . '/qaf-db-config.json';

if (!is_file($CONFIG_FILE)) {
    echo json_encode(['success' => false, 'error' => 'config_missing', 'message' => 'ابتدا از تنظیمات قاف، اطلاعات دیتابیس را وارد کنید']);
    exit;
}
$cfg = json_decode(file_get_contents($CONFIG_FILE), true);

try {
    $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']};charset=utf8mb4";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $ver = $pdo->query("SELECT VERSION() as v")->fetch();
    $tables = $pdo->query("SHOW TABLES LIKE 'qaf_%'")->fetchAll(PDO::FETCH_COLUMN);
    $cnt = 0;
    if (in_array('qaf_projects', $tables)) {
        $cnt = (int)$pdo->query("SELECT COUNT(*) as c FROM qaf_projects")->fetch()['c'];
    }
    echo json_encode([
        'success' => true,
        'mysql_version' => $ver['v'] ?? '?',
        'projects_count' => $cnt,
        'tables' => $tables,
        'config_saved_at' => $cfg['savedAt'] ?? ''
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'connect_failed', 'message' => $e->getMessage()]);
}