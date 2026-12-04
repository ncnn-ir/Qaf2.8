<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// اطلاعات دیتابیس
$host = 'localhost';
$dbname = 'mashahi8_1';
$username = 'mashahi8_1';
$password = 'Enekas4481$$';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

// دریافت داده‌های JSON از درخواست
$input = json_decode(file_get_contents('php://input'), true);

switch($action) {
    case 'records':
        if ($method === 'GET') {
            $stmt = $pdo->query("SELECT * FROM records ORDER BY id DESC");
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => $records]);
        }
        elseif ($method === 'POST') {
            // ذخیره رکورد جدید
            $data = $input;
            unset($data['id']);
            $columns = array_keys($data);
            $placeholders = array_fill(0, count($columns), '?');
            $sql = "INSERT INTO records (" . implode(',', $columns) . ") VALUES (" . implode(',', $placeholders) . ")";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_values($data));
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        }
        elseif ($method === 'PUT') {
            // بروزرسانی رکورد
            $data = $input;
            $id = $data['id'];
            unset($data['id']);
            $set = [];
            foreach($data as $key => $value) {
                $set[] = "$key = ?";
            }
            $sql = "UPDATE records SET " . implode(',', $set) . " WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $values = array_values($data);
            $values[] = $id;
            $stmt->execute($values);
            echo json_encode(['success' => true]);
        }
        elseif ($method === 'DELETE') {
            $id = isset($_GET['id']) ? $_GET['id'] : 0;
            $stmt = $pdo->prepare("DELETE FROM records WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true]);
        }
        break;

    case 'images':
        if ($method === 'GET') {
            $body = isset($_GET['body']) ? $_GET['body'] : '';
            $stmt = $pdo->prepare("SELECT * FROM images WHERE body = ? ORDER BY idx");
            $stmt->execute([$body]);
            $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => $images]);
        }
        elseif ($method === 'POST') {
            $data = $input;
            $stmt = $pdo->prepare("INSERT INTO images (id, body, idx, data) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE data = ?");
            $stmt->execute([$data['id'], $data['body'], $data['index'], $data['data'], $data['data']]);
            echo json_encode(['success' => true]);
        }
        elseif ($method === 'DELETE') {
            $id = isset($_GET['id']) ? $_GET['id'] : '';
            $stmt = $pdo->prepare("DELETE FROM images WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true]);
        }
        break;

    case 'log':
        if ($method === 'POST') {
            $data = $input;
            $stmt = $pdo->prepare("INSERT INTO log (time, message, timestamp) VALUES (?, ?, ?)");
            $stmt->execute([$data['time'], $data['message'], $data['timestamp']]);
            echo json_encode(['success' => true]);
        }
        elseif ($method === 'GET') {
            $stmt = $pdo->query("SELECT * FROM log ORDER BY timestamp DESC LIMIT 100");
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => $logs]);
        }
        break;

    default:
        echo json_encode(['error' => 'Invalid action']);
}
?>