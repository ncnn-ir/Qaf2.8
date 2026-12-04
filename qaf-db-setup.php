<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/qaf-auth-core.php';
qafAuthRequire(true);
$CONFIG_FILE = __DIR__ . '/qaf-db-config.json';

if (!is_file($CONFIG_FILE)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'config_not_found']);
    exit;
}
$cfg = json_decode(file_get_contents($CONFIG_FILE), true);

try {
    $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']};charset=utf8mb4";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'connect_failed', 'message' => $e->getMessage()]);
    exit;
}

$statements = [
    "CREATE TABLE IF NOT EXISTS qaf_projects (
        id VARCHAR(64) PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        description TEXT,
        nodes LONGTEXT,
        images LONGTEXT,
        files LONGTEXT,
        blueprint LONGTEXT,
        revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
        events LONGTEXT,
        mode ENUM('online','offline') DEFAULT 'online',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_updated (updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS qaf_logs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        project_id VARCHAR(64),
        action VARCHAR(255),
        detail TEXT,
        before_val TEXT,
        after_val TEXT,
        ip VARCHAR(64),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
];

// Upgrade existing installations without dropping user data.
$upgrades = [
    "ALTER TABLE qaf_projects ADD COLUMN blueprint LONGTEXT NULL AFTER files",
    "ALTER TABLE qaf_projects ADD COLUMN revision BIGINT UNSIGNED NOT NULL DEFAULT 1 AFTER blueprint"
];
foreach ($upgrades as $sql) {
    try { $pdo->exec($sql); }
    catch (Exception $e) {
        // Duplicate-column errors are expected when the column already exists.
        if (stripos($e->getMessage(), 'duplicate column') === false && stripos($e->getMessage(), '1060') === false) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'migration_failed', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

$results = [];
foreach ($statements as $i => $sql) {
    try {
        $pdo->exec($sql);
        $results[] = ['table' => $i + 1, 'status' => 'ok'];
    } catch (Exception $e) {
        $results[] = ['table' => $i + 1, 'status' => 'error', 'message' => $e->getMessage()];
    }
}

echo json_encode([
    'success' => true,
    'message' => 'tables_created',
    'results' => $results
], JSON_UNESCAPED_UNICODE);