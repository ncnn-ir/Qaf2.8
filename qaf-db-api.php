<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
require_once __DIR__ . '/qaf-auth-core.php';
qafAuthRequire(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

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
        $stmt = $pdo->query("SELECT id, name, description, nodes, images, files, blueprint, revision, events, mode, UNIX_TIMESTAMP(updated_at) as updated_ts FROM qaf_projects ORDER BY updated_at DESC");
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
                'blueprint' => json_decode($r['blueprint'] ?? 'null', true),
                'revision' => (int)($r['revision'] ?? 1),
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
        $id = (string)$p['id'];
        $expected = max(0, (int)($input['expected_revision'] ?? $p['revision'] ?? 0));
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT revision FROM qaf_projects WHERE id = ? FOR UPDATE");
            $check->execute([$id]);
            $current = $check->fetch();
            if ($current && (int)$current['revision'] !== $expected) {
                $pdo->rollBack();
                $get = $pdo->prepare("SELECT id,name,description,nodes,images,files,blueprint,events,mode,revision,UNIX_TIMESTAMP(updated_at) AS updated_ts FROM qaf_projects WHERE id=?");
                $get->execute([$id]); $remote = $get->fetch();
                if ($remote) {
                    foreach (['nodes','images','files','blueprint','events'] as $key) {
                        $remote[$key] = json_decode($remote[$key] ?? ($key === 'blueprint' ? 'null' : '[]'), true);
                    }
                    $remote['revision'] = (int)$remote['revision'];
                    $remote['updatedAt'] = (int)$remote['updated_ts'];
                    unset($remote['updated_ts']);
                }
                jsonOut(['success'=>false,'conflict'=>true,'error'=>'revision_conflict','expected_revision'=>$expected,'remote'=>$remote],409);
            }
            $next = $current ? ((int)$current['revision'] + 1) : 1;
            $stmt = $pdo->prepare("INSERT INTO qaf_projects
                (id,name,description,nodes,images,files,blueprint,revision,events,mode)
                VALUES (:id,:name,:desc,:nodes,:images,:files,:blueprint,:revision,:events,:mode)
                ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),
                nodes=VALUES(nodes),images=VALUES(images),files=VALUES(files),blueprint=VALUES(blueprint),
                revision=VALUES(revision),events=VALUES(events),mode=VALUES(mode),updated_at=CURRENT_TIMESTAMP");
            $stmt->execute([
                ':id'=>$id, ':name'=>$p['name']??'', ':desc'=>$p['description']??'',
                ':nodes'=>json_encode($p['nodes']??[],JSON_UNESCAPED_UNICODE),
                ':images'=>json_encode($p['images']??[],JSON_UNESCAPED_UNICODE),
                ':files'=>json_encode($p['files']??[],JSON_UNESCAPED_UNICODE),
                ':blueprint'=>json_encode($p['blueprint']??null,JSON_UNESCAPED_UNICODE),
                ':revision'=>$next,
                ':events'=>json_encode($p['events']??[],JSON_UNESCAPED_UNICODE),
                ':mode'=>$p['mode']??'online'
            ]);
            $pdo->commit();
            jsonOut(['success'=>true,'id'=>$id,'revision'=>$next]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonOut(['success'=>false,'error'=>'insert_failed','message'=>$e->getMessage()],500);
        }
    }

    if ($action === 'push_many') {
        $projects = $input['projects'] ?? [];
        if (!is_array($projects)) jsonOut(['success' => false, 'error' => 'no_projects'], 400);
        $saved = 0; $conflicts = []; $errors = [];
        foreach ($projects as $p) {
            if (empty($p['id'])) continue;
            $id = (string)$p['id'];
            $expected = max(0, (int)($p['expected_revision'] ?? $p['revision'] ?? 0));
            try {
                $pdo->beginTransaction();
                $check = $pdo->prepare("SELECT revision FROM qaf_projects WHERE id = ? FOR UPDATE");
                $check->execute([$id]);
                $current = $check->fetch();
                $currentRevision = $current ? (int)$current['revision'] : 0;
                if ($currentRevision !== $expected) {
                    $pdo->rollBack();
                    $conflicts[] = ['id'=>$id,'expected_revision'=>$expected,'current_revision'=>$currentRevision];
                    continue;
                }
                $next = $currentRevision + 1;
                $stmt = $pdo->prepare("INSERT INTO qaf_projects
                    (id,name,description,nodes,images,files,blueprint,revision,events,mode)
                    VALUES (:id,:name,:desc,:nodes,:images,:files,:blueprint,:revision,:events,:mode)
                    ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),
                    nodes=VALUES(nodes),images=VALUES(images),files=VALUES(files),blueprint=VALUES(blueprint),
                    revision=VALUES(revision),events=VALUES(events),mode=VALUES(mode),updated_at=CURRENT_TIMESTAMP");
                $stmt->execute([
                    ':id'=>$id, ':name'=>$p['name']??'', ':desc'=>$p['description']??'',
                    ':nodes'=>json_encode($p['nodes']??[],JSON_UNESCAPED_UNICODE),
                    ':images'=>json_encode($p['images']??[],JSON_UNESCAPED_UNICODE),
                    ':files'=>json_encode($p['files']??[],JSON_UNESCAPED_UNICODE),
                    ':blueprint'=>json_encode($p['blueprint']??null,JSON_UNESCAPED_UNICODE),
                    ':revision'=>$next,
                    ':events'=>json_encode($p['events']??[],JSON_UNESCAPED_UNICODE),
                    ':mode'=>$p['mode']??'online'
                ]);
                $pdo->commit();
                $saved++;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = ['id'=>$id,'error'=>$e->getMessage()];
            }
        }
        jsonOut(['success'=>count($conflicts)===0 && count($errors)===0,'saved'=>$saved,'conflicts'=>$conflicts,'errors'=>$errors], count($conflicts)||count($errors)?409:200);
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