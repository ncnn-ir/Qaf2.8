<?php
// ============================================================
//  DATABASE CONFIGURATION
// ============================================================
$host = 'localhost';
$dbname = 'mashahi8_1';
$username = 'mashahi8_1';
$password = 'Enekas4481$$';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ============================================================
    //  AUTO-CREATE/UPDATE TABLES
    // ============================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `body` VARCHAR(20) NOT NULL,
        `type` VARCHAR(50) DEFAULT NULL,
        `bahar_band` VARCHAR(50) DEFAULT NULL,
        `birth_date` VARCHAR(10) DEFAULT NULL,
        `age` INT(11) DEFAULT NULL,
        `data` LONGTEXT DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX `idx_body` (`body`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    $cols = $pdo->query("SHOW COLUMNS FROM livestock")->fetchAll(PDO::FETCH_COLUMN);
    $required = ['body', 'type', 'bahar_band', 'birth_date', 'age', 'data'];
    foreach ($required as $col) {
        if (!in_array($col, $cols)) {
            if ($col == 'data' || $col == 'age') {
                $pdo->exec("ALTER TABLE livestock ADD COLUMN $col " . ($col == 'data' ? 'LONGTEXT' : 'INT(11)') . " DEFAULT NULL");
            } else {
                $pdo->exec("ALTER TABLE livestock ADD COLUMN $col VARCHAR(50) DEFAULT NULL");
            }
        }
    }
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_images` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) NOT NULL,
        `image_index` TINYINT(1) NOT NULL,
        `image_data` LONGTEXT NOT NULL,
        `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE CASCADE,
        UNIQUE KEY `unique_image` (`livestock_id`, `image_index`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Check and add missing columns to logs table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_logs` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) DEFAULT NULL,
        `action` VARCHAR(50) NOT NULL,
        `field_name` VARCHAR(100) DEFAULT NULL,
        `old_value` TEXT DEFAULT NULL,
        `new_value` TEXT DEFAULT NULL,
        `ip_address` VARCHAR(45) DEFAULT NULL,
        `user_agent` TEXT DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Add columns if missing
    $logCols = $pdo->query("SHOW COLUMNS FROM livestock_logs")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('ip_address', $logCols)) {
        $pdo->exec("ALTER TABLE livestock_logs ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL");
    }
    if (!in_array('user_agent', $logCols)) {
        $pdo->exec("ALTER TABLE livestock_logs ADD COLUMN user_agent TEXT DEFAULT NULL");
    }
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_backups` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `filename` VARCHAR(255) NOT NULL,
        `filesize` INT(11) NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_settings` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `setting_key` VARCHAR(100) NOT NULL UNIQUE,
        `setting_value` TEXT DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Create folders
    $imagesDir = __DIR__ . '/livestock_images';
    if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);
    $backupsDir = __DIR__ . '/backups';
    if (!is_dir($backupsDir)) mkdir($backupsDir, 0755, true);
    
} catch (PDOException $e) {
    die(json_encode(['success' => false, 'error' => 'DB: ' . $e->getMessage()]));
}

// ============================================================
//  LOG FUNCTION
// ============================================================
function logAction($pdo, $livestock_id, $action, $field_name = null, $old_value = null, $new_value = null) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    $stmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, action, field_name, old_value, new_value, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$livestock_id, $action, $field_name, $old_value, $new_value, $ip, $ua]);
}

// ============================================================
//  AJAX HANDLERS
// ============================================================
$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');

if ($action == 'get_records') {
    try {
        $stmt = $pdo->query("SELECT * FROM livestock ORDER BY id DESC");
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $imgStmt = $pdo->query("SELECT livestock_id, image_index, image_data FROM livestock_images");
        $imageMap = [];
        while ($row = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
            $imageMap[$row['livestock_id']][$row['image_index']] = $row['image_data'];
        }
        foreach ($records as &$rec) {
            $rec['data'] = json_decode($rec['data'], true);
            if (!is_array($rec['data'])) $rec['data'] = [];
            $rec = array_merge($rec, $rec['data']);
        }
        echo json_encode(['success' => true, 'data' => $records, 'images' => $imageMap]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'get_records: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'get_record') {
    try {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            echo json_encode(['success' => false, 'error' => 'رکورد یافت نشد']);
            exit;
        }
        $record['data'] = json_decode($record['data'], true);
        if (!is_array($record['data'])) $record['data'] = [];
        $record = array_merge($record, $record['data']);
        $imgStmt = $pdo->prepare("SELECT * FROM livestock_images WHERE livestock_id = ? ORDER BY image_index");
        $imgStmt->execute([$id]);
        $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $record, 'images' => $images]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'get_record: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'save_record') {
    try {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $allData = $_POST;
        unset($allData['action'], $allData['id']);
        $mainFields = ['body', 'type', 'bahar_band', 'birth_date', 'age'];
        $mainData = [];
        foreach ($mainFields as $field) {
            if (isset($allData[$field])) $mainData[$field] = trim($allData[$field]);
        }
        if (empty($mainData['body'])) {
            echo json_encode(['success' => false, 'error' => 'body cannot be empty']);
            exit;
        }
        if ($id == 0) {
            $check = $pdo->prepare("SELECT id FROM livestock WHERE body = ?");
            $check->execute([$mainData['body']]);
            if ($check->rowCount() > 0) {
                echo json_encode(['success' => false, 'error' => 'Duplicate body: ' . $mainData['body']]);
                exit;
            }
        }
        $jsonData = $allData;
        foreach ($mainFields as $field) unset($jsonData[$field]);
        $jsonString = json_encode($jsonData, JSON_UNESCAPED_UNICODE);
        if ($id > 0) {
            // Get old record for logging
            $oldStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
            $oldStmt->execute([$id]);
            $oldRec = $oldStmt->fetch(PDO::FETCH_ASSOC);
            $oldData = json_decode($oldRec['data'], true);
            if (!$oldData) $oldData = [];
            $oldFull = array_merge($oldRec, $oldData);
            
            $sql = "UPDATE livestock SET body=:body, type=:type, bahar_band=:bahar_band, birth_date=:birth_date, age=:age, data=:data WHERE id=:id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':body' => $mainData['body'],
                ':type' => $mainData['type'] ?? null,
                ':bahar_band' => $mainData['bahar_band'] ?? null,
                ':birth_date' => $mainData['birth_date'] ?? null,
                ':age' => $mainData['age'] ?? null,
                ':data' => $jsonString,
                ':id' => $id
            ]);
            // Log changes
            $newStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
            $newStmt->execute([$id]);
            $newRec = $newStmt->fetch(PDO::FETCH_ASSOC);
            $newData = json_decode($newRec['data'], true);
            if (!$newData) $newData = [];
            $newFull = array_merge($newRec, $newData);
            foreach ($newFull as $key => $value) {
                if (in_array($key, ['id','created_at','updated_at','data'])) continue;
                $oldVal = $oldFull[$key] ?? null;
                if ($oldVal != $value) {
                    logAction($pdo, $id, 'update', $key, $oldVal, $value);
                }
            }
            echo json_encode(['success' => true, 'message' => 'به‌روزرسانی شد', 'id' => $id]);
        } else {
            $sql = "INSERT INTO livestock (body, type, bahar_band, birth_date, age, data) VALUES (:body, :type, :bahar_band, :birth_date, :age, :data)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':body' => $mainData['body'],
                ':type' => $mainData['type'] ?? null,
                ':bahar_band' => $mainData['bahar_band'] ?? null,
                ':birth_date' => $mainData['birth_date'] ?? null,
                ':age' => $mainData['age'] ?? null,
                ':data' => $jsonString
            ]);
            $newId = $pdo->lastInsertId();
            logAction($pdo, $newId, 'insert', null, null, json_encode($mainData));
            echo json_encode(['success' => true, 'message' => 'ثبت شد', 'id' => $newId]);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'save_record: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'delete_record') {
    try {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        // Log before delete
        $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $stmt->execute([$id]);
        $rec = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($rec) {
            logAction($pdo, $id, 'delete', 'record', json_encode($rec), null);
        }
        $stmt = $pdo->prepare("DELETE FROM livestock WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'حذف شد']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'delete_record: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'delete_all') {
    try {
        // Log all
        $stmt = $pdo->query("SELECT * FROM livestock");
        while ($rec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            logAction($pdo, $rec['id'], 'delete_all', 'record', json_encode($rec), null);
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->exec("TRUNCATE TABLE livestock_images");
        $pdo->exec("TRUNCATE TABLE livestock");
        $pdo->exec("ALTER TABLE livestock AUTO_INCREMENT = 1");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        echo json_encode(['success' => true, 'message' => 'همه داده‌ها پاک شدند']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'delete_all: ' . $e->getMessage()]);
    }
    exit;
}

// Save image (file or base64)
if ($action == 'save_image') {
    try {
        $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
        $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 1;
        $image_data = isset($_POST['image_data']) ? $_POST['image_data'] : '';
        if ($livestock_id > 0 && !empty($image_data)) {
            // Get body code for folder
            $stmt = $pdo->prepare("SELECT body FROM livestock WHERE id = ?");
            $stmt->execute([$livestock_id]);
            $body = $stmt->fetchColumn();
            if (!$body) {
                echo json_encode(['success' => false, 'error' => 'دام یافت نشد']);
                exit;
            }
            // Save to file
            $folder = __DIR__ . '/livestock_images/' . $body;
            if (!is_dir($folder)) mkdir($folder, 0755, true);
            $filename = $folder . '/' . $image_index . '.jpg';
            // Remove data:image/jpeg;base64, prefix
            $base64 = preg_replace('#^data:image/[^;]+;base64,#', '', $image_data);
            file_put_contents($filename, base64_decode($base64));
            
            // Also store base64 in DB for compatibility
            $delStmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
            $delStmt->execute([$livestock_id, $image_index]);
            $stmt = $pdo->prepare("INSERT INTO livestock_images (livestock_id, image_index, image_data) VALUES (?, ?, ?)");
            $stmt->execute([$livestock_id, $image_index, $image_data]);
            logAction($pdo, $livestock_id, 'upload_image', 'image_' . $image_index, null, 'uploaded');
            echo json_encode(['success' => true, 'message' => 'تصویر ذخیره شد']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid image data']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'save_image: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'delete_image') {
    try {
        $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
        $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 0;
        // Delete file
        $stmt = $pdo->prepare("SELECT body FROM livestock WHERE id = ?");
        $stmt->execute([$livestock_id]);
        $body = $stmt->fetchColumn();
        if ($body) {
            $file = __DIR__ . '/livestock_images/' . $body . '/' . $image_index . '.jpg';
            if (file_exists($file)) unlink($file);
        }
        // Delete from DB
        $stmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
        $stmt->execute([$livestock_id, $image_index]);
        logAction($pdo, $livestock_id, 'delete_image', 'image_' . $image_index, 'deleted', null);
        echo json_encode(['success' => true, 'message' => 'تصویر حذف شد']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'delete_image: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'get_stats') {
    try {
        $total = $pdo->query("SELECT COUNT(*) FROM livestock")->fetchColumn();
        $full = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) = 3")->rowCount();
        $partial = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) BETWEEN 1 AND 2")->rowCount();
        $none = $total - $full - $partial;
        echo json_encode(['success' => true, 'total' => $total, 'full' => $full, 'partial' => $partial, 'none' => $none]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'get_stats: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'get_settings') {
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM livestock_settings");
        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        echo json_encode(['success' => true, 'data' => $settings]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'get_settings: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'save_settings') {
    try {
        $settings = isset($_POST['settings']) ? json_decode($_POST['settings'], true) : [];
        foreach ($settings as $key => $value) {
            $stmt = $pdo->prepare("INSERT INTO livestock_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }
        echo json_encode(['success' => true, 'message' => 'تنظیمات ذخیره شد']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'save_settings: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'bulk_insert') {
    try {
        $rows = isset($_POST['rows']) ? json_decode($_POST['rows'], true) : [];
        if (empty($rows)) {
            echo json_encode(['success' => false, 'error' => 'No data']);
            exit;
        }
        $inserted = 0;
        $errors = [];
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO livestock (body, type, bahar_band, birth_date, data) VALUES (:body, :type, :bahar_band, :birth_date, :data)");
            foreach ($rows as $row) {
                $body = trim($row['body'] ?? '');
                if (empty($body)) {
                    $errors[] = 'Empty body';
                    continue;
                }
                $check = $pdo->prepare("SELECT id FROM livestock WHERE body = ?");
                $check->execute([$body]);
                if ($check->rowCount() > 0) {
                    $errors[] = 'Duplicate: ' . $body;
                    continue;
                }
                $mainData = [
                    'body' => $body,
                    'type' => $row['type'] ?? null,
                    'bahar_band' => $row['bahar_band'] ?? null,
                    'birth_date' => $row['birth_date'] ?? null
                ];
                $jsonData = $row;
                unset($jsonData['body'], $jsonData['type'], $jsonData['bahar_band'], $jsonData['birth_date']);
                $jsonString = json_encode($jsonData, JSON_UNESCAPED_UNICODE);
                $stmt->execute([
                    ':body' => $mainData['body'],
                    ':type' => $mainData['type'],
                    ':bahar_band' => $mainData['bahar_band'],
                    ':birth_date' => $mainData['birth_date'],
                    ':data' => $jsonString
                ]);
                $newId = $pdo->lastInsertId();
                logAction($pdo, $newId, 'insert', 'bulk', null, json_encode($mainData));
                $inserted++;
            }
            $pdo->commit();
            echo json_encode(['success' => true, 'inserted' => $inserted, 'errors' => $errors]);
        } catch (PDOException $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Bulk insert failed: ' . $e->getMessage()]);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'bulk_insert: ' . $e->getMessage()]);
    }
    exit;
}

// ===== BACKUP =====
if ($action == 'backup') {
    try {
        $stmt = $pdo->query("SELECT * FROM livestock");
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $imgStmt = $pdo->query("SELECT * FROM livestock_images");
        $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
        $backup = [
            'date' => date('Y-m-d H:i:s'),
            'records' => $records,
            'images' => $images
        ];
        $json = json_encode($backup, JSON_UNESCAPED_UNICODE);
        $filename = 'backup_' . date('Y-m-d_H-i-s') . '.json';
        $filesize = strlen($json);
        $stmt = $pdo->prepare("INSERT INTO livestock_backups (filename, filesize) VALUES (?, ?)");
        $stmt->execute([$filename, $filesize]);
        file_put_contents(__DIR__ . '/backups/' . $filename, $json);
        logAction($pdo, null, 'backup', 'backup', null, $filename);
        echo json_encode(['success' => true, 'message' => 'بک‌آپ گرفته شد', 'filename' => $filename]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'backup: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'list_backups') {
    try {
        $stmt = $pdo->query("SELECT * FROM livestock_backups ORDER BY id DESC");
        $backups = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $backups]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'list_backups: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'restore_backup') {
    try {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $stmt = $pdo->prepare("SELECT filename FROM livestock_backups WHERE id = ?");
        $stmt->execute([$id]);
        $filename = $stmt->fetchColumn();
        if (!$filename) {
            echo json_encode(['success' => false, 'error' => 'بک‌آپ یافت نشد']);
            exit;
        }
        $filepath = __DIR__ . '/backups/' . $filename;
        if (!file_exists($filepath)) {
            echo json_encode(['success' => false, 'error' => 'فایل بک‌آپ وجود ندارد']);
            exit;
        }
        $content = file_get_contents($filepath);
        $data = json_decode($content, true);
        if (!$data) {
            echo json_encode(['success' => false, 'error' => 'فرمت بک‌آپ نامعتبر است']);
            exit;
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->exec("TRUNCATE TABLE livestock_images");
        $pdo->exec("TRUNCATE TABLE livestock");
        $pdo->exec("ALTER TABLE livestock AUTO_INCREMENT = 1");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        $stmt = $pdo->prepare("INSERT INTO livestock (id, body, type, bahar_band, birth_date, data, age, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($data['records'] as $rec) {
            $stmt->execute([
                $rec['id'],
                $rec['body'],
                $rec['type'] ?? null,
                $rec['bahar_band'] ?? null,
                $rec['birth_date'] ?? null,
                $rec['data'] ?? null,
                $rec['age'] ?? null,
                $rec['created_at'] ?? null,
                $rec['updated_at'] ?? null
            ]);
        }
        $stmt = $pdo->prepare("INSERT INTO livestock_images (id, livestock_id, image_index, image_data, uploaded_at) VALUES (?, ?, ?, ?, ?)");
        foreach ($data['images'] as $img) {
            $stmt->execute([
                $img['id'],
                $img['livestock_id'],
                $img['image_index'],
                $img['image_data'],
                $img['uploaded_at'] ?? date('Y-m-d H:i:s')
            ]);
        }
        logAction($pdo, null, 'restore_backup', 'backup', null, $filename);
        echo json_encode(['success' => true, 'message' => 'بک‌آپ با موفقیت بازیابی شد']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'restore_backup: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'upload_backup') {
    try {
        if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'خطا در آپلود فایل']);
            exit;
        }
        $file = $_FILES['backup_file'];
        $content = file_get_contents($file['tmp_name']);
        $data = json_decode($content, true);
        if (!$data) {
            echo json_encode(['success' => false, 'error' => 'فرمت فایل نامعتبر است']);
            exit;
        }
        $filename = 'uploaded_' . date('Y-m-d_H-i-s') . '.json';
        $filesize = strlen($content);
        if (!is_dir(__DIR__ . '/backups')) mkdir(__DIR__ . '/backups', 0755, true);
        file_put_contents(__DIR__ . '/backups/' . $filename, $content);
        $stmt = $pdo->prepare("INSERT INTO livestock_backups (filename, filesize) VALUES (?, ?)");
        $stmt->execute([$filename, $filesize]);
        logAction($pdo, null, 'upload_backup', 'backup', null, $filename);
        echo json_encode(['success' => true, 'message' => 'فایل بک‌آپ آپلود شد']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'upload_backup: ' . $e->getMessage()]);
    }
    exit;
}

// ===== AGE CALCULATION =====
if ($action == 'preview_age_calc') {
    try {
        $column = isset($_POST['column']) ? $_POST['column'] : 'birth_date';
        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10;
        // Sanitize column name to prevent SQL injection
        $allowed = ['birth_date', 'birth_date']; // Add more if needed
        if (!in_array($column, ['birth_date', 'birth_date'])) {
            $column = 'birth_date';
        }
        // Use parameterized query with LIMIT as integer
        $stmt = $pdo->prepare("SELECT id, body, `$column` as birth_date FROM livestock WHERE `$column` IS NOT NULL AND `$column` != '' LIMIT :limit");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $results = [];
        foreach ($rows as $row) {
            $age = calculateAgeFromDate($row['birth_date']);
            $results[] = [
                'id' => $row['id'],
                'body' => $row['body'],
                'birth_date' => $row['birth_date'],
                'age' => $age
            ];
        }
        echo json_encode(['success' => true, 'data' => $results]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'preview_age_calc: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'apply_age_calc') {
    try {
        $column = isset($_POST['column']) ? $_POST['column'] : 'birth_date';
        $stmt = $pdo->query("SELECT id, body, `$column` as birth_date FROM livestock WHERE `$column` IS NOT NULL AND `$column` != ''");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $updated = 0;
        $updateStmt = $pdo->prepare("UPDATE livestock SET age = ? WHERE id = ?");
        foreach ($rows as $row) {
            $age = calculateAgeFromDate($row['birth_date']);
            if ($age !== null) {
                $updateStmt->execute([$age, $row['id']]);
                $updated++;
                logAction($pdo, $row['id'], 'update_age', 'age', null, $age);
            }
        }
        echo json_encode(['success' => true, 'updated' => $updated]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'apply_age_calc: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'get_logs') {
    try {
        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 100;
        $stmt = $pdo->prepare("SELECT * FROM livestock_logs ORDER BY id DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $logs]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'get_logs: ' . $e->getMessage()]);
    }
    exit;
}

function calculateAgeFromDate($birthDate) {
    if (!$birthDate) return null;
    $parts = explode('/', $birthDate);
    if (count($parts) !== 3) return null;
    $year = intval($parts[0]);
    $month = intval($parts[1]);
    $day = intval($parts[2]);
    if (!checkdate($month, $day, $year)) return null;
    // Convert to Gregorian for age calculation (approximate)
    $now = new DateTime();
    $birth = DateTime::createFromFormat('Y-m-d', "$year-$month-$day");
    if (!$birth) return null;
    $diff = $now->diff($birth);
    return $diff->y;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت دام</title>
    <link rel="stylesheet" href="jquery.dataTables.min.css">
    <style>
        :root {
            --bg-body: #f0f4f8;
            --bg-container: rgba(255, 255, 255, 0.85);
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --border-color: #dce4ec;
            --table-header: #e9edf2;
            --input-bg: #ffffff;
            --shadow-color: rgba(0,0,0,0.08);
            --modal-overlay: rgba(0,0,0,0.5);
            --accent: #2563eb;
            --accent-hover: #1d4ed8;
            --radius: 16px;
            --radius-sm: 10px;
            --font-size: 14px;
            --badge-green: #22b573;
            --badge-yellow: #f5b342;
            --badge-red: #e85a5a;
            --table-stripe: rgba(0,0,0,0.02);
        }

        [data-theme="dark"] {
            --bg-body: #121926;
            --bg-container: rgba(30, 41, 59, 0.85);
            --text-primary: #e2e8f0;
            --text-secondary: #94a3b8;
            --border-color: #334155;
            --table-header: #1e293b;
            --input-bg: #1e293b;
            --shadow-color: rgba(0,0,0,0.4);
            --modal-overlay: rgba(0,0,0,0.7);
            --accent: #3b82f6;
            --accent-hover: #60a5fa;
            --table-stripe: rgba(255,255,255,0.03);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-body);
            min-height: 100vh;
            padding: 12px;
            color: var(--text-primary);
            transition: background 0.3s, color 0.3s;
            font-size: var(--font-size);
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: var(--bg-container);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border-radius: var(--radius);
            padding: 16px 18px 24px;
            box-shadow: 0 20px 60px var(--shadow-color);
            border: 1px solid rgba(255, 255, 255, 0.08);
            transition: background 0.3s, box-shadow 0.3s;
        }

        /* Header */
        .header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--border-color);
        }
        .header h1 {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .header h1 small {
            font-size: 11px;
            font-weight: 400;
            color: var(--text-secondary);
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn {
            padding: 6px 14px;
            border: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 12px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #eef2f6;
            color: var(--text-primary);
            border: 1px solid var(--border-color);
            white-space: nowrap;
        }
        .btn-primary {
            background: var(--accent);
            color: white;
            border: none;
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.18);
        }
        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }
        .btn-danger {
            background: #dc2626;
            color: white;
            border: none;
        }
        .btn-danger:hover { background: #b91c1c; }
        .btn-success {
            background: #22b573;
            color: white;
            border: none;
        }
        .btn-success:hover { background: #1a9e62; }
        .btn-sm { padding: 3px 8px; font-size: 11px; border-radius: 6px; }
        .btn-outline {
            background: transparent;
            border: 1px solid var(--border-color);
        }
        .btn-outline:hover { background: var(--table-header); }
        .theme-toggle {
            background: var(--bg-container);
            border: 1px solid var(--border-color);
            border-radius: 30px;
            padding: 4px 12px;
            font-size: 12px;
            cursor: pointer;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 3px;
            transition: 0.2s;
        }
        .theme-toggle:hover { background: var(--table-header); }

        /* Controls */
        .controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            padding: 8px 14px;
            background: var(--bg-container);
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-color);
            justify-content: flex-start;
        }
        .controls .search-box {
            display: flex;
            align-items: center;
            gap: 6px;
            background: var(--input-bg);
            border: 2px solid var(--border-color);
            border-radius: 30px;
            padding: 2px 12px 2px 6px;
            transition: 0.25s;
            flex: 1;
            max-width: 280px;
            direction: rtl;
        }
        .controls .search-box:focus-within {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }
        .controls .search-box input {
            border: none;
            outline: none;
            background: transparent;
            font-size: 13px;
            padding: 6px 4px;
            color: var(--text-primary);
            width: 100%;
            font-family: inherit;
            text-align: right;
        }
        .controls .search-box .icon { font-size: 16px; opacity: 0.5; }
        .controls select {
            padding: 6px 10px;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-sm);
            background: var(--input-bg);
            color: var(--text-primary);
            font-size: 12px;
            outline: none;
            font-family: inherit;
        }
        .controls select:focus { border-color: var(--accent); }

        /* Summary */
        .summary {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
            padding: 8px 14px;
            background: var(--bg-container);
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-color);
            font-weight: 500;
            color: var(--text-secondary);
            font-size: 12px;
        }
        .summary .stat-item {
            background: var(--table-header);
            padding: 2px 12px;
            border-radius: 30px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            cursor: pointer;
            transition: 0.2s;
        }
        .summary .stat-item:hover { background: var(--border-color); }
        .summary .count-good { background: #8bc34a30; color: #2e7d32; }
        .summary .count-miss { background: #ef9a9a30; color: #b71c1c; }
        [data-theme="dark"] .summary .count-good { background: #4caf5030; color: #81c784; }
        [data-theme="dark"] .summary .count-miss { background: #d32f2f30; color: #ef9a9a; }

        /* Table */
        .table-wrap {
            overflow-x: auto;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-color);
            background: var(--bg-container);
            position: relative;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            min-width: 700px;
        }
        thead {
            background: var(--table-header);
            border-bottom: 2px solid var(--border-color);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        thead th {
            padding: 6px 4px;
            text-align: center;
            font-weight: 700;
            color: var(--text-primary);
            font-size: 11px;
            white-space: nowrap;
        }
        tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: background 0.12s;
        }
        tbody tr:nth-child(even) { background: var(--table-stripe); }
        tbody tr:hover { background: rgba(255, 255, 255, 0.06); }
        tbody td {
            padding: 4px 3px;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
        }
        .img-dot {
            display: inline-block;
            width: 20px;
            height: 20px;
            border-radius: 4px;
            text-align: center;
            line-height: 20px;
            font-size: 10px;
            font-weight: 700;
            color: #fff;
            margin: 0 2px;
        }
        .img-dot.exists { background: var(--badge-green); }
        .img-dot.missing { background: var(--badge-red); }
        .cell-status {
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
            color: #fff;
            display: inline-block;
            margin-right: 2px;
        }
        .cell-status.full { background: var(--badge-green); }
        .cell-status.partial { background: var(--badge-yellow); color: #1a2332; }
        .cell-status.none { background: var(--badge-red); }
        .col-action {
            display: flex;
            gap: 3px;
            justify-content: center;
            flex-wrap: nowrap;
        }
        .col-action .btn-sm { font-size: 10px; padding: 2px 6px; }

        /* DataTables pagination */
        .dataTables_paginate .paginate_button {
            padding: 4px 10px !important;
            border-radius: 6px !important;
            border: 1px solid var(--border-color) !important;
            background: var(--bg-container) !important;
            color: var(--text-primary) !important;
            margin: 0 2px !important;
        }
        .dataTables_paginate .paginate_button.current {
            background: var(--accent) !important;
            color: #fff !important;
            border-color: var(--accent) !important;
        }
        .dataTables_paginate .paginate_button:hover {
            background: var(--table-header) !important;
        }
        .dataTables_wrapper .dataTables_filter { float: left; }
        .dataTables_wrapper .dataTables_length { float: right; }
        @media (max-width: 600px) {
            .dataTables_wrapper .dataTables_filter,
            .dataTables_wrapper .dataTables_length { float: none; text-align: center; }
        }

        /* Edit Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: var(--modal-overlay);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            justify-content: center;
            align-items: center;
            z-index: 999;
            padding: 20px;
            animation: fadeIn 0.2s ease;
        }
        .modal-overlay.active { display: flex; }
        .modal-card {
            background: var(--bg-container);
            border-radius: var(--radius);
            padding: 20px;
            max-width: 750px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 40px 100px rgba(0,0,0,0.4);
            border: 1px solid rgba(255,255,255,0.1);
            animation: slideUp 0.25s ease;
            position: relative;
        }
        .modal-card .close-modal {
            position: absolute;
            top: 12px;
            left: 16px;
            font-size: 1.4rem;
            cursor: pointer;
            background: none;
            border: none;
            color: var(--text-secondary);
            z-index: 5;
        }
        .modal-card .close-modal:hover { color: var(--text-primary); }

        .info-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-color);
            background: var(--input-bg);
            margin-bottom: 12px;
        }
        .info-card {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px 12px;
            padding: 12px 14px;
            background: var(--table-header);
            border-radius: var(--radius-sm);
            margin-bottom: 12px;
            border: 1px solid var(--border-color);
        }
        .info-card .item {
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            flex-wrap: wrap;
        }
        .info-card .item .label {
            font-weight: 600;
            color: var(--text-secondary);
            background: var(--bg-container);
            padding: 0 8px;
            border-radius: 12px;
            font-size: 10px;
            white-space: nowrap;
            border: 1px solid var(--border-color);
        }
        .info-card .item .value { font-weight: 700; color: var(--text-primary); }
        .info-card .item .age-badge {
            background: var(--accent);
            color: #fff;
            padding: 0 12px;
            border-radius: 30px;
            font-size: 11px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px 14px;
            margin-top: 8px;
        }
        .form-group {
            position: relative;
            margin-top: 8px;
        }
        .form-group label {
            font-size: 10px;
            font-weight: 700;
            color: var(--text-secondary);
            background: var(--bg-container);
            padding: 0 8px;
            position: absolute;
            top: -8px;
            right: 12px;
            z-index: 2;
            border-radius: 12px;
            white-space: nowrap;
            border: 1px solid var(--border-color);
        }
        .form-group input {
            padding: 10px 14px;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-sm);
            width: 100%;
            outline: none;
            font-size: 13px;
            background: var(--input-bg);
            color: var(--text-primary);
            transition: 0.2s;
        }
        .form-group input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }

        .image-upload-section {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            padding: 12px;
            background: var(--table-header);
            border-radius: var(--radius-sm);
            border: 1px dashed var(--border-color);
            margin-top: 12px;
            grid-column: 1 / -1;
        }
        .image-upload-section .img-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
        }
        .image-upload-section .img-item .preview {
            width: 100%;
            height: 100px;
            object-fit: cover;
            border-radius: var(--radius-sm);
            border: 2px solid var(--border-color);
            background: var(--input-bg);
        }
        .image-upload-section .img-item .preview-placeholder {
            width: 100%;
            height: 100px;
            border-radius: var(--radius-sm);
            border: 2px dashed var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            font-size: 11px;
            background: var(--input-bg);
        }
        .image-upload-section .img-item input[type="file"] {
            width: 100%;
            padding: 4px;
            font-size: 11px;
        }
        .image-upload-section .img-item .delete-img {
            background: var(--badge-red);
            color: #fff;
            border: none;
            border-radius: 30px;
            padding: 2px 14px;
            font-size: 10px;
            cursor: pointer;
        }
        .image-upload-section .img-item .delete-img:hover { opacity: 0.8; }

        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid var(--border-color);
            grid-column: 1 / -1;
            flex-wrap: wrap;
        }

        /* Settings Modal */
        .settings-group {
            margin-bottom: 16px;
        }
        .settings-group h4 {
            margin-bottom: 8px;
            color: var(--text-primary);
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 4px;
        }
        .settings-row {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 4px 0;
            flex-wrap: wrap;
        }
        .settings-row label {
            font-weight: 600;
            color: var(--text-secondary);
            min-width: 120px;
            font-size: 12px;
        }
        .settings-row input,
        .settings-row select {
            padding: 4px 10px;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-sm);
            background: var(--input-bg);
            color: var(--text-primary);
            font-size: 12px;
            outline: none;
            font-family: inherit;
        }
        .settings-row input:focus,
        .settings-row select:focus { border-color: var(--accent); }
        .backup-table-wrap {
            margin-top: 10px;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            overflow-x: auto;
        }
        .backup-table-wrap table {
            width: 100%;
            font-size: 11px;
            border-collapse: collapse;
            min-width: 400px;
        }
        .backup-table-wrap th,
        .backup-table-wrap td {
            padding: 4px 8px;
            border-bottom: 1px solid var(--border-color);
            text-align: center;
        }
        .backup-table-wrap th {
            background: var(--table-header);
            font-weight: 700;
        }

        .log-table-wrap {
            margin-top: 10px;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            overflow-x: auto;
        }
        .log-table-wrap table {
            width: 100%;
            font-size: 11px;
            border-collapse: collapse;
            min-width: 500px;
        }
        .log-table-wrap th,
        .log-table-wrap td {
            padding: 4px 8px;
            border-bottom: 1px solid var(--border-color);
            text-align: center;
        }
        .log-table-wrap th {
            background: var(--table-header);
            font-weight: 700;
        }

        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        /* Responsive */
        @media (max-width: 600px) {
            body { padding: 6px; }
            .container { padding: 10px 10px 16px; border-radius: 12px; }
            .header { flex-direction: column; align-items: stretch; gap: 8px; }
            .header h1 { font-size: 17px; justify-content: center; }
            .toolbar { justify-content: center; flex-wrap: wrap; }
            .controls { flex-direction: column; align-items: stretch; }
            .controls .search-box { max-width: 100%; }
            .modal-card { padding: 14px; max-width: 100%; }
            .info-card { grid-template-columns: 1fr 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .image-upload-section { grid-template-columns: 1fr; }
            .info-image { height: 150px; }
            .settings-row { flex-direction: column; align-items: stretch; gap: 4px; }
            .settings-row label { min-width: auto; }
        }
        @media (max-width: 400px) {
            table { font-size: 10px; min-width: 480px; }
            .col-action .btn-sm { font-size: 8px; padding: 1px 4px; }
            .info-card { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>🐄 مدیریت دام <small>ورزشی</small></h1>
        <div class="toolbar">
            <button class="btn btn-primary" id="uploadBtn">📤 آپلود اکسل</button>
            <input type="file" id="fileInput" accept=".xlsx,.xls" style="display:none">
            <button class="btn btn-danger" id="deleteAllBtn">🗑 حذف همه</button>
            <button class="btn btn-success" id="settingsBtn">⚙️ تنظیمات</button>
            <button class="btn btn-outline" id="logsBtn">📋 لاگ‌ها</button>
            <button class="btn btn-outline" id="testBtn">🧪 تست</button>
            <button class="theme-toggle" id="themeToggle">🌙 <span>تم</span></button>
        </div>
    </div>

    <div class="summary" id="summaryBar">
        <span class="stat-item" data-filter="all"><span class="badge blue" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--accent);"></span> کل: <strong id="totalCount">0</strong></span>
        <span class="stat-item count-good" data-filter="full"><span class="badge green" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--badge-green);"></span> کامل: <strong id="fullCount">0</strong></span>
        <span class="stat-item count-miss" data-filter="partial"><span class="badge yellow" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--badge-yellow);"></span> ناقص: <strong id="partialCount">0</strong></span>
        <span class="stat-item count-miss" data-filter="none"><span class="badge red" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--badge-red);"></span> بدون: <strong id="noneCount">0</strong></span>
    </div>

    <div class="controls">
        <div class="search-box">
            <span class="icon">🔍</span>
            <input type="text" id="searchInput" placeholder="جستجو...">
        </div>
        <select id="pageLengthSelect">
            <option value="10">۱۰ ردیف</option>
            <option value="25" selected>۲۵ ردیف</option>
            <option value="50">۵۰ ردیف</option>
            <option value="100">۱۰۰ ردیف</option>
        </select>
        <select id="fontSizeSelect">
            <option value="12">۱۲</option>
            <option value="14" selected>۱۴</option>
            <option value="16">۱۶</option>
            <option value="18">۱۸</option>
        </select>
    </div>

    <div class="table-wrap">
        <table id="mainTable" class="display" style="width:100%">
            <thead></thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- ===== EDIT MODAL ===== -->
<div class="modal-overlay" id="modalOverlay">
    <div class="modal-card">
        <button class="close-modal" id="modalCloseBtn">✕</button>
        <h3 id="modalTitle" style="margin-bottom:8px;color:var(--text-primary);">شناسنامه دام</h3>
        <img class="info-image" id="infoImage" src="" alt="تصویر">
        <div class="info-card" id="infoCard"></div>
        <form id="editForm" class="form-grid">
            <div id="formFields"></div>
            <div class="image-upload-section">
                <div class="img-item">
                    <label style="font-weight:600;font-size:11px;">تصویر ۱</label>
                    <div id="preview1" class="preview-placeholder">بدون</div>
                    <input type="file" accept="image/*" id="imgInput1">
                    <button type="button" class="delete-img" data-index="1">🗑 حذف</button>
                </div>
                <div class="img-item">
                    <label style="font-weight:600;font-size:11px;">تصویر ۲</label>
                    <div id="preview2" class="preview-placeholder">بدون</div>
                    <input type="file" accept="image/*" id="imgInput2">
                    <button type="button" class="delete-img" data-index="2">🗑 حذف</button>
                </div>
                <div class="img-item">
                    <label style="font-weight:600;font-size:11px;">تصویر ۳</label>
                    <div id="preview3" class="preview-placeholder">بدون</div>
                    <input type="file" accept="image/*" id="imgInput3">
                    <button type="button" class="delete-img" data-index="3">🗑 حذف</button>
                </div>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-danger" id="deleteRecordBtn">🗑 حذف دام</button>
                <button type="button" class="btn btn-outline" id="cancelEditBtn">لغو</button>
                <button type="submit" class="btn btn-primary">💾 ذخیره</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== SETTINGS MODAL ===== -->
<div class="modal-overlay" id="settingsModal">
    <div class="modal-card">
        <button class="close-modal" id="settingsCloseBtn">✕</button>
        <h3 style="margin-bottom:12px;color:var(--text-primary);">⚙️ تنظیمات</h3>
        <div class="settings-group">
            <h4>ظاهر</h4>
            <div class="settings-row">
                <label>تعداد نمایش در جدول</label>
                <select id="settingPageLength">
                    <option value="10">۱۰</option>
                    <option value="25" selected>۲۵</option>
                    <option value="50">۵۰</option>
                    <option value="100">۱۰۰</option>
                </select>
            </div>
            <div class="settings-row">
                <label>اندازه فونت</label>
                <select id="settingFontSize">
                    <option value="12">۱۲</option>
                    <option value="14" selected>۱۴</option>
                    <option value="16">۱۶</option>
                    <option value="18">۱۸</option>
                </select>
            </div>
            <div class="settings-row">
                <label>تم</label>
                <select id="settingTheme">
                    <option value="light">روشن</option>
                    <option value="dark">تیره</option>
                </select>
            </div>
            <div class="settings-row">
                <label>نمایش شماره ردیف</label>
                <select id="settingShowRowNum">
                    <option value="1">بله</option>
                    <option value="0">خیر</option>
                </select>
            </div>
        </div>
        <div class="settings-group">
            <h4>محاسبه سن</h4>
            <div class="settings-row">
                <label>ستون تاریخ تولد</label>
                <select id="settingBirthCol"></select>
            </div>
            <div class="settings-row">
                <button class="btn btn-outline" id="previewAgeBtn">🔍 پیش‌نمایش محاسبه</button>
                <button class="btn btn-primary" id="applyAgeBtn">📊 اعمال محاسبه برای همه</button>
            </div>
            <div id="agePreviewResult" style="margin-top:8px;font-size:12px;color:var(--text-secondary);"></div>
        </div>
        <div class="settings-group">
            <h4>مدیریت بک‌آپ</h4>
            <div class="settings-row">
                <button class="btn btn-success" id="backupBtn">📦 گرفتن بک‌آپ</button>
                <label style="font-weight:400;">آپلود بک‌آپ:</label>
                <input type="file" id="backupUploadInput" accept=".json" style="display:inline-block;width:auto;">
                <button class="btn btn-primary" id="uploadBackupBtn">📤 ارسال</button>
            </div>
            <div class="backup-table-wrap">
                <table>
                    <thead><tr><th>#</th><th>نام فایل</th><th>حجم</th><th>تاریخ</th><th>عملیات</th></tr></thead>
                    <tbody id="backupTableBody"></tbody>
                </table>
            </div>
        </div>
        <div class="settings-row" style="margin-top:12px;">
            <button class="btn btn-primary" id="saveSettingsBtn">💾 ذخیره تنظیمات</button>
        </div>
    </div>
</div>

<!-- ===== LOGS MODAL ===== -->
<div class="modal-overlay" id="logsModal">
    <div class="modal-card">
        <button class="close-modal" id="logsCloseBtn">✕</button>
        <h3 style="margin-bottom:12px;color:var(--text-primary);">📋 گزارش فعالیت‌ها</h3>
        <div class="log-table-wrap">
            <table>
                <thead><tr><th>#</th><th>دام</th><th>عملیات</th><th>فیلد</th><th>مقدار قدیم</th><th>مقدار جدید</th><th>تاریخ</th></tr></thead>
                <tbody id="logTableBody"></tbody>
            </table>
        </div>
        <div style="margin-top:10px;text-align:center;">
            <button class="btn btn-outline" id="loadMoreLogsBtn">بارگذاری بیشتر</button>
        </div>
    </div>
</div>

<script src="jquery-3.6.0.min.js"></script>
<script src="jquery.dataTables.min.js"></script>
<script src="xlsx.full.min.js"></script>
<script>
// ============================================================
//  STATE
// ============================================================
let allRecords = [];
let imageMap = {};
let imageCounts = {};
let dataTable = null;
let editingId = null;
let logOffset = 0;
const LOG_LIMIT = 50;

function api(action, data = {}) {
    data.action = action;
    return $.ajax({
        url: window.location.href,
        method: 'POST',
        data: data,
        dataType: 'json',
        timeout: 30000
    });
}

function calculateAgeFromDate(birthDate) {
    if (!birthDate) return null;
    const parts = birthDate.split('/');
    if (parts.length !== 3) return null;
    const year = parseInt(parts[0]), month = parseInt(parts[1]), day = parseInt(parts[2]);
    if (isNaN(year) || isNaN(month) || isNaN(day)) return null;
    const now = new Date();
    const persian = new Intl.DateTimeFormat('fa-IR', {year:'numeric', month:'numeric', day:'numeric'}).format(now);
    const nowParts = persian.split('/');
    const nowYear = parseInt(nowParts[0]), nowMonth = parseInt(nowParts[1]), nowDay = parseInt(nowParts[2]);
    let age = nowYear - year;
    if (nowMonth < month || (nowMonth === month && nowDay < day)) age--;
    return age;
}

// ============================================================
//  LOAD RECORDS
// ============================================================
async function loadRecords() {
    try {
        const res = await api('get_records');
        if (!res.success) {
            alert('خطا: ' + (res.error || 'Unknown'));
            return;
        }
        allRecords = res.data || [];
        imageMap = res.images || {};
        imageCounts = {};
        for (const id in imageMap) {
            imageCounts[id] = Object.keys(imageMap[id]).length;
        }
        renderTable();
        updateStats();
        loadSettings();
        loadBackups();
    } catch (e) {
        console.error(e);
        alert('خطا در بارگذاری داده‌ها: ' + e.message);
    }
}

async function loadSettings() {
    try {
        const res = await api('get_settings');
        if (res.success) {
            const settings = res.data || {};
            if (settings.page_length) $('#pageLengthSelect, #settingPageLength').val(settings.page_length);
            if (settings.font_size) {
                $('#fontSizeSelect, #settingFontSize').val(settings.font_size);
                document.documentElement.style.setProperty('--font-size', settings.font_size + 'px');
            }
            if (settings.birth_column) $('#settingBirthCol').val(settings.birth_column);
            if (settings.show_row_num !== undefined) $('#settingShowRowNum').val(settings.show_row_num);
            if (settings.theme) {
                if (settings.theme === 'dark') {
                    dark = true;
                    document.documentElement.setAttribute('data-theme', 'dark');
                    $('#themeToggle').html('☀️ <span>روشن</span>');
                } else {
                    dark = false;
                    document.documentElement.removeAttribute('data-theme');
                    $('#themeToggle').html('🌙 <span>تم</span>');
                }
                $('#settingTheme').val(settings.theme || 'light');
            }
            populateBirthColumns(settings.birth_column);
        }
    } catch(e) {}
}

function populateBirthColumns(selected) {
    const cols = new Set();
    for (const rec of allRecords) {
        for (const key of Object.keys(rec)) {
            if (!['id','body','type','bahar_band','birth_date','age','data','created_at','updated_at'].includes(key)) {
                cols.add(key);
            }
        }
        if (rec.data && typeof rec.data === 'object') {
            for (const key of Object.keys(rec.data)) {
                cols.add(key);
            }
        }
    }
    cols.add('birth_date');
    const select = $('#settingBirthCol');
    select.empty();
    for (const col of cols) {
        select.append(`<option value="${col}">${col}</option>`);
    }
    if (selected && cols.has(selected)) select.val(selected);
}

function saveSettings() {
    const settings = {
        page_length: $('#settingPageLength').val(),
        font_size: $('#settingFontSize').val(),
        theme: $('#settingTheme').val(),
        birth_column: $('#settingBirthCol').val(),
        show_row_num: $('#settingShowRowNum').val()
    };
    api('save_settings', { settings: JSON.stringify(settings) }).then(() => {
        alert('تنظیمات ذخیره شد');
        // Apply settings immediately without reload
        document.documentElement.style.setProperty('--font-size', settings.font_size + 'px');
        if (settings.theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            $('#themeToggle').html('☀️ <span>روشن</span>');
        } else {
            document.documentElement.removeAttribute('data-theme');
            $('#themeToggle').html('🌙 <span>تم</span>');
        }
        // Reload table with new page length and row num
        renderTable();
    });
}

function renderTable() {
    if ($.fn.DataTable.isDataTable('#mainTable')) {
        $('#mainTable').DataTable().destroy();
    }
    $('#mainTable thead').empty();
    $('#mainTable tbody').empty();

    const data = allRecords.map((rec) => {
        const row = { id: rec.id };
        for (const key of Object.keys(rec)) {
            if (key !== 'data') row[key] = rec[key] || '';
        }
        if (rec.data && typeof rec.data === 'object') {
            for (const key of Object.keys(rec.data)) {
                if (!row[key]) row[key] = rec.data[key] || '';
            }
        }
        return row;
    });

    const extraKeys = new Set();
    for (const rec of data) {
        for (const key of Object.keys(rec)) {
            if (!['id','body','birth_date','type','bahar_band','age','created_at','updated_at'].includes(key)) {
                extraKeys.add(key);
            }
        }
    }

    const showRowNum = $('#settingShowRowNum').val() !== '0';
    const columns = [];
    if (showRowNum) {
        columns.push({ title: '#', data: null, render: (d, type, row, meta) => meta.row + 1 });
    }
    columns.push({
        title: 'تصاویر',
        data: null,
        render: function(d, type, row) {
            const id = row.id;
            const count = imageCounts[id] || 0;
            let status = 'بدون', cls = 'none';
            if (count === 3) { status = 'کامل'; cls = 'full'; }
            else if (count > 0) { status = 'ناقص'; cls = 'partial'; }
            let dots = '';
            for (let i = 1; i <= 3; i++) {
                const exists = imageMap[id] && imageMap[id][i];
                dots += `<span class="img-dot ${exists?'exists':'missing'}">${exists?'✓':'✕'}</span>`;
            }
            return dots + ' <span class="cell-status ' + cls + '">' + status + '</span>';
        }
    });
    columns.push({ title: 'بدن', data: 'body', defaultContent: '' });
    columns.push({ title: 'تاریخ تولد', data: 'birth_date', defaultContent: '' });
    columns.push({ title: 'نوع', data: 'type', defaultContent: '' });
    columns.push({ title: 'بهاربند', data: 'bahar_band', defaultContent: '' });
    columns.push({ title: 'سن', data: 'age', defaultContent: '' });

    for (const key of extraKeys) {
        columns.push({ title: key, data: key, defaultContent: '' });
    }

    columns.push({
        title: 'عملیات',
        data: null,
        orderable: false,
        render: function(d, type, row) {
            return `<div class="col-action">
                <button class="btn btn-primary btn-sm edit-btn" data-id="${row.id}">✏️</button>
                <button class="btn btn-outline btn-sm view-btn" data-id="${row.id}">📋</button>
            </div>`;
        }
    });
    columns.push({ data: 'id', visible: false });

    const pageLen = parseInt($('#pageLengthSelect').val()) || 25;
    dataTable = $('#mainTable').DataTable({
        data: data,
        columns: columns,
        pageLength: pageLen,
        lengthMenu: [[10,25,50,100],[10,25,50,100]],
        order: [[0,'asc']],
        destroy: true,
        language: {
            search: 'جستجو:',
            lengthMenu: 'نمایش _MENU_ ردیف',
            info: 'نمایش _START_ تا _END_ از _TOTAL_ رکورد',
            infoEmpty: 'هیچ رکوردی موجود نیست',
            infoFiltered: '(فیلتر شده از _MAX_ رکورد)',
            paginate: { first: 'ابتدا', previous: 'قبلی', next: 'بعدی', last: 'انتها' }
        },
        drawCallback: function() {
            $('.edit-btn').off('click').on('click', function(e) {
                e.stopPropagation();
                const id = $(this).data('id');
                openEditModal(id);
            });
            $('.view-btn').off('click').on('click', function(e) {
                e.stopPropagation();
                const id = $(this).data('id');
                openViewModal(id);
            });
        }
    });

    $('#searchInput').off('input').on('input', function() {
        if (dataTable) dataTable.search($(this).val()).draw();
    });

    $('#pageLengthSelect').off('change').on('change', function() {
        if (dataTable) dataTable.page.len(parseInt($(this).val())).draw();
    });

    $('#fontSizeSelect').off('change').on('change', function() {
        document.documentElement.style.setProperty('--font-size', $(this).val() + 'px');
    });

    $('#mainTable tbody').off('click').on('click', 'tr', function() {
        const d = dataTable.row(this).data();
        if (d && d.id) openEditModal(d.id);
    });

    updateStats();
}

async function updateStats() {
    try {
        const res = await api('get_stats');
        if (res.success) {
            document.getElementById('totalCount').textContent = res.total;
            document.getElementById('fullCount').textContent = res.full;
            document.getElementById('partialCount').textContent = res.partial;
            document.getElementById('noneCount').textContent = res.none;
        }
    } catch(e) {}
}

// ============================================================
//  MODAL
// ============================================================
function openEditModal(id) {
    openViewModal(id, true);
}

function openViewModal(id, editMode = false) {
    const rec = allRecords.find(r => r.id === id);
    if (!rec) return;
    editingId = id;
    const body = rec.body || 'بدون کد';
    const age = rec.age !== null && rec.age !== undefined ? rec.age : calculateAgeFromDate(rec.birth_date);

    // Image
    const imgs = imageMap[id] || {};
    const img1 = imgs[1] || '';
    const infoImage = document.getElementById('infoImage');
    if (infoImage) {
        infoImage.src = img1 || '';
        infoImage.alt = img1 ? 'تصویر' : 'بدون تصویر';
    }

    // Info card
    const infoCard = document.getElementById('infoCard');
    if (infoCard) {
        infoCard.innerHTML = `
            <div class="item"><span class="label">کد</span> <span class="value">${rec.body || '-'}</span></div>
            <div class="item"><span class="label">تاریخ تولد</span> <span class="value">${rec.birth_date || '-'}</span></div>
            <div class="item"><span class="label">سن</span> <span class="value age-badge">${age !== null && age !== undefined ? age + ' سال' : '-'}</span></div>
            <div class="item"><span class="label">نوع</span> <span class="value">${rec.type || '-'}</span></div>
            <div class="item"><span class="label">بهاربند</span> <span class="value">${rec.bahar_band || '-'}</span></div>
            <div class="item"><span class="label">پدر</span> <span class="value">${rec.father || '-'}</span></div>
            <div class="item"><span class="label">مادر</span> <span class="value">${rec.mother || '-'}</span></div>
            <div class="item"><span class="label">جنسیت</span> <span class="value">${rec.gender || '-'}</span></div>
            <div class="item"><span class="label">روزهای باز</span> <span class="value">${rec.open_days || '-'}</span></div>
            <div class="item"><span class="label">تاریخ ثبت</span> <span class="value">${rec.register_date || '-'}</span></div>
            <div class="item"><span class="label">ساعت</span> <span class="value">${rec.register_time || '-'}</span></div>
        `;
    }

    // Form fields
    const allFields = rec.data || {};
    allFields.body = rec.body;
    allFields.birth_date = rec.birth_date;
    allFields.type = rec.type;
    allFields.bahar_band = rec.bahar_band;
    allFields.age = age;
    delete allFields.id;
    delete allFields.created_at;
    delete allFields.updated_at;
    delete allFields.data;

    const formFields = document.getElementById('formFields');
    if (formFields) {
        let html = '';
        for (const [key, value] of Object.entries(allFields)) {
            html += `<div class="form-group"><label>${key}</label><input type="text" name="${key}" value="${value||''}" /></div>`;
        }
        formFields.innerHTML = html;
    }

    // Images preview
    for (let i = 1; i <= 3; i++) {
        const preview = document.getElementById(`preview${i}`);
        if (preview) {
            const imgData = imgs[i] || '';
            if (imgData) {
                preview.innerHTML = `<img src="${imgData}" style="width:100%;height:100%;object-fit:cover;border-radius:8px;">`;
                preview.className = 'preview';
            } else {
                preview.innerHTML = 'بدون';
                preview.className = 'preview-placeholder';
            }
        }
        const input = document.getElementById(`imgInput${i}`);
        if (input) input.value = '';
    }

    const title = document.getElementById('modalTitle');
    if (title) {
        title.textContent = (editMode ? '✏️ ویرایش' : '📋 شناسنامه') + ' دام - ' + body;
    }
    const overlay = document.getElementById('modalOverlay');
    if (overlay) overlay.classList.add('active');
}

function closeModal() {
    const overlay = document.getElementById('modalOverlay');
    if (overlay) overlay.classList.remove('active');
    editingId = null;
}

async function saveEdit() {
    if (!editingId) return;
    const form = document.getElementById('editForm');
    const inputs = form.querySelectorAll('input[type="text"]');
    const data = { id: editingId };
    for (const inp of inputs) {
        data[inp.name] = inp.value;
    }
    for (let i = 1; i <= 3; i++) {
        const input = document.getElementById(`imgInput${i}`);
        if (input && input.files && input.files.length > 0) {
            const file = input.files[0];
            const reader = new FileReader();
            const imgData = await new Promise((resolve) => {
                reader.onload = (e) => resolve(e.target.result);
                reader.readAsDataURL(file);
            });
            await api('save_image', {
                livestock_id: editingId,
                image_index: i,
                image_data: imgData
            });
        }
    }
    try {
        const res = await api('save_record', data);
        if (res.success) {
            alert(res.message);
            closeModal();
            loadRecords();
        } else {
            alert('خطا: ' + (res.error || 'Unknown'));
        }
    } catch(e) { alert('خطا در ذخیره'); }
}

async function deleteRecord() {
    if (!editingId) return;
    if (!confirm('حذف شود؟')) return;
    try {
        const res = await api('delete_record', { id: editingId });
        if (res.success) {
            alert(res.message);
            closeModal();
            loadRecords();
        } else alert('خطا: ' + (res.error || ''));
    } catch(e) { alert('خطا'); }
}

// Delete image
$(document).on('click', '.delete-img', async function() {
    const idx = $(this).data('index');
    if (!editingId) return;
    if (!confirm(`تصویر ${idx} حذف شود؟`)) return;
    const res = await api('delete_image', { livestock_id: editingId, image_index: idx });
    if (res.success) {
        alert('تصویر حذف شد');
        const preview = document.getElementById(`preview${idx}`);
        if (preview) {
            preview.innerHTML = 'بدون';
            preview.className = 'preview-placeholder';
        }
        loadRecords();
    } else {
        alert('خطا: ' + (res.error || ''));
    }
});

// Image preview on file select
$(document).on('change', '#imgInput1, #imgInput2, #imgInput3', function() {
    const idx = this.id.replace('imgInput', '');
    const preview = document.getElementById(`preview${idx}`);
    if (preview && this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.innerHTML = `<img src="${e.target.result}" style="width:100%;height:100%;object-fit:cover;border-radius:8px;">`;
            preview.className = 'preview';
        };
        reader.readAsDataURL(this.files[0]);
    }
});

// ============================================================
//  UPLOAD EXCEL
// ============================================================
function handleFileUpload(file) {
    const reader = new FileReader();
    reader.onload = async (e) => {
        try {
            const data = new Uint8Array(e.target.result);
            const workbook = XLSX.read(data, { type: 'array' });
            const firstSheet = workbook.Sheets[workbook.SheetNames[0]];
            const json = XLSX.utils.sheet_to_json(firstSheet, { header: 1, defval: '', blankrows: false });
            if (json.length < 2) { alert('فایل خالی است'); return; }

            let headerIndex = -1;
            for (let i = 0; i < json.length; i++) {
                const row = json[i].map(v => String(v).trim());
                if (row.some(v => v === 'بدن' || v === 'کد دام' || v === 'کد' || v === 'body')) {
                    headerIndex = i;
                    break;
                }
            }
            if (headerIndex === -1) {
                alert('ردیف عنوان (شامل ستون "بدن") پیدا نشد');
                return;
            }

            const headers = json[headerIndex];
            const rows = json.slice(headerIndex + 1).map(r => {
                const obj = {};
                headers.forEach((h, i) => {
                    if (h) obj[String(h).trim()] = r[i] ?? '';
                });
                return obj;
            });

            function normalize(str) {
                return String(str).replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/\u200c/g,'').replace(/\s+/g,' ').trim();
            }

            const map = {
                'بدن':'body', 'کد دام':'body', 'کد':'body',
                'تاريخ زايش':'birth_date', 'تاریخ زایش':'birth_date',
                'تاريخ تولد':'birth_date', 'تاریخ تولد':'birth_date',
                'نوع دام':'type', 'نوع':'type',
                'بهاربند':'bahar_band',
                'جنسيت':'gender', 'جنسیت':'gender',
                'روزهاي باز':'open_days', 'روزهای باز':'open_days',
                'تاريخ ثبت':'register_date', 'تاریخ ثبت':'register_date',
                'ساعت ثبت':'register_time',
                'وضعيت زايمان قبلي':'pregnancy_status',
                'باركد':'barcode', 'بارکد':'barcode',
                'پلاستيكي':'plastic_tag', 'پلاستیکی':'plastic_tag',
                'فلزي':'metal_tag', 'فلزی':'metal_tag',
                'فلزي 2':'metal_tag2', 'فلزی 2':'metal_tag2',
                'ثبت':'register',
                'تاريخ توليدمثلي':'milk_production_date',
                'تاريخ خشكي':'dry_date', 'تاریخ خشکی':'dry_date',
                'تاريخ ركورد':'record_date', 'تاریخ رکورد':'record_date',
                'جمع آخرين ركوردشير':'last_milk_record',
                'شيرقبلي':'previous_milk', 'شیرقبلی':'previous_milk',
                'ركوردقبلي':'previous_record', 'رکوردقبلی':'previous_record',
                'سن به روز':'age_day',
                'فاصله از تلقيح':'insemination_distance',
                'فاصله آخرين تلقيح':'last_insemination_distance',
                'فاصله از زايش':'birth_distance', 'فاصله از زایش':'birth_distance',
                'سن تلقيح منجر به آبستني':'pregnancy_insemination_age',
                'سن زايش قبل':'previous_birth_age', 'سن زایش قبل':'previous_birth_age',
                'سريال':'serial', 'سریال':'serial'
            };

            const mappedRows = rows.map(row => {
                const newRow = {};
                Object.keys(row).forEach(key => {
                    const nk = normalize(key);
                    const eng = map[nk] || nk;
                    if (row[key] !== undefined && row[key] !== '') {
                        newRow[eng] = row[key];
                    }
                });
                return newRow;
            }).filter(r => r.body && String(r.body).trim() !== '');

            if (mappedRows.length === 0) {
                alert('هیچ ردیف معتبری با ستون "بدن" پیدا نشد');
                return;
            }

            if (allRecords.length > 0) {
                if (confirm('داده‌های موجود پاک شوند؟ (برای الحاق "لغو" بزنید)')) {
                    await api('delete_all');
                }
            }

            const res = await api('bulk_insert', { rows: JSON.stringify(mappedRows) });
            if (res.success) {
                alert(`✅ ${res.inserted} رکورد با موفقیت درج شد.` + (res.errors.length ? `\nخطاها: ${res.errors.join(', ')}` : ''));
                loadRecords();
            } else {
                alert('خطا: ' + (res.error || 'Unknown'));
            }
        } catch(err) {
            alert('خطا در خواندن فایل: ' + err.message);
        }
    };
    reader.readAsArrayBuffer(file);
}

// ============================================================
//  DELETE ALL
// ============================================================
async function deleteAll() {
    if (!confirm('همه داده‌ها حذف شوند؟')) return;
    if (!confirm('تأیید نهایی')) return;
    try {
        const res = await api('delete_all');
        if (res.success) {
            alert(res.message);
            loadRecords();
        } else {
            alert('خطا: ' + (res.error || 'Unknown'));
        }
    } catch(e) { alert('خطا در حذف: ' + e.message); }
}

// ============================================================
//  BACKUP
// ============================================================
async function loadBackups() {
    try {
        const res = await api('list_backups');
        if (res.success) {
            const html = res.data.map((b, i) => `
                <tr>
                    <td>${i+1}</td>
                    <td>${b.filename}</td>
                    <td>${(b.filesize / 1024).toFixed(2)} KB</td>
                    <td>${b.created_at}</td>
                    <td><button class="btn btn-sm btn-primary restore-backup" data-id="${b.id}">بازیابی</button></td>
                </tr>
            `).join('');
            document.getElementById('backupTableBody').innerHTML = html;
            $('.restore-backup').off('click').on('click', function() {
                const id = $(this).data('id');
                if (confirm('بازیابی این بک‌آپ؟')) {
                    api('restore_backup', { id: id }).then(res => {
                        if (res.success) { alert(res.message); loadRecords(); }
                        else alert('خطا: ' + (res.error || ''));
                    });
                }
            });
        }
    } catch(e) {}
}

async function createBackup() {
    const res = await api('backup');
    if (res.success) { alert(res.message); loadBackups(); }
    else alert('خطا: ' + (res.error || ''));
}

async function uploadBackupFile() {
    const fileInput = document.getElementById('backupUploadInput');
    if (!fileInput.files || !fileInput.files[0]) {
        alert('لطفاً فایل بک‌آپ را انتخاب کنید');
        return;
    }
    const formData = new FormData();
    formData.append('backup_file', fileInput.files[0]);
    formData.append('action', 'upload_backup');
    try {
        const res = await $.ajax({
            url: window.location.href,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        });
        if (res.success) { alert(res.message); loadBackups(); }
        else alert('خطا: ' + (res.error || ''));
    } catch(e) { alert('خطا: ' + e.message); }
}

// ============================================================
//  LOGS
// ============================================================
async function loadLogs(append = false) {
    try {
        const res = await api('get_logs', { limit: LOG_LIMIT, offset: logOffset });
        if (res.success) {
            const logs = res.data;
            const html = logs.map(log => `
                <tr>
                    <td>${log.id}</td>
                    <td>${log.livestock_id || '-'}</td>
                    <td>${log.action}</td>
                    <td>${log.field_name || '-'}</td>
                    <td>${(log.old_value || '').substring(0, 30)}</td>
                    <td>${(log.new_value || '').substring(0, 30)}</td>
                    <td>${log.created_at}</td>
                </tr>
            `).join('');
            if (append) {
                $('#logTableBody').append(html);
            } else {
                $('#logTableBody').html(html);
            }
            logOffset += logs.length;
            if (logs.length < LOG_LIMIT) {
                $('#loadMoreLogsBtn').hide();
            } else {
                $('#loadMoreLogsBtn').show();
            }
        }
    } catch(e) { alert('خطا در بارگذاری لاگ‌ها'); }
}

// ============================================================
//  AGE CALCULATION
// ============================================================
async function previewAgeCalculation() {
    const col = $('#settingBirthCol').val();
    if (!col) { alert('لطفاً ستون تاریخ تولد را انتخاب کنید'); return; }
    const res = await api('preview_age_calc', { column: col, limit: 10 });
    if (res.success) {
        let html = '<table style="width:100%;font-size:12px;border-collapse:collapse;margin-top:6px;">';
        html += '<tr><th style="border:1px solid var(--border-color);padding:4px;">کد</th><th style="border:1px solid var(--border-color);padding:4px;">تاریخ</th><th style="border:1px solid var(--border-color);padding:4px;">سن</th></tr>';
        for (const row of res.data) {
            html += `<tr><td style="border:1px solid var(--border-color);padding:4px;">${row.body}</td><td style="border:1px solid var(--border-color);padding:4px;">${row.birth_date}</td><td style="border:1px solid var(--border-color);padding:4px;">${row.age !== null ? row.age + ' سال' : '-'}</td></tr>`;
        }
        html += '</table>';
        document.getElementById('agePreviewResult').innerHTML = html;
    } else {
        alert('خطا: ' + (res.error || ''));
    }
}

async function applyAgeCalculation() {
    const col = $('#settingBirthCol').val();
    if (!col) { alert('لطفاً ستون تاریخ تولد را انتخاب کنید'); return; }
    if (!confirm('آیا از محاسبه سن برای همه دام‌ها مطمئن هستید؟')) return;
    const res = await api('apply_age_calc', { column: col });
    if (res.success) {
        alert(`${res.updated} رکورد به‌روزرسانی شد`);
        loadRecords();
    } else {
        alert('خطا: ' + (res.error || ''));
    }
}

// ============================================================
//  TEST
// ============================================================
async function runTest() {
    try {
        const res = await api('get_records');
        if (res.success) {
            const total = res.data ? res.data.length : 0;
            const images = res.images || {};
            let imgCount = 0;
            for (const id in images) {
                imgCount += Object.keys(images[id]).length;
            }
            alert(`✅ تست موفق!\nتعداد دام‌ها: ${total}\nتعداد تصاویر ثبت شده: ${imgCount}\nاتصال به دیتابیس: برقرار`);
        } else {
            alert('❌ خطا: ' + (res.error || 'Unknown'));
        }
    } catch(e) {
        alert('❌ خطا در تست: ' + e.message);
    }
}

// ============================================================
//  THEME
// ============================================================
let dark = false;
function toggleTheme() {
    dark = !dark;
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : '');
    document.querySelector('#themeToggle').innerHTML = dark ? '☀️ <span>روشن</span>' : '🌙 <span>تم</span>';
    $('#settingTheme').val(dark ? 'dark' : 'light');
}

// ============================================================
//  FILTER BY SUMMARY
// ============================================================
function filterByStatus(status) {
    if (!dataTable) return;
    dataTable.column(1).search('');
    if (status === 'full') dataTable.column(1).search('کامل');
    else if (status === 'partial') dataTable.column(1).search('ناقص');
    else if (status === 'none') dataTable.column(1).search('بدون');
    else dataTable.column(1).search('');
    dataTable.draw();
}

// ============================================================
//  INIT
// ============================================================
$(document).ready(function() {
    loadRecords();

    // Upload
    $('#uploadBtn').click(() => $('#fileInput').click());
    $('#fileInput').change(function(e) {
        if (e.target.files.length > 0) {
            handleFileUpload(e.target.files[0]);
        }
        e.target.value = '';
    });

    // Delete all
    $('#deleteAllBtn').click(deleteAll);

    // Test
    $('#testBtn').click(runTest);

    // Theme
    $('#themeToggle').click(toggleTheme);

    // Settings Modal
    $('#settingsBtn').click(function() {
        $('#settingsModal').addClass('active');
        loadBackups();
        populateBirthColumns($('#settingBirthCol').val());
    });
    $('#settingsCloseBtn, #settingsModal').click(function(e) {
        if (e.target === this || e.target.id === 'settingsCloseBtn') {
            $('#settingsModal').removeClass('active');
        }
    });

    // Save Settings
    $('#saveSettingsBtn').click(saveSettings);

    // Backup
    $('#backupBtn').click(createBackup);
    $('#uploadBackupBtn').click(uploadBackupFile);

    // Age preview
    $('#previewAgeBtn').click(previewAgeCalculation);
    $('#applyAgeBtn').click(applyAgeCalculation);

    // Logs Modal
    $('#logsBtn').click(function() {
        logOffset = 0;
        $('#logTableBody').empty();
        $('#loadMoreLogsBtn').show();
        $('#logsModal').addClass('active');
        loadLogs(false);
    });
    $('#logsCloseBtn, #logsModal').click(function(e) {
        if (e.target === this || e.target.id === 'logsCloseBtn') {
            $('#logsModal').removeClass('active');
        }
    });
    $('#loadMoreLogsBtn').click(function() {
        loadLogs(true);
    });

    // Filter by summary items
    $('.stat-item').click(function() {
        const filter = $(this).data('filter');
        filterByStatus(filter);
    });

    // Modal for edit/view
    $('#modalCloseBtn, #cancelEditBtn, #modalOverlay').click(function(e) {
        if (e.target === this || e.target.id === 'modalCloseBtn' || e.target.id === 'cancelEditBtn') {
            closeModal();
        }
    });
    $('#editForm').submit(function(e) { e.preventDefault(); saveEdit(); });
    $('#deleteRecordBtn').click(deleteRecord);

    console.log('🚀 سیستم راه‌اندازی شد!');
});
</script>
</body>
</html>