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

if (!is_file($CONFIG_FILE)) jsonOut(['success' => false, 'error' => 'config_missing'], 400);
$cfg = json_decode(file_get_contents($CONFIG_FILE), true);

try {
    $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']};charset=utf8mb4";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (Exception $e) {
    jsonOut(['success' => false, 'error' => 'connect_failed', 'message' => $e->getMessage()], 500);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("SELECT id, name, description, nodes, images, files, events, mode, UNIX_TIMESTAMP(updated_at) as updated_ts FROM qaf_projects ORDER BY updated_at DESC");
        $rows = $stmt->fetchAll();
        $projects = [];
        foreach ($rows as $r) {
            $projects[] = [
                'id' => $r['id'],
                'name' => $r['name'],
                'description' => $r['description'] ?? '',
                'nodes' => json_decode($r['nodes'] ?? '[]', true) ?: [],
                'images' => json_decode($r['images'] ?? '[]', true) ?: [],
                'files' => json_decode($r['files'] ?? '[]', true) ?: [],
                'mode' => $r['mode'] ?? 'online',
                'events' => json_decode($r['events'] ?? '[]', true) ?: [],
                'updatedAt' => $r['updated_ts']
            ];
        }
        jsonOut(['success' => true, 'projects' => $projects, 'count' => count($projects)]);
    } catch (Exception $e) {
        jsonOut(['success' => false, 'error' => 'query_failed', 'message' => $e->getMessage()], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input)) jsonOut(['success' => false, 'error' => 'invalid_json'], 400);

    $action = $input['action'] ?? '';

    if ($action === 'push_project') {
        $p = $input['project'] ?? null;
        if (!$p || empty($p['id'])) jsonOut(['success' => false, 'error' => 'no_project'], 400);
        try {
            $stmt = $pdo->prepare("INSERT INTO qaf_projects
                (id, name, description, nodes, images, files, events, mode)
                VALUES (:id, :name, :desc, :nodes, :images, :files, :events, :mode)
                ON DUPLICATE KEY UPDATE
                name = VALUES(name), description = VALUES(description),
                nodes = VALUES(nodes), images = VALUES(images), files = VALUES(files),
                events = VALUES(events), mode = VALUES(mode), updated_at = CURRENT_TIMESTAMP");
            $stmt->execute([
                ':id' => $p['id'], ':name' => $p['name'] ?? '',
                ':desc' => $p['description'] ?? '',
                ':nodes' => json_encode($p['nodes'] ?? [], JSON_UNESCAPED_UNICODE),
                ':images' => json_encode($p['images'] ?? [], JSON_UNESCAPED_UNICODE),
                ':files' => json_encode($p['files'] ?? [], JSON_UNESCAPED_UNICODE),
                ':events' => json_encode($p['events'] ?? [], JSON_UNESCAPED_UNICODE),
                ':mode' => $p['mode'] ?? 'online'
            ]);
            jsonOut(['success' => true, 'id' => $p['id']]);
        } catch (Exception $e) {
            jsonOut(['success' => false, 'error' => 'insert_failed', 'message' => $e->getMessage()], 500);
        }
    }

    if ($action === 'push_many') {
        $projects = $input['projects'] ?? [];
        if (!is_array($projects)) jsonOut(['success' => false, 'error' => 'no_projects'], 400);
        $saved = 0; $errors = [];
        try {
            $stmt = $pdo->prepare("INSERT INTO qaf_projects
                (id, name, description, nodes, images, files, events, mode)
                VALUES (:id, :name, :desc, :nodes, :images, :files, :events, :mode)
                ON DUPLICATE KEY UPDATE
                name = VALUES(name), description = VALUES(description),
                nodes = VALUES(nodes), images = VALUES(images), files = VALUES(files),
                events = VALUES(events), mode = VALUES(mode), updated_at = CURRENT_TIMESTAMP");
            foreach ($projects as $p) {
                if (empty($p['id'])) continue;
                try {
                    $stmt->execute([
                        ':id' => $p['id'], ':name' => $p['name'] ?? '',
                        ':desc' => $p['description'] ?? '',
                        ':nodes' => json_encode($p['nodes'] ?? [], JSON_UNESCAPED_UNICODE),
                        ':images' => json_encode($p['images'] ?? [], JSON_UNESCAPED_UNICODE),
                        ':files' => json_encode($p['files'] ?? [], JSON_UNESCAPED_UNICODE),
                        ':events' => json_encode($p['events'] ?? [], JSON_UNESCAPED_UNICODE),
                        ':mode' => $p['mode'] ?? 'online'
                    ]);
                    $saved++;
                } catch (Exception $e) {
                    $errors[] = ['id' => $p['id'], 'error' => $e->getMessage()];
                }
            }
            jsonOut(['success' => true, 'saved' => $saved, 'errors' => $errors]);
        } catch (Exception $e) {
            jsonOut(['success' => false, 'error' => 'insert_failed', 'message' => $e->getMessage()], 500);
        }
    }

    if ($action === 'delete_project') {
        $id = $input['id'] ?? '';
        if (!$id) jsonOut(['success' => false, 'error' => 'no_id'], 400);
        try {
            $stmt = $pdo->prepare("DELETE FROM qaf_projects WHERE id = ?");
            $stmt->execute([$id]);
            jsonOut(['success' => true, 'deleted' => $stmt->rowCount()]);
        } catch (Exception $e) {
            jsonOut(['success' => false, 'error' => 'delete_failed', 'message' => $e->getMessage()], 500);
        }
    }

    if ($action === 'set_mode') {
        $id = $input['id'] ?? '';
        $mode = $input['mode'] ?? 'online';
        if (!$id) jsonOut(['success' => false, 'error' => 'no_id'], 400);
        if (!in_array($mode, ['online', 'offline'], true)) $mode = 'online';
        try {
            $stmt = $pdo->prepare("UPDATE qaf_projects SET mode = ? WHERE id = ?");
            $stmt->execute([$mode, $id]);
            jsonOut(['success' => true]);
        } catch (Exception $e) {
            jsonOut(['success' => false, 'error' => 'update_failed', 'message' => $e->getMessage()], 500);
        }
    }

    jsonOut(['success' => false, 'error' => 'unknown_action'], 400);
}

jsonOut(['success' => false, 'error' => 'method_not_allowed'], 405);