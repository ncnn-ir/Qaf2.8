<?php
// ============================================================
//  فعال‌سازی نمایش خطاها (برای عیب‌یابی)
// ============================================================
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ============================================================
//  1.  DATABASE CONFIGURATION
// ============================================================
$host = 'localhost';
$dbname = 'mashahi8_1';
$username = 'mashahi8_1';
$password = 'Enekas4481$$';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ============================================================
    //  2.  AUTO-CREATE/UPDATE TABLES
    // ============================================================
    //  ایجاد جدول اصلی اگر وجود نداشته باشد
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `body` VARCHAR(20) NOT NULL UNIQUE,
        `type` VARCHAR(50) DEFAULT NULL,
        `bahar_band` VARCHAR(50) DEFAULT NULL,
        `birth_date` VARCHAR(10) DEFAULT NULL,
        `data` LONGTEXT DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    //  بررسی و اضافه کردن ستون‌های缺失
    $columns = $pdo->query("SHOW COLUMNS FROM livestock")->fetchAll(PDO::FETCH_COLUMN);
    $required = ['body', 'type', 'bahar_band', 'birth_date', 'data'];
    foreach ($required as $col) {
        if (!in_array($col, $columns)) {
            if ($col == 'body') {
                $pdo->exec("ALTER TABLE livestock ADD COLUMN body VARCHAR(20) NOT NULL UNIQUE");
            } elseif ($col == 'data') {
                $pdo->exec("ALTER TABLE livestock ADD COLUMN data LONGTEXT DEFAULT NULL");
            } else {
                $pdo->exec("ALTER TABLE livestock ADD COLUMN $col VARCHAR(50) DEFAULT NULL");
            }
        }
    }

    //  جداول تصاویر و لاگ و تنظیمات
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_images` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) NOT NULL,
        `image_index` TINYINT(1) NOT NULL,
        `image_data` LONGTEXT NOT NULL,
        `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_logs` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) NOT NULL,
        `field_name` VARCHAR(100) NOT NULL,
        `old_value` TEXT DEFAULT NULL,
        `new_value` TEXT DEFAULT NULL,
        `action` VARCHAR(50) NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_settings` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `user_id` VARCHAR(100) DEFAULT 'default',
        `column_order` TEXT NOT NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

} catch (PDOException $e) {
    die("خطا در اتصال یا ساخت جداول: " . $e->getMessage());
}

// ============================================================
//  3.  AJAX HANDLERS
// ============================================================
$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');

// ------------------------------------------------------------
//  دریافت تمام رکوردها
// ------------------------------------------------------------
if ($action == 'get_records') {
    $stmt = $pdo->query("SELECT * FROM livestock ORDER BY id DESC");
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($records as &$rec) {
        $rec['data'] = json_decode($rec['data'], true);
        if (!$rec['data']) $rec['data'] = [];
        $rec = array_merge($rec, $rec['data']);
    }
    echo json_encode(['success' => true, 'data' => $records]);
    exit;
}

// ------------------------------------------------------------
//  دریافت یک رکورد
// ------------------------------------------------------------
if ($action == 'get_record') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($record) {
        $record['data'] = json_decode($record['data'], true);
        if (!$record['data']) $record['data'] = [];
        $record = array_merge($record, $record['data']);
    }
    $imgStmt = $pdo->prepare("SELECT * FROM livestock_images WHERE livestock_id = ? ORDER BY image_index");
    $imgStmt->execute([$id]);
    $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $record, 'images' => $images]);
    exit;
}

// ------------------------------------------------------------
//  ذخیره رکورد
// ------------------------------------------------------------
if ($action == 'save_record') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $allData = $_POST;
    unset($allData['action'], $allData['id']);
    
    $mainFields = ['body', 'type', 'bahar_band', 'birth_date'];
    $mainData = [];
    foreach ($mainFields as $field) {
        if (isset($allData[$field])) {
            $mainData[$field] = $allData[$field];
        }
    }
    $jsonData = $allData;
    foreach ($mainFields as $field) {
        unset($jsonData[$field]);
    }
    $jsonString = json_encode($jsonData, JSON_UNESCAPED_UNICODE);
    
    if ($id > 0) {
        // به‌روزرسانی
        $oldStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $oldStmt->execute([$id]);
        $oldRecord = $oldStmt->fetch(PDO::FETCH_ASSOC);
        $oldData = json_decode($oldRecord['data'], true);
        if (!$oldData) $oldData = [];
        $oldFull = array_merge($oldRecord, $oldData);
        
        $sql = "UPDATE livestock SET 
                body = :body, 
                type = :type, 
                bahar_band = :bahar_band, 
                birth_date = :birth_date,
                data = :data
                WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':body' => $mainData['body'] ?? null,
            ':type' => $mainData['type'] ?? null,
            ':bahar_band' => $mainData['bahar_band'] ?? null,
            ':birth_date' => $mainData['birth_date'] ?? null,
            ':data' => $jsonString,
            ':id' => $id
        ]);
        
        $newStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $newStmt->execute([$id]);
        $newRecord = $newStmt->fetch(PDO::FETCH_ASSOC);
        $newData = json_decode($newRecord['data'], true);
        if (!$newData) $newData = [];
        $newFull = array_merge($newRecord, $newData);
        
        foreach ($newFull as $key => $value) {
            if (in_array($key, ['id', 'created_at', 'updated_at', 'data'])) continue;
            $oldVal = $oldFull[$key] ?? null;
            if ($oldVal != $value) {
                $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, old_value, new_value, action) VALUES (?, ?, ?, ?, 'update')");
                $logStmt->execute([$id, $key, $oldVal, $value]);
            }
        }
        echo json_encode(['success' => true, 'message' => 'به‌روزرسانی شد', 'id' => $id]);
    } else {
        // درج جدید
        $sql = "INSERT INTO livestock (body, type, bahar_band, birth_date, data) 
                VALUES (:body, :type, :bahar_band, :birth_date, :data)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':body' => $mainData['body'] ?? null,
            ':type' => $mainData['type'] ?? null,
            ':bahar_band' => $mainData['bahar_band'] ?? null,
            ':birth_date' => $mainData['birth_date'] ?? null,
            ':data' => $jsonString
        ]);
        $newId = $pdo->lastInsertId();
        
        $newStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $newStmt->execute([$newId]);
        $newRecord = $newStmt->fetch(PDO::FETCH_ASSOC);
        $newData = json_decode($newRecord['data'], true);
        if (!$newData) $newData = [];
        $newFull = array_merge($newRecord, $newData);
        foreach ($newFull as $key => $value) {
            if (in_array($key, ['id', 'created_at', 'updated_at', 'data'])) continue;
            $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, new_value, action) VALUES (?, ?, ?, 'insert')");
            $logStmt->execute([$newId, $key, $value]);
        }
        echo json_encode(['success' => true, 'message' => 'ثبت شد', 'id' => $newId]);
    }
    exit;
}

// ------------------------------------------------------------
//  حذف رکورد
// ------------------------------------------------------------
if ($action == 'delete_record') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    $data = json_decode($record['data'], true);
    if (!$data) $data = [];
    $full = array_merge($record, $data);
    foreach ($full as $key => $value) {
        if (in_array($key, ['id', 'created_at', 'updated_at', 'data'])) continue;
        $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, old_value, action) VALUES (?, ?, ?, 'delete')");
        $logStmt->execute([$id, $key, $value]);
    }
    $stmt = $pdo->prepare("DELETE FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'حذف شد']);
    exit;
}

// ------------------------------------------------------------
//  حذف تمام داده‌ها
// ------------------------------------------------------------
if ($action == 'delete_all') {
    $pdo->exec("TRUNCATE TABLE livestock_images");
    $pdo->exec("TRUNCATE TABLE livestock_logs");
    $pdo->exec("TRUNCATE TABLE livestock");
    // بازنشانی AUTO_INCREMENT
    $pdo->exec("ALTER TABLE livestock AUTO_INCREMENT = 1");
    echo json_encode(['success' => true, 'message' => 'تمام داده‌ها با موفقیت پاک شدند']);
    exit;
}

// ------------------------------------------------------------
//  ذخیره تصویر
// ------------------------------------------------------------
if ($action == 'save_image') {
    $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
    $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 1;
    $image_data = isset($_POST['image_data']) ? $_POST['image_data'] : '';
    if ($livestock_id > 0 && !empty($image_data)) {
        $delStmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
        $delStmt->execute([$livestock_id, $image_index]);
        $stmt = $pdo->prepare("INSERT INTO livestock_images (livestock_id, image_index, image_data) VALUES (?, ?, ?)");
        $stmt->execute([$livestock_id, $image_index, $image_data]);
        echo json_encode(['success' => true, 'message' => 'تصویر ذخیره شد']);
    } else {
        echo json_encode(['success' => false, 'message' => 'اطلاعات نامعتبر']);
    }
    exit;
}

// ------------------------------------------------------------
//  حذف تصویر
// ------------------------------------------------------------
if ($action == 'delete_image') {
    $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
    $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 0;
    $stmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
    $stmt->execute([$livestock_id, $image_index]);
    echo json_encode(['success' => true, 'message' => 'تصویر حذف شد']);
    exit;
}

// ------------------------------------------------------------
//  ذخیره ترتیب ستون‌ها
// ------------------------------------------------------------
if ($action == 'save_column_order') {
    $column_order = isset($_POST['column_order']) ? $_POST['column_order'] : '';
    $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : 'default';
    $stmt = $pdo->prepare("INSERT INTO livestock_settings (user_id, column_order) VALUES (?, ?) ON DUPLICATE KEY UPDATE column_order = ?");
    $stmt->execute([$user_id, $column_order, $column_order]);
    echo json_encode(['success' => true]);
    exit;
}

// ------------------------------------------------------------
//  دریافت ترتیب ستون‌ها
// ------------------------------------------------------------
if ($action == 'get_column_order') {
    $user_id = isset($_GET['user_id']) ? $_GET['user_id'] : 'default';
    $stmt = $pdo->prepare("SELECT column_order FROM livestock_settings WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'order' => $result ? $result['column_order'] : '']);
    exit;
}

// ------------------------------------------------------------
//  آمار
// ------------------------------------------------------------
if ($action == 'get_stats') {
    $total = $pdo->query("SELECT COUNT(*) FROM livestock")->fetchColumn();
    $full = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) = 3")->rowCount();
    $partial = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) BETWEEN 1 AND 2")->rowCount();
    $none = $total - $full - $partial;
    echo json_encode(['success' => true, 'total' => $total, 'full' => $full, 'partial' => $partial, 'none' => $none]);
    exit;
}

// ------------------------------------------------------------
//  تست کامل سیستم
// ------------------------------------------------------------
if ($action == 'full_test') {
    $results = [];
    // 1. PHP version
    $results['php_version'] = phpversion();
    
    // 2. Database connection
    try {
        $pdo->query("SELECT 1");
        $results['db_connection'] = 'OK';
    } catch (Exception $e) {
        $results['db_connection'] = 'FAIL: ' . $e->getMessage();
    }
    
    // 3. Tables and columns
    $tables = ['livestock', 'livestock_images', 'livestock_logs', 'livestock_settings'];
    $tableStatus = [];
    foreach ($tables as $table) {
        $exists = $pdo->query("SHOW TABLES LIKE '$table'")->rowCount() > 0;
        $tableStatus[$table] = $exists ? 'موجود' : 'وجود ندارد';
        if ($exists && $table == 'livestock') {
            $cols = $pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
            $requiredCols = ['body', 'type', 'bahar_band', 'birth_date', 'data'];
            foreach ($requiredCols as $col) {
                if (!in_array($col, $cols)) {
                    $tableStatus[$table . '_col_' . $col] = 'Missing';
                } else {
                    $tableStatus[$table . '_col_' . $col] = 'OK';
                }
            }
        }
    }
    $results['tables'] = $tableStatus;
    
    // 4. File permissions (check if current directory is writable)
    $results['dir_writable'] = is_writable(__DIR__) ? 'OK' : 'NOT writable';
    $results['file_permissions'] = substr(sprintf('%o', fileperms(__FILE__)), -4);
    
    // 5. Library checks (JS)
    $results['libraries'] = [
        'jQuery' => 'loaded',
        'DataTables' => 'loaded',
        'XLSX' => 'loaded',
        'Sortable' => 'loaded'
    ];
    
    echo json_encode(['success' => true, 'results' => $results]);
    exit;
}

// ============================================================
//  4.  FRONTEND
// ============================================================
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت جامع دام</title>
    
    <!-- کتابخانه‌های محلی -->
    <link rel="stylesheet" href="jquery.dataTables.min.css">
    <script src="jquery-3.6.0.min.js"></script>
    <script src="jquery.dataTables.min.js"></script>
    <script src="xlsx.full.min.js"></script>
    <script src="Sortable.min.js"></script>
    
    <style>
        /* ... (همان استایل‌های قبلی) ... */
        :root {
            --bg-body: #f0f4f8;
            --bg-card: #ffffff;
            --bg-table-header: #e8edf3;
            --bg-table-stripe: #f7fafc;
            --bg-table-hover: #e2ebf5;
            --text-primary: #1a2332;
            --text-muted: #5a6c7d;
            --border-color: #d0d8e3;
            --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --radius: 16px;
            --radius-sm: 10px;
            --accent: #2a6fdb;
            --accent-hover: #1a5bbf;
            --badge-green: #22b573;
            --badge-yellow: #f5b342;
            --badge-red: #e85a5a;
            --input-bg: #ffffff;
            --modal-bg: rgba(0,0,0,0.5);
            --transition: 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        [data-theme="dark"] {
            --bg-body: #0d1421;
            --bg-card: #1a2537;
            --bg-table-header: #253040;
            --bg-table-stripe: #16202f;
            --bg-table-hover: #2a3a50;
            --text-primary: #eef2f7;
            --text-muted: #9aabbf;
            --border-color: #2f4055;
            --shadow: 0 4px 20px rgba(0,0,0,0.4);
            --input-bg: #0d1421;
            --modal-bg: rgba(0,0,0,0.7);
            --accent: #4a8af4;
            --accent-hover: #6aa5ff;
        }
        
        * { margin:0; padding:0; box-sizing:border-box; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        body { background:var(--bg-body); color:var(--text-primary); padding:16px; transition: background 0.3s, color 0.3s; min-height:100vh; }
        .container { max-width:1600px; margin:0 auto; }
        
        .header {
            display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
            gap:12px; margin-bottom:20px; padding:16px 24px;
            background:var(--bg-card); border-radius:var(--radius); box-shadow:var(--shadow);
        }
        .header h1 { font-size:1.5rem; font-weight:700; display:flex; align-items:center; gap:10px; }
        .header h1 span { color:var(--accent); }
        .header-actions { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
        
        .btn {
            padding:8px 18px; border:none; border-radius:var(--radius-sm); font-size:0.85rem;
            font-weight:600; cursor:pointer; transition:all var(--transition);
            display:inline-flex; align-items:center; gap:8px;
            background:var(--bg-table-header); color:var(--text-primary);
            white-space:nowrap;
        }
        .btn-primary { background:var(--accent); color:#fff; }
        .btn-primary:hover { background:var(--accent-hover); transform:translateY(-2px); }
        .btn-success { background:var(--badge-green); color:#fff; }
        .btn-success:hover { background:#1a9e62; }
        .btn-danger { background:var(--badge-red); color:#fff; }
        .btn-danger:hover { background:#d14a4a; }
        .btn-outline { background:transparent; border:2px solid var(--border-color); }
        .btn-outline:hover { background:var(--border-color); }
        .btn-test { background:#8b5cf6; color:#fff; }
        .btn-test:hover { background:#7c3aed; }
        .btn-warning { background:#f59e0b; color:#fff; }
        .btn-warning:hover { background:#d97706; }
        
        .theme-toggle {
            background:var(--bg-table-header); border:none; border-radius:30px;
            padding:8px 16px; font-size:0.9rem; cursor:pointer;
            color:var(--text-primary); display:flex; align-items:center; gap:8px;
            transition:all var(--transition);
        }
        .theme-toggle:hover { background:var(--border-color); }
        
        .stats {
            display:flex; flex-wrap:wrap; gap:10px 24px; padding:12px 20px;
            background:var(--bg-card); border-radius:var(--radius); box-shadow:var(--shadow);
            margin-bottom:16px; font-size:0.9rem;
        }
        .stats .stat-item {
            display:flex; align-items:center; gap:6px;
            padding:4px 14px 4px 10px;
            border-radius:30px;
            background:var(--bg-table-stripe);
            cursor:pointer;
            transition:all var(--transition);
        }
        .stats .stat-item:hover { background:var(--bg-table-hover); transform:scale(1.02); }
        .stats .stat-item .num { font-weight:700; color:var(--accent); font-size:1.1rem; }
        .stats .stat-item .badge { display:inline-block; width:14px; height:14px; border-radius:50%; margin-left:4px; }
        .badge.green { background:var(--badge-green); }
        .badge.yellow { background:var(--badge-yellow); }
        .badge.red { background:var(--badge-red); }
        .badge.blue { background:var(--accent); }
        
        .filter-badges {
            display:flex; flex-wrap:wrap; gap:8px; margin-bottom:12px;
        }
        .filter-badges .badge-btn {
            padding:6px 18px; border-radius:30px; border:2px solid var(--border-color);
            background:var(--bg-card); color:var(--text-primary); cursor:pointer;
            transition:all 0.2s; font-size:0.8rem; font-weight:600;
        }
        .filter-badges .badge-btn:hover { border-color:var(--accent); }
        .filter-badges .badge-btn.active { background:var(--accent); color:#fff; border-color:var(--accent); }
        .filter-badges .badge-btn .count { background:var(--bg-table-header); padding:0 8px; border-radius:12px; margin-right:4px; }
        .filter-badges .badge-btn.active .count { background:rgba(255,255,255,0.2); color:#fff; }
        
        .table-wrapper {
            background:var(--bg-card); border-radius:var(--radius); box-shadow:var(--shadow);
            padding:8px 4px 0 4px;
            overflow-x:auto;
            position:relative;
        }
        .table-wrapper table.dataTable {
            font-size:0.8rem;
            width:100% !important;
        }
        .table-wrapper table.dataTable thead th {
            background:var(--bg-table-header);
            color:var(--text-primary);
            padding:12px 8px;
            border-bottom:2px solid var(--border-color);
            font-weight:700;
            text-align:right;
            white-space:nowrap;
            position:sticky;
            top:0;
            z-index:10;
        }
        .table-wrapper table.dataTable tbody td {
            padding:10px 8px;
            border-bottom:1px solid var(--border-color);
            vertical-align:middle;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
            max-width:150px;
            cursor:pointer;
        }
        .table-wrapper table.dataTable tbody tr:nth-child(even) { background:var(--bg-table-stripe); }
        .table-wrapper table.dataTable tbody tr:hover { background:var(--bg-table-hover); }
        
        .img-cell {
            display:inline-flex;
            gap:5px;
            align-items:center;
            justify-content:center;
            white-space:nowrap;
        }
        .img-dot {
            width:22px; height:22px; border-radius:6px; border:1px solid var(--border-color);
            display:inline-flex;
            align-items:center; justify-content:center; font-size:0.55rem;
            font-weight:700; color:#fff; transition:0.2s;
            cursor:pointer;
        }
        .img-dot.exists { background:var(--badge-green); border-color:var(--badge-green); }
        .img-dot.exists:hover { transform:scale(1.2); }
        .img-dot.missing { background:var(--badge-red); border-color:var(--badge-red); }
        
        .cell-status {
            display:inline-block; padding:2px 12px; border-radius:20px; font-size:0.6rem;
            font-weight:700; color:#fff; text-align:center; min-width:34px;
            margin-right:4px;
        }
        .cell-status.full { background:var(--badge-green); }
        .cell-status.partial { background:var(--badge-yellow); color:#1a2332; }
        .cell-status.none { background:var(--badge-red); }
        
        .drag-handle { cursor:grab; color:var(--text-muted); font-size:0.8rem; padding:0 4px; }
        .drag-handle:active { cursor:grabbing; }
        
        .modal-overlay {
            display:none; position:fixed; top:0; left:0; width:100%; height:100%;
            background:var(--modal-bg); z-index:999; justify-content:center; align-items:center;
            padding:16px; backdrop-filter:blur(4px);
        }
        .modal-overlay.active { display:flex; }
        
        .modal {
            background:var(--bg-card); border-radius:var(--radius); max-width:860px; width:100%;
            max-height:92vh; overflow-y:auto; padding:24px 28px;
            box-shadow:0 20px 60px rgba(0,0,0,0.4); position:relative;
            animation:fadeIn 0.3s ease;
        }
        @keyframes fadeIn { from { opacity:0; transform:scale(0.95) translateY(20px); } to { opacity:1; transform:scale(1) translateY(0); } }
        
        .modal .close-modal {
            position:absolute; top:16px; left:20px; font-size:1.6rem;
            cursor:pointer; color:var(--text-muted); background:none; border:none;
            transition:color 0.2s;
        }
        .modal .close-modal:hover { color:var(--text-primary); }
        
        .modal .info-card {
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:16px 24px;
            padding:16px 20px;
            background:var(--bg-table-stripe);
            border-radius:var(--radius-sm);
            margin-bottom:16px;
            border:1px solid var(--border-color);
        }
        .modal .info-card .img-thumb {
            width:80px;
            height:80px;
            border-radius:50%;
            object-fit:cover;
            border:3px solid var(--accent);
            background:var(--bg-body);
            flex-shrink:0;
        }
        .modal .info-card .info-text {
            display:flex;
            flex-wrap:wrap;
            gap:6px 20px;
            font-size:0.9rem;
        }
        .modal .info-card .info-text .label { color:var(--text-muted); font-weight:600; }
        .modal .info-card .info-text .value { font-weight:700; }
        .modal .info-card .info-text .age-badge {
            background:var(--accent);
            color:#fff;
            padding:2px 16px;
            border-radius:30px;
            font-size:0.8rem;
        }
        
        .modal .form-grid {
            display:grid;
            grid-template-columns:repeat(auto-fill, minmax(200px, 1fr));
            gap:14px 18px;
            margin-top:4px;
        }
        .modal .form-group {
            display:flex;
            flex-direction:column;
            gap:2px;
            position:relative;
        }
        .modal .form-group label {
            font-size:0.7rem;
            font-weight:700;
            color:var(--text-muted);
            background:var(--bg-card);
            padding:0 8px;
            position:absolute;
            top:-8px;
            right:12px;
            z-index:2;
            border-radius:12px;
        }
        .modal .form-group input, .modal .form-group select {
            padding:10px 14px;
            border:2px solid var(--border-color);
            border-radius:var(--radius-sm);
            background:var(--input-bg);
            color:var(--text-primary);
            font-size:0.9rem;
            transition:border 0.2s;
            width:100%;
            outline:none;
        }
        .modal .form-group input:focus, .modal .form-group select:focus {
            border-color:var(--accent);
            box-shadow:0 0 0 3px rgba(42,111,219,0.15);
        }
        
        .modal .image-section {
            display:flex;
            flex-wrap:wrap;
            gap:16px;
            padding:16px;
            background:var(--bg-table-stripe);
            border-radius:var(--radius-sm);
            border:1px dashed var(--border-color);
            margin-top:12px;
            grid-column:1/-1;
        }
        .modal .image-section .img-item {
            flex:1 1 120px;
            display:flex;
            flex-direction:column;
            align-items:center;
            gap:6px;
        }
        .modal .image-section .img-item .preview {
            width:90px;
            height:90px;
            border-radius:var(--radius-sm);
            object-fit:cover;
            border:2px solid var(--border-color);
            cursor:pointer;
            transition:all 0.2s;
            background:var(--bg-body);
        }
        .modal .image-section .img-item .preview:hover { transform:scale(1.05); border-color:var(--accent); }
        .modal .image-section .img-item .preview-placeholder {
            width:90px; height:90px; border-radius:var(--radius-sm);
            border:2px dashed var(--border-color);
            display:flex; align-items:center; justify-content:center;
            color:var(--text-muted); font-size:0.7rem;
            background:var(--bg-body); text-align:center;
        }
        .modal .image-section .img-item input[type="file"] { width:100%; padding:4px; font-size:0.7rem; }
        .modal .image-section .img-item .delete-img {
            background:var(--badge-red); color:#fff; border:none;
            border-radius:30px; padding:2px 14px; font-size:0.65rem;
            cursor:pointer; transition:0.2s;
        }
        .modal .image-section .img-item .delete-img:hover { opacity:0.8; }
        
        .modal .form-actions {
            display:flex;
            gap:12px;
            justify-content:flex-end;
            margin-top:16px;
            padding-top:16px;
            border-top:1px solid var(--border-color);
            flex-wrap:wrap;
            grid-column:1/-1;
        }
        
        .gallery-overlay {
            display:none; position:fixed; top:0; left:0; width:100%; height:100%;
            background:rgba(0,0,0,0.85); z-index:1000; justify-content:center; align-items:center;
            padding:30px; backdrop-filter:blur(8px);
        }
        .gallery-overlay.active { display:flex; }
        .gallery-overlay .gallery-content {
            max-width:700px; width:100%; background:var(--bg-card); border-radius:var(--radius);
            padding:24px; text-align:center; position:relative; max-height:90vh; overflow-y:auto;
        }
        .gallery-overlay .gallery-content .gallery-close {
            position:absolute; top:12px; left:16px; font-size:2rem; cursor:pointer;
            color:var(--text-muted); background:none; border:none;
        }
        .gallery-overlay .gallery-content .gallery-close:hover { color:var(--text-primary); }
        .gallery-overlay .gallery-content .gallery-img {
            max-width:100%; max-height:60vh; border-radius:var(--radius-sm);
            object-fit:contain; background:var(--bg-body);
        }
        .gallery-overlay .gallery-content .gallery-nav {
            display:flex; gap:16px; justify-content:center; margin-top:12px;
        }
        .gallery-overlay .gallery-content .gallery-nav button {
            padding:8px 24px; border:none; border-radius:30px; background:var(--accent);
            color:#fff; cursor:pointer; font-size:0.9rem; transition:0.2s;
        }
        .gallery-overlay .gallery-content .gallery-nav button:hover { background:var(--accent-hover); }
        .gallery-overlay .gallery-content .gallery-info {
            margin-top:12px; font-size:0.9rem; color:var(--text-muted);
        }
        .gallery-overlay .gallery-content .gallery-info strong { color:var(--text-primary); }
        
        #testResults {
            margin-top:12px; padding:12px 18px; background:var(--bg-card);
            border-radius:var(--radius); box-shadow:var(--shadow); font-size:0.9rem;
            display:none;
            max-height:400px;
            overflow-y:auto;
        }
        #testResults .ok { color:var(--badge-green); }
        #testResults .fail { color:var(--badge-red); }
        #testResults .info { color:var(--accent); }
        
        @media (max-width:768px) {
            .header { flex-direction:column; align-items:stretch; }
            .header-actions { justify-content:space-between; flex-wrap:wrap; }
            .modal { padding:16px; }
            .modal .form-grid { grid-template-columns:1fr 1fr; }
            .modal .info-card { flex-direction:column; align-items:center; text-align:center; }
            .modal .image-section { flex-direction:column; align-items:center; }
            table.dataTable { font-size:0.7rem; }
            .stats { font-size:0.8rem; gap:6px 12px; }
        }
        @media (max-width:480px) {
            body { padding:8px; }
            .header h1 { font-size:1.1rem; }
            .btn { font-size:0.7rem; padding:4px 10px; }
            .modal .form-grid { grid-template-columns:1fr; }
        }
        
        .dataTables_wrapper .dataTables_filter { float:left; margin-bottom:8px; }
        .dataTables_wrapper .dataTables_length { float:right; margin-bottom:8px; }
        .dataTables_wrapper .dataTables_info { float:right; margin-top:8px; }
        .dataTables_wrapper .dataTables_paginate { float:left; margin-top:8px; }
        @media (max-width:768px) {
            .dataTables_wrapper .dataTables_filter,
            .dataTables_wrapper .dataTables_length { float:none; text-align:center; margin:4px 0; }
            .dataTables_wrapper .dataTables_info,
            .dataTables_wrapper .dataTables_paginate { float:none; text-align:center; margin:4px 0; }
        }
        
        .table-wrapper::-webkit-scrollbar { height:8px; }
        .table-wrapper::-webkit-scrollbar-track { background:var(--bg-table-stripe); border-radius:10px; }
        .table-wrapper::-webkit-scrollbar-thumb { background:var(--border-color); border-radius:10px; }
        .table-wrapper::-webkit-scrollbar-thumb:hover { background:var(--text-muted); }
    </style>
</head>
<body>

<div class="container">

    <header class="header">
        <h1><span>🐄</span> مدیریت جامع دام</h1>
        <div class="header-actions">
            <button class="btn btn-outline" id="downloadSampleBtn">📥 نمونه</button>
            <button class="btn btn-primary" id="uploadBtn">📤 آپلود اکسل</button>
            <input type="file" id="fileInput" accept=".xlsx,.xls" style="display:none">
            <button class="btn btn-warning" id="deleteAllBtn">🗑 حذف تمام داده‌ها</button>
            <button class="btn btn-outline" id="clearCacheBtn">🔄 پاک کردن کش</button>
            <button class="btn btn-test" id="testBtn">🧪 تست</button>
            <button class="theme-toggle" id="themeToggle">🌙 <span>تم</span></button>
        </div>
    </header>

    <div class="stats" id="statsBar">
        <span class="stat-item" data-filter="all"><span class="badge blue"></span> کل: <span class="num" id="totalCount">0</span></span>
        <span class="stat-item" data-filter="full"><span class="badge green"></span> کامل: <span class="num" id="fullCount">0</span></span>
        <span class="stat-item" data-filter="partial"><span class="badge yellow"></span> ناقص: <span class="num" id="partialCount">0</span></span>
        <span class="stat-item" data-filter="none"><span class="badge red"></span> بدون: <span class="num" id="noneCount">0</span></span>
    </div>

    <div class="filter-badges" id="filterBadges">
        <button class="badge-btn active" data-filter="all">همه <span class="count" id="countAll">0</span></button>
        <button class="badge-btn" data-filter="full">✅ کامل <span class="count" id="countFull">0</span></button>
        <button class="badge-btn" data-filter="partial">🟡 ناقص <span class="count" id="countPartial">0</span></button>
        <button class="badge-btn" data-filter="none">❌ بدون تصویر <span class="count" id="countNone">0</span></button>
    </div>

    <div id="testResults"></div>

    <div class="table-wrapper" id="tableWrapper">
        <table id="mainTable" class="display" style="width:100%">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th style="width:30px;"><span class="drag-handle">⠿</span></th>
                    <th style="width:120px;">تصاویر</th>
                    <th>بدن</th>
                    <th>تاریخ تولد</th>
                    <th>نوع</th>
                    <th>بهاربند</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>

    <!-- Modal -->
    <div class="modal-overlay" id="modalOverlay">
        <div class="modal" id="modalContent">
            <button class="close-modal" id="closeModalBtn">✕</button>
            <h2 id="modalTitle">✏️ اطلاعات دام</h2>
            
            <div class="info-card" id="infoCard">
                <img class="img-thumb" id="infoImage" src="" alt="تصویر">
                <div class="info-text">
                    <div><span class="label">کد:</span> <span class="value" id="infoBody">-</span></div>
                    <div><span class="label">تاریخ تولد:</span> <span class="value" id="infoBirth">-</span></div>
                    <div><span class="label">سن:</span> <span class="value age-badge" id="infoAge">-</span></div>
                    <div><span class="label">تاریخ زایش:</span> <span class="value" id="infoBirthDate">-</span></div>
                    <div><span class="label">پدر:</span> <span class="value" id="infoFather">-</span></div>
                    <div><span class="label">مادر:</span> <span class="value" id="infoMother">-</span></div>
                    <div><span class="label">جنسیت:</span> <span class="value" id="infoGender">-</span></div>
                    <div><span class="label">روزهای باز:</span> <span class="value" id="infoOpenDays">-</span></div>
                    <div><span class="label">تاریخ ثبت:</span> <span class="value" id="infoRegisterDate">-</span></div>
                    <div><span class="label">ساعت:</span> <span class="value" id="infoRegisterTime">-</span></div>
                </div>
            </div>
            
            <form id="editForm" class="form-grid">
                <div id="formFields"></div>
                
                <div class="image-section">
                    <div class="img-item">
                        <label>تصویر ۱</label>
                        <div id="preview1" class="preview-placeholder">بدون</div>
                        <input type="file" accept="image/*" id="imgInput1">
                        <button type="button" class="delete-img" data-index="1">🗑 حذف</button>
                    </div>
                    <div class="img-item">
                        <label>تصویر ۲</label>
                        <div id="preview2" class="preview-placeholder">بدون</div>
                        <input type="file" accept="image/*" id="imgInput2">
                        <button type="button" class="delete-img" data-index="2">🗑 حذف</button>
                    </div>
                    <div class="img-item">
                        <label>تصویر ۳</label>
                        <div id="preview3" class="preview-placeholder">بدون</div>
                        <input type="file" accept="image/*" id="imgInput3">
                        <button type="button" class="delete-img" data-index="3">🗑 حذف</button>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-danger" id="deleteRecordBtn">🗑 حذف دام</button>
                    <button type="button" class="btn btn-outline" id="cancelEditBtn">لغو</button>
                    <button type="submit" class="btn btn-success">💾 ذخیره</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Gallery -->
    <div class="gallery-overlay" id="galleryOverlay">
        <div class="gallery-content">
            <button class="gallery-close" id="galleryClose">✕</button>
            <img class="gallery-img" id="galleryImg" src="" alt="گالری">
            <div class="gallery-info" id="galleryInfo"></div>
            <div class="gallery-nav">
                <button id="galleryPrev">‹ قبلی</button>
                <button id="galleryNext">بعدی ›</button>
            </div>
        </div>
    </div>

</div>

<script>
// ============================================================
//  GLOBAL STATE
// ============================================================
let allRecords = [];
let currentFilter = 'all';
let currentImageIndex = 0;
let currentGalleryImages = [];
let editingId = null;
let dataTable = null;
let columnOrder = [];

// ============================================================
//  AJAX HELPERS
// ============================================================
function api(action, data = {}) {
    data.action = action;
    return $.ajax({
        url: window.location.href,
        method: 'POST',
        data: data,
        dataType: 'json'
    });
}

// ============================================================
//  LOAD DATA
// ============================================================
async function loadRecords() {
    try {
        const res = await api('get_records');
        if (res.success) {
            allRecords = res.data;
            // تنظیم dataKeys فقط در صورت وجود رکورد
            if (allRecords.length > 0) {
                const first = allRecords[0];
                // استخراج کلیدهای واقعی از رکورد (به جز فیلدهای سیستمی)
                const keys = Object.keys(first).filter(k => !['id', 'data', 'created_at', 'updated_at'].includes(k));
                window.dataKeys = keys;
            } else {
                window.dataKeys = [];
            }
            await loadColumnOrder();
            renderTable();
            updateStats();
            updateFilterCounts();
        }
    } catch(e) {
        console.error('Error loading records:', e);
        // نمایش پیام خطا در جدول
        $('#mainTable tbody').html('<tr><td colspan="10" class="text-center">خطا در بارگذاری داده‌ها: ' + (e.message || 'نامشخص') + '</td></tr>');
        // alert('خطا در بارگذاری داده‌ها');
    }
}

async function loadColumnOrder() {
    try {
        const res = await $.ajax({
            url: window.location.href + '?action=get_column_order',
            method: 'GET',
            dataType: 'json'
        });
        if (res.success && res.order) {
            columnOrder = JSON.parse(res.order);
        }
    } catch(e) {
        columnOrder = [];
    }
}

function saveColumnOrder(order) {
    columnOrder = order;
    api('save_column_order', { column_order: JSON.stringify(order) });
}

// ============================================================
//  RENDER TABLE
// ============================================================
function renderTable() {
    // اگر داده‌ای وجود ندارد، جدول خالی نشان بده
    if (!allRecords || allRecords.length === 0) {
        if (dataTable) {
            dataTable.destroy();
            dataTable = null;
        }
        // نمایش پیام خالی
        $('#mainTable tbody').html('<tr><td colspan="10" class="text-center">هیچ داده‌ای موجود نیست</td></tr>');
        // تنظیم هدر با ستون‌های پیش‌فرض
        const thead = $('#mainTable thead tr');
        thead.html('<th>#</th><th style="width:30px;"><span class="drag-handle">⠿</span></th><th>تصاویر</th><th>بدن</th><th>تاریخ تولد</th><th>نوع</th><th>بهاربند</th>');
        updateStats();
        updateFilterCounts();
        return;
    }

    // استخراج کلیدهای واقعی از اولین رکورد (به جز فیلدهای سیستمی)
    const firstRecord = allRecords[0];
    const allKeys = Object.keys(firstRecord).filter(k => !['id', 'data', 'created_at', 'updated_at'].includes(k));
    // کلیدهای اصلی که باید همیشه نمایش داده شوند
    const mainKeys = ['body', 'birth_date', 'type', 'bahar_band'];
    // کلیدهای اضافی
    const extraKeys = allKeys.filter(k => !mainKeys.includes(k) && k !== 'id' && k !== 'data' && k !== 'created_at' && k !== 'updated_at');

    // ستون‌های DataTables
    const columnsDef = [
        { data: 'row_num', title: '#', width: '40px', orderable: true },
        { data: 'drag', title: '<span class="drag-handle">⠿</span>', width: '30px', orderable: false, render: () => '<span class="drag-handle">⠿</span>' },
        { data: 'images', title: 'تصاویر', width: '120px', orderable: false }
    ];
    // ستون‌های اصلی
    for (const key of mainKeys) {
        if (allKeys.includes(key)) {
            columnsDef.push({ data: key, title: key });
        }
    }
    // ستون‌های اضافی
    for (const key of extraKeys) {
        columnsDef.push({ data: key, title: key });
    }
    // ستون مخفی برای id
    columnsDef.push({ data: '_id', visible: false });

    // ساخت داده‌ها
    const tableData = allRecords.map((rec, idx) => {
        const row = {
            row_num: idx + 1,
            drag: '',
            _id: rec.id
        };
        // ستون تصاویر
        const imgCount = window.imageCounts ? window.imageCounts[rec.id] || 0 : 0;
        let statusClass = 'none', statusText = 'بدون';
        if (imgCount === 3) { statusClass = 'full'; statusText = 'کامل'; }
        else if (imgCount > 0) { statusClass = 'partial'; statusText = 'ناقص'; }
        let dotsHtml = '';
        for (let i = 1; i <= 3; i++) {
            const exists = window.imageData && window.imageData[rec.id] && window.imageData[rec.id][i];
            dotsHtml += `<span class="img-dot ${exists?'exists':'missing'}" data-id="${rec.id}" data-index="${i}">${exists?'✓':'✕'}</span>`;
        }
        row.images = `<span class="img-cell">${dotsHtml}</span><span class="cell-status ${statusClass}">${statusText}</span>`;

        // ستون‌های اصلی
        for (const key of mainKeys) {
            row[key] = rec[key] || '';
        }
        // ستون‌های اضافی از داده‌های JSON
        const dataObj = rec.data || {};
        for (const key of extraKeys) {
            row[key] = dataObj[key] || rec[key] || '';
        }

        return row;
    });

    // اگر DataTable قبلاً وجود داشت، آن را حذف کن
    if (dataTable) {
        dataTable.destroy();
        dataTable = null;
    }

    // ایجاد DataTable جدید
    dataTable = $('#mainTable').DataTable({
        data: tableData,
        columns: columnsDef,
        pageLength: 50,
        lengthMenu: [[10, 25, 50, 100, 200], [10, 25, 50, 100, 200]],
        order: [[0, 'asc']],
        language: {
            search: 'جستجو:',
            lengthMenu: 'نمایش _MENU_ ردیف',
            info: 'نمایش _START_ تا _END_ از _TOTAL_ رکورد',
            infoEmpty: 'هیچ رکوردی موجود نیست',
            infoFiltered: '(فیلتر شده از _MAX_ رکورد)',
            paginate: {
                first: 'ابتدا',
                previous: 'قبلی',
                next: 'بعدی',
                last: 'انتها'
            }
        },
        drawCallback: function() {
            // رویداد کلیک روی دات‌های تصویر
            $('.img-dot.exists').off('click').on('click', function(e) {
                e.stopPropagation();
                const id = $(this).data('id');
                const index = $(this).data('index');
                openGallery(id, index);
            });
        }
    });

    // رویداد کلیک روی ردیف‌ها
    $('#mainTable tbody').off('click').on('click', 'tr', function() {
        const data = dataTable.row(this).data();
        if (data && data._id) {
            openEditModal(data._id);
        }
    });

    // راه‌اندازی Sortable برای drag & drop
    setTimeout(() => {
        const tableEl = document.querySelector('#mainTable tbody');
        if (tableEl && typeof Sortable !== 'undefined') {
            try {
                new Sortable(tableEl, {
                    handle: '.drag-handle',
                    onEnd: function(evt) {
                        const newOrder = [];
                        const trs = tableEl.querySelectorAll('tr');
                        trs.forEach(tr => {
                            const data = dataTable.row(tr).data();
                            if (data) newOrder.push(data._id);
                        });
                        saveColumnOrder(newOrder);
                    }
                });
            } catch(e) {
                console.warn('Sortable initialization error:', e);
            }
        }
    }, 500);

    updateStats();
    updateFilterCounts();
}

// ============================================================
//  STATS & FILTERS
// ============================================================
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

function updateFilterCounts() {
    let total = allRecords.length;
    let full = 0, partial = 0, none = 0;
    for (const rec of allRecords) {
        const imgCount = window.imageCounts ? window.imageCounts[rec.id] || 0 : 0;
        if (imgCount === 3) full++;
        else if (imgCount > 0) partial++;
        else none++;
    }
    document.getElementById('countAll').textContent = total;
    document.getElementById('countFull').textContent = full;
    document.getElementById('countPartial').textContent = partial;
    document.getElementById('countNone').textContent = none;
}

// ============================================================
//  MODAL - EDIT
// ============================================================
async function openEditModal(id) {
    editingId = id;
    try {
        const res = await api('get_record', { id: id });
        if (!res.success) return;
        const rec = res.data;
        const images = res.images || [];
        
        window.imageData = window.imageData || {};
        window.imageData[id] = {};
        for (const img of images) {
            window.imageData[id][img.image_index] = img.image_data;
        }
        
        document.getElementById('infoBody').textContent = rec.body || '-';
        document.getElementById('infoBirth').textContent = rec.birth_date || '-';
        const age = calculateAge(rec.birth_date);
        document.getElementById('infoAge').textContent = age !== null ? age + ' سال' : '-';
        document.getElementById('infoBirthDate').textContent = rec.birth_date || '-';
        document.getElementById('infoFather').textContent = rec.father || '-';
        document.getElementById('infoMother').textContent = rec.mother || '-';
        document.getElementById('infoGender').textContent = rec.gender || '-';
        document.getElementById('infoOpenDays').textContent = rec.open_days || '-';
        document.getElementById('infoRegisterDate').textContent = rec.register_date || '-';
        document.getElementById('infoRegisterTime').textContent = rec.register_time || '-';
        
        const firstImg = images.find(img => img.image_index === 1);
        if (firstImg) {
            document.getElementById('infoImage').src = firstImg.image_data;
        } else {
            document.getElementById('infoImage').src = '';
            document.getElementById('infoImage').alt = 'بدون تصویر';
        }
        
        const allFields = rec.data || {};
        allFields.body = rec.body;
        allFields.birth_date = rec.birth_date;
        allFields.type = rec.type;
        allFields.bahar_band = rec.bahar_band;
        delete allFields.id;
        delete allFields.created_at;
        delete allFields.updated_at;
        delete allFields.data;
        
        let formHtml = '';
        for (const [key, value] of Object.entries(allFields)) {
            const val = value || '';
            formHtml += `
                <div class="form-group">
                    <label>${key}</label>
                    <input type="text" name="${key}" value="${val}" />
                </div>
            `;
        }
        document.getElementById('formFields').innerHTML = formHtml;
        
        for (let i = 1; i <= 3; i++) {
            const preview = document.getElementById(`preview${i}`);
            const imgData = images.find(img => img.image_index === i);
            if (imgData) {
                preview.innerHTML = `<img src="${imgData.image_data}" style="width:100%;height:100%;object-fit:cover;border-radius:8px;" />`;
                preview.className = 'preview';
            } else {
                preview.innerHTML = 'بدون';
                preview.className = 'preview-placeholder';
            }
            document.getElementById(`imgInput${i}`).value = '';
        }
        
        document.getElementById('modalTitle').textContent = '✏️ ویرایش دام - ' + (rec.body || '');
        document.getElementById('modalOverlay').classList.add('active');
        
    } catch(e) {
        console.error(e);
        alert('خطا در بارگذاری اطلاعات');
    }
}

function closeEditModal() {
    document.getElementById('modalOverlay').classList.remove('active');
    editingId = null;
}

async function saveEdit() {
    if (editingId === null) return;
    const form = document.getElementById('editForm');
    const inputs = form.querySelectorAll('input[type="text"]');
    const data = { id: editingId };
    for (const inp of inputs) {
        data[inp.name] = inp.value;
    }
    
    for (let i = 1; i <= 3; i++) {
        const input = document.getElementById(`imgInput${i}`);
        if (input.files && input.files.length > 0) {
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
            closeEditModal();
            loadRecords();
        } else {
            alert('خطا در ذخیره: ' + (res.message || 'نامشخص'));
        }
    } catch(e) {
        alert('خطا در ارتباط با سرور');
        console.error(e);
    }
}

async function deleteRecord() {
    if (editingId === null) return;
    if (!confirm('آیا از حذف این دام مطمئن هستید؟')) return;
    try {
        const res = await api('delete_record', { id: editingId });
        if (res.success) {
            alert(res.message);
            closeEditModal();
            loadRecords();
        }
    } catch(e) {
        alert('خطا در حذف');
    }
}

// ============================================================
//  GALLERY
// ============================================================
async function openGallery(id, startIndex) {
    try {
        const res = await api('get_record', { id: id });
        if (!res.success) return;
        const images = res.images || [];
        if (images.length === 0) return;
        currentGalleryImages = images;
        currentImageIndex = startIndex - 1;
        if (currentImageIndex < 0) currentImageIndex = 0;
        if (currentImageIndex >= images.length) currentImageIndex = images.length - 1;
        showGalleryImage();
        document.getElementById('galleryOverlay').classList.add('active');
    } catch(e) {
        alert('خطا در بارگذاری گالری');
    }
}

function showGalleryImage() {
    const img = currentGalleryImages[currentImageIndex];
    if (!img) return;
    document.getElementById('galleryImg').src = img.image_data;
    document.getElementById('galleryInfo').innerHTML = `
        <strong>کد:</strong> ${img.livestock_id} &nbsp;|&nbsp;
        <strong>تصویر:</strong> ${img.image_index} از ${currentGalleryImages.length}
    `;
}

function closeGallery() {
    document.getElementById('galleryOverlay').classList.remove('active');
}

function galleryPrev() {
    if (currentImageIndex > 0) {
        currentImageIndex--;
        showGalleryImage();
    }
}

function galleryNext() {
    if (currentImageIndex < currentGalleryImages.length - 1) {
        currentImageIndex++;
        showGalleryImage();
    }
}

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
            const rows = XLSX.utils.sheet_to_json(firstSheet, { defval: '' });
            
            if (rows.length === 0) {
                alert('فایل اکسل خالی است.');
                return;
            }
            if (!rows[0].بدن) {
                alert('فایل باید شامل ستون "بدن" باشد.');
                return;
            }
            
            const columnMap = {
                'بدن': 'body',
                'تاريخ زايش': 'birth_date',
                'نوع دام': 'type',
                'وضعيت زايمان قبلي': 'pregnancy_status',
                'بهاربند': 'bahar_band',
                'باركد': 'barcode',
                'تاريخ تولد': 'birth_date',
                'پلاستيكي': 'plastic_tag',
                'فلزي': 'metal_tag',
                'فلزي 2': 'metal_tag2',
                'ثبت': 'register',
                'تاريخ توليدمثلي': 'milk_production_date',
                'تاريخ خشكي': 'dry_date',
                'تاريخ ركورد': 'record_date',
                'جمع آخرين ركوردشير': 'last_milk_record',
                'شيرقبلي': 'previous_milk',
                'ركوردقبلي': 'previous_record',
                'سن به روز': 'age_day',
                'فاصله از تلقيح': 'insemination_distance',
                'فاصله آخرين تلقيح': 'last_insemination_distance',
                'فاصله از زايش': 'birth_distance',
                'سن تلقيح منجر به آبستني': 'pregnancy_insemination_age',
                'سن زايش قبل': 'previous_birth_age',
                'روزهاي باز': 'open_days',
                'جنسيت': 'gender',
                'تاريخ ثبت': 'register_date',
                'ساعت ثبت': 'register_time',
                'سريال': 'serial'
            };
            
            const mappedRows = rows.map(row => {
                const newRow = {};
                for (const [persian, english] of Object.entries(columnMap)) {
                    if (row[persian] !== undefined) {
                        newRow[english] = row[persian];
                    }
                }
                if (!newRow.body && row.بدن) newRow.body = row.بدن;
                return newRow;
            });
            
            if (allRecords.length > 0) {
                if (!confirm('داده‌های موجود پاک و جایگزین شوند؟ ("لغو" برای الحاق)')) {
                    for (const row of mappedRows) {
                        if (row.body) {
                            await api('save_record', row);
                        }
                    }
                } else {
                    for (const rec of allRecords) {
                        await api('delete_record', { id: rec.id });
                    }
                    for (const row of mappedRows) {
                        if (row.body) {
                            await api('save_record', row);
                        }
                    }
                }
            } else {
                for (const row of mappedRows) {
                    if (row.body) {
                        await api('save_record', row);
                    }
                }
            }
            
            alert(`✅ ${rows.length} رکورد با موفقیت بارگذاری شد.`);
            loadRecords();
        } catch(err) {
            console.error(err);
            alert('خطا در خواندن فایل: ' + err.message);
        }
    };
    reader.readAsArrayBuffer(file);
}

// ============================================================
//  DELETE ALL DATA
// ============================================================
async function deleteAllData() {
    if (!confirm('⚠️ آیا از حذف تمام داده‌ها (دام‌ها و تصاویر) مطمئن هستید؟ این عمل غیرقابل بازگشت است!')) return;
    if (!confirm('تأیید نهایی: تمام داده‌ها برای همیشه پاک می‌شوند.')) return;
    try {
        const res = await api('delete_all');
        if (res.success) {
            alert(res.message);
            window.imageData = {};
            window.imageCounts = {};
            loadRecords();
        } else {
            alert('خطا در حذف داده‌ها');
        }
    } catch(e) {
        alert('خطا در ارتباط با سرور');
    }
}

// ============================================================
//  CLEAR CACHE
// ============================================================
function clearCache() {
    // پاک کردن کش مرورگر
    if ('caches' in window) {
        caches.keys().then(names => {
            for (let name of names) caches.delete(name);
        });
    }
    // پاک کردن localStorage
    localStorage.clear();
    // پاک کردن sessionStorage
    sessionStorage.clear();
    alert('کش مرورگر با موفقیت پاک شد. صفحه مجدداً بارگذاری می‌شود.');
    location.reload();
}

// ============================================================
//  DOWNLOAD SAMPLE
// ============================================================
function downloadSampleExcel() {
    const sample = {
        "بدن": "12345",
        "تاريخ زايش": "1404/01/01",
        "نوع دام": "شيري",
        "وضعيت زايمان قبلي": "طبيعي",
        "بهاربند": "پرشير",
        "باركد": "",
        "تاريخ تولد": "1399/01/01",
        "پلاستيكي": "12345",
        "فلزي": "",
        "فلزي 2": "",
        "ثبت": "",
        "تاريخ توليدمثلي": "1404/06/01",
        "تاريخ خشكي": "1404/12/01",
        "تاريخ ركورد": "1404/12/15",
        "جمع آخرين ركوردشير": "35",
        "شيرقبلي": "30",
        "ركوردقبلي": "1404/11/01",
        "سن به روز": "1500",
        "فاصله از تلقيح": "120",
        "فاصله آخرين تلقيح": "120",
        "فاصله از زايش": "280",
        "سن تلقيح منجر به آبستني": "1400",
        "سن زايش قبل": "1300",
        "روزهاي باز": "100",
        "جنسيت": "ماده",
        "تاريخ ثبت": "1404/12/20",
        "ساعت ثبت": "10:30",
        "سريال": "4261400010100000"
    };
    const ws = XLSX.utils.json_to_sheet([sample]);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Rose');
    const wbout = XLSX.write(wb, { bookType: 'xlsx', type: 'array' });
    const blob = new Blob([wbout], { type: 'application/octet-stream' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'نمونه_دام.xlsx';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}

// ============================================================
//  FULL TEST
// ============================================================
async function runFullTest() {
    const resultsDiv = document.getElementById('testResults');
    if (resultsDiv.style.display === 'block') {
        resultsDiv.style.display = 'none';
        return;
    }
    resultsDiv.style.display = 'block';
    resultsDiv.innerHTML = 'در حال اجرای تست‌ها...';
    
    try {
        const res = await api('full_test');
        if (res.success) {
            let html = '<h4>📋 نتایج تست کامل:</h4><ul style="list-style:none;padding:0;">';
            const r = res.results;
            
            html += `<li><strong>PHP Version:</strong> ${r.php_version}</li>`;
            html += `<li><strong>اتصال به دیتابیس:</strong> <span class="${r.db_connection === 'OK' ? 'ok' : 'fail'}">${r.db_connection}</span></li>`;
            
            // جداول
            html += `<li><strong>جداول:</strong>`;
            for (const [table, status] of Object.entries(r.tables)) {
                if (table.startsWith('livestock_col_')) {
                    const colName = table.replace('livestock_col_', '');
                    html += `<br> - ستون ${colName}: ${status === 'OK' ? '✅' : '❌'}`;
                } else {
                    html += `<br> - ${table}: ${status}`;
                }
            }
            html += `</li>`;
            
            html += `<li><strong>مجوز دایرکتوری:</strong> ${r.dir_writable}</li>`;
            html += `<li><strong>مجوز فایل index.php:</strong> ${r.file_permissions}</li>`;
            
            // کتابخانه‌ها (از سمت کلاینت)
            html += `<li><strong>کتابخانه‌های سمت کاربر:</strong><br>`;
            for (const [lib, status] of Object.entries(r.libraries)) {
                const loaded = (typeof window[lib] !== 'undefined' || (lib === 'jQuery' && typeof $ !== 'undefined') || (lib === 'DataTables' && typeof $.fn.dataTable !== 'undefined') || (lib === 'XLSX' && typeof XLSX !== 'undefined') || (lib === 'Sortable' && typeof Sortable !== 'undefined'));
                html += ` - ${lib}: ${loaded ? '✅ بارگذاری شده' : '❌ بارگذاری نشده'}<br>`;
            }
            html += `</li>`;
            
            html += `</ul>`;
            resultsDiv.innerHTML = html;
        } else {
            resultsDiv.innerHTML = '❌ خطا در دریافت اطلاعات تست';
        }
    } catch(e) {
        resultsDiv.innerHTML = '❌ خطا در اجرای تست: ' + e.message;
    }
}

// ============================================================
//  THEME TOGGLE
// ============================================================
let darkMode = false;
function toggleTheme() {
    darkMode = !darkMode;
    document.documentElement.setAttribute('data-theme', darkMode ? 'dark' : '');
    document.querySelector('#themeToggle span').textContent = darkMode ? 'روشن' : 'تم';
    document.querySelector('#themeToggle').innerHTML = darkMode ? '☀️ <span>روشن</span>' : '🌙 <span>تم</span>';
}

// ============================================================
//  CALCULATE AGE
// ============================================================
function calculateAge(birthDate) {
    if (!birthDate) return null;
    const parts = birthDate.split('/');
    if (parts.length !== 3) return null;
    const year = parseInt(parts[0]);
    const month = parseInt(parts[1]);
    const day = parseInt(parts[2]);
    if (isNaN(year) || isNaN(month) || isNaN(day)) return null;
    const now = new Date();
    const nowYear = now.getFullYear();
    const nowMonth = now.getMonth() + 1;
    const nowDay = now.getDate();
    let age = nowYear - year;
    if (nowMonth < month || (nowMonth === month && nowDay < day)) {
        age--;
    }
    return age;
}

// ============================================================
//  INIT
// ============================================================
$(document).ready(function() {
    window.imageData = {};
    window.imageCounts = {};
    
    loadRecords();
    
    $('#uploadBtn').on('click', function() {
        $('#fileInput').click();
    });
    $('#fileInput').on('change', function(e) {
        if (e.target.files.length > 0) {
            handleFileUpload(e.target.files[0]);
        }
        e.target.value = '';
    });
    
    $('#downloadSampleBtn').on('click', downloadSampleExcel);
    $('#themeToggle').on('click', toggleTheme);
    $('#testBtn').on('click', runFullTest);
    $('#deleteAllBtn').on('click', deleteAllData);
    $('#clearCacheBtn').on('click', clearCache);
    
    // Filters
    $('.badge-btn').on('click', function() {
        $('.badge-btn').removeClass('active');
        $(this).addClass('active');
        const filter = $(this).data('filter');
        currentFilter = filter;
        if (dataTable) {
            dataTable.column(2).search('');
            if (filter === 'full') {
                dataTable.column(2).search('کامل');
            } else if (filter === 'partial') {
                dataTable.column(2).search('ناقص');
            } else if (filter === 'none') {
                dataTable.column(2).search('بدون');
            }
            dataTable.draw();
        }
    });
    
    $('.stat-item').on('click', function() {
        const filter = $(this).data('filter');
        $('.badge-btn').removeClass('active');
        $(`.badge-btn[data-filter="${filter}"]`).addClass('active');
        if (dataTable) {
            dataTable.column(2).search('');
            if (filter === 'full') {
                dataTable.column(2).search('کامل');
            } else if (filter === 'partial') {
                dataTable.column(2).search('ناقص');
            } else if (filter === 'none') {
                dataTable.column(2).search('بدون');
            }
            dataTable.draw();
        }
    });
    
    // Modal
    $('#closeModalBtn').on('click', closeEditModal);
    $('#cancelEditBtn').on('click', closeEditModal);
    $('#modalOverlay').on('click', function(e) {
        if (e.target === e.currentTarget) closeEditModal();
    });
    $('#editForm').on('submit', function(e) {
        e.preventDefault();
        saveEdit();
    });
    $('#deleteRecordBtn').on('click', deleteRecord);
    
    // Delete image
    $('.delete-img').on('click', function() {
        const index = $(this).data('index');
        if (editingId && confirm(`آیا تصویر ${index} حذف شود؟`)) {
            api('delete_image', {
                livestock_id: editingId,
                image_index: index
            }).then(() => {
                const preview = document.getElementById(`preview${index}`);
                preview.innerHTML = 'بدون';
                preview.className = 'preview-placeholder';
                if (window.imageData[editingId]) {
                    delete window.imageData[editingId][index];
                }
                loadRecords();
            });
        }
    });
    
    // Gallery
    $('#galleryClose').on('click', closeGallery);
    $('#galleryOverlay').on('click', function(e) {
        if (e.target === e.currentTarget) closeGallery();
    });
    $('#galleryPrev').on('click', galleryPrev);
    $('#galleryNext').on('click', galleryNext);
    $(document).on('keydown', function(e) {
        if (document.getElementById('galleryOverlay').classList.contains('active')) {
            if (e.key === 'ArrowLeft') galleryPrev();
            else if (e.key === 'ArrowRight') galleryNext();
            else if (e.key === 'Escape') closeGallery();
        }
    });
    
    // Enter key navigation
    $(document).on('keydown', '.form-group input', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const inputs = $('.form-group input');
            const current = inputs.index(this);
            if (current < inputs.length - 1) {
                inputs.eq(current + 1).focus();
            } else {
                $('#editForm').submit();
            }
        }
    });
    
    console.log('🚀 سیستم مدیریت دام راه‌اندازی شد!');
});
</script>

</body>
</html>