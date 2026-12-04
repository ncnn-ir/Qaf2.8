<?php
// ============================================================
//  1.  DATABASE CONFIGURATION & AUTO-TABLE CREATION
// ============================================================
$host = 'localhost';
$dbname = 'mashahi8_1';
$username = 'mashahi8_1';
$password = 'Enekas4481$$';

try {
    // اتصال به دیتابیس
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ============================================================
    //  2.  AUTO-CREATE TABLES
    // ============================================================
    
    // جدول اصلی دام‌ها
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `body` VARCHAR(20) NOT NULL UNIQUE COMMENT 'کد دام',
        `birth_date` VARCHAR(10) DEFAULT NULL COMMENT 'تاریخ تولد',
        `birth_date_timestamp` INT(11) DEFAULT NULL COMMENT 'تایم‌استمپ تاریخ تولد',
        `type` VARCHAR(50) DEFAULT NULL COMMENT 'نوع دام',
        `pregnancy_status` VARCHAR(50) DEFAULT NULL COMMENT 'وضعیت زایمان قبلی',
        `bahar_band` VARCHAR(50) DEFAULT NULL COMMENT 'بهاربند',
        `barcode` VARCHAR(50) DEFAULT NULL COMMENT 'بارکد',
        `plastic_tag` VARCHAR(50) DEFAULT NULL COMMENT 'پلاستیکی',
        `metal_tag` VARCHAR(50) DEFAULT NULL COMMENT 'فلزی',
        `metal_tag2` VARCHAR(50) DEFAULT NULL COMMENT 'فلزی 2',
        `register` VARCHAR(50) DEFAULT NULL COMMENT 'ثبت',
        `milk_production_date` VARCHAR(10) DEFAULT NULL COMMENT 'تاریخ تولیدمثلی',
        `dry_date` VARCHAR(10) DEFAULT NULL COMMENT 'تاریخ خشکی',
        `record_date` VARCHAR(10) DEFAULT NULL COMMENT 'تاریخ رکورد',
        `last_milk_record` DECIMAL(10,2) DEFAULT NULL COMMENT 'جمع آخرین رکوردشیر',
        `previous_milk` DECIMAL(10,2) DEFAULT NULL COMMENT 'شیرقبلی',
        `previous_record` VARCHAR(10) DEFAULT NULL COMMENT 'رکوردقبلی',
        `age_day` INT(11) DEFAULT NULL COMMENT 'سن به روز',
        `insemination_distance` INT(11) DEFAULT NULL COMMENT 'فاصله از تلقیح',
        `last_insemination_distance` INT(11) DEFAULT NULL COMMENT 'فاصله آخرین تلقیح',
        `birth_distance` INT(11) DEFAULT NULL COMMENT 'فاصله از زایش',
        `pregnancy_insemination_age` INT(11) DEFAULT NULL COMMENT 'سن تلقیح منجر به آبستنی',
        `previous_birth_age` INT(11) DEFAULT NULL COMMENT 'سن زایش قبل',
        `open_days` INT(11) DEFAULT NULL COMMENT 'روزهای باز',
        `gender` VARCHAR(10) DEFAULT NULL COMMENT 'جنسیت',
        `register_date` VARCHAR(10) DEFAULT NULL COMMENT 'تاریخ ثبت',
        `register_time` VARCHAR(10) DEFAULT NULL COMMENT 'ساعت ثبت',
        `serial` VARCHAR(50) DEFAULT NULL COMMENT 'سریال',
        `father` VARCHAR(50) DEFAULT NULL COMMENT 'پدر',
        `mother` VARCHAR(50) DEFAULT NULL COMMENT 'مادر',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    // جدول تصاویر
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_images` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) NOT NULL,
        `image_index` TINYINT(1) NOT NULL COMMENT '1,2,3',
        `image_data` LONGTEXT NOT NULL COMMENT 'Base64 image data',
        `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    // جدول لاگ تغییرات
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_logs` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `livestock_id` INT(11) NOT NULL,
        `field_name` VARCHAR(100) NOT NULL,
        `old_value` TEXT DEFAULT NULL,
        `new_value` TEXT DEFAULT NULL,
        `action` VARCHAR(50) NOT NULL COMMENT 'insert, update, delete',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    // جدول تنظیمات ستون‌ها (برای drag & drop)
    $pdo->exec("CREATE TABLE IF NOT EXISTS `livestock_settings` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `user_id` VARCHAR(100) DEFAULT 'default',
        `column_order` TEXT NOT NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

} catch (PDOException $e) {
    die("خطا در اتصال یا ساخت جداول: " . $e->getMessage());
}

// ============================================================
//  3.  AJAX HANDLERS
// ============================================================
$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');

if ($action == 'get_records') {
    $stmt = $pdo->query("SELECT * FROM livestock ORDER BY id DESC");
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $records]);
    exit;
}

if ($action == 'get_record') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // دریافت تصاویر
    $imgStmt = $pdo->prepare("SELECT * FROM livestock_images WHERE livestock_id = ? ORDER BY image_index");
    $imgStmt->execute([$id]);
    $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'data' => $record, 'images' => $images]);
    exit;
}

if ($action == 'save_record') {
    $data = $_POST;
    $id = isset($data['id']) ? intval($data['id']) : 0;
    $is_update = ($id > 0);
    
    // محاسبه تایم‌استمپ تاریخ تولد
    $birth_timestamp = null;
    if (!empty($data['birth_date'])) {
        $parts = explode('/', $data['birth_date']);
        if (count($parts) == 3) {
            // تاریخ شمسی: سال/ماه/روز
            $birth_timestamp = jalali_to_timestamp($parts[0], $parts[1], $parts[2]);
        }
    }
    
    // فیلدهایی که باید ذخیره شوند
    $fields = [
        'body', 'birth_date', 'type', 'pregnancy_status', 'bahar_band', 'barcode',
        'plastic_tag', 'metal_tag', 'metal_tag2', 'register', 'milk_production_date',
        'dry_date', 'record_date', 'last_milk_record', 'previous_milk', 'previous_record',
        'age_day', 'insemination_distance', 'last_insemination_distance', 'birth_distance',
        'pregnancy_insemination_age', 'previous_birth_age', 'open_days', 'gender',
        'register_date', 'register_time', 'serial', 'father', 'mother'
    ];
    
    // دریافت رکورد قبلی برای لاگ
    if ($is_update) {
        $oldStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $oldStmt->execute([$id]);
        $oldRecord = $oldStmt->fetch(PDO::FETCH_ASSOC);
    }
    
    if ($is_update) {
        // به‌روزرسانی
        $setParts = [];
        $params = [];
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $setParts[] = "$field = ?";
                $params[] = $data[$field];
            }
        }
        $setParts[] = "birth_date_timestamp = ?";
        $params[] = $birth_timestamp;
        $params[] = $id;
        
        $sql = "UPDATE livestock SET " . implode(', ', $setParts) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        // لاگ تغییرات
        $newStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $newStmt->execute([$id]);
        $newRecord = $newStmt->fetch(PDO::FETCH_ASSOC);
        
        foreach ($newRecord as $key => $value) {
            if ($key != 'id' && $key != 'created_at' && $key != 'updated_at' && $key != 'birth_date_timestamp') {
                if (isset($oldRecord[$key]) && $oldRecord[$key] != $value) {
                    $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, old_value, new_value, action) VALUES (?, ?, ?, ?, 'update')");
                    $logStmt->execute([$id, $key, $oldRecord[$key], $value]);
                }
            }
        }
        
        echo json_encode(['success' => true, 'message' => 'رکورد با موفقیت به‌روزرسانی شد', 'id' => $id]);
    } else {
        // درج جدید
        $columns = [];
        $placeholders = [];
        $params = [];
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $columns[] = $field;
                $placeholders[] = '?';
                $params[] = $data[$field];
            }
        }
        $columns[] = 'birth_date_timestamp';
        $placeholders[] = '?';
        $params[] = $birth_timestamp;
        
        $sql = "INSERT INTO livestock (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $newId = $pdo->lastInsertId();
        
        // لاگ درج
        $newStmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
        $newStmt->execute([$newId]);
        $newRecord = $newStmt->fetch(PDO::FETCH_ASSOC);
        foreach ($newRecord as $key => $value) {
            if ($key != 'id' && $key != 'created_at' && $key != 'updated_at' && $key != 'birth_date_timestamp') {
                $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, new_value, action) VALUES (?, ?, ?, 'insert')");
                $logStmt->execute([$newId, $key, $value]);
            }
        }
        
        echo json_encode(['success' => true, 'message' => 'رکورد با موفقیت ثبت شد', 'id' => $newId]);
    }
    exit;
}

if ($action == 'delete_record') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    
    // لاگ حذف
    $stmt = $pdo->prepare("SELECT * FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    foreach ($record as $key => $value) {
        if ($key != 'id' && $key != 'created_at' && $key != 'updated_at' && $key != 'birth_date_timestamp') {
            $logStmt = $pdo->prepare("INSERT INTO livestock_logs (livestock_id, field_name, old_value, action) VALUES (?, ?, ?, 'delete')");
            $logStmt->execute([$id, $key, $value]);
        }
    }
    
    $stmt = $pdo->prepare("DELETE FROM livestock WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'رکورد با موفقیت حذف شد']);
    exit;
}

if ($action == 'save_image') {
    $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
    $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 1;
    $image_data = isset($_POST['image_data']) ? $_POST['image_data'] : '';
    
    if ($livestock_id > 0 && !empty($image_data)) {
        // حذف تصویر قبلی با همین ایندکس
        $delStmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
        $delStmt->execute([$livestock_id, $image_index]);
        
        $stmt = $pdo->prepare("INSERT INTO livestock_images (livestock_id, image_index, image_data) VALUES (?, ?, ?)");
        $stmt->execute([$livestock_id, $image_index, $image_data]);
        echo json_encode(['success' => true, 'message' => 'تصویر با موفقیت ذخیره شد']);
    } else {
        echo json_encode(['success' => false, 'message' => 'اطلاعات تصویر نامعتبر است']);
    }
    exit;
}

if ($action == 'delete_image') {
    $livestock_id = isset($_POST['livestock_id']) ? intval($_POST['livestock_id']) : 0;
    $image_index = isset($_POST['image_index']) ? intval($_POST['image_index']) : 0;
    
    $stmt = $pdo->prepare("DELETE FROM livestock_images WHERE livestock_id = ? AND image_index = ?");
    $stmt->execute([$livestock_id, $image_index]);
    echo json_encode(['success' => true, 'message' => 'تصویر با موفقیت حذف شد']);
    exit;
}

if ($action == 'save_column_order') {
    $column_order = isset($_POST['column_order']) ? $_POST['column_order'] : '';
    $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : 'default';
    
    $stmt = $pdo->prepare("INSERT INTO livestock_settings (user_id, column_order) VALUES (?, ?) ON DUPLICATE KEY UPDATE column_order = ?");
    $stmt->execute([$user_id, $column_order, $column_order]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action == 'get_column_order') {
    $user_id = isset($_GET['user_id']) ? $_GET['user_id'] : 'default';
    $stmt = $pdo->prepare("SELECT column_order FROM livestock_settings WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'order' => $result ? $result['column_order'] : '']);
    exit;
}

if ($action == 'get_stats') {
    $total = $pdo->query("SELECT COUNT(*) FROM livestock")->fetchColumn();
    $full = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) = 3")->rowCount();
    $partial = $pdo->query("SELECT COUNT(DISTINCT livestock_id) FROM livestock_images GROUP BY livestock_id HAVING COUNT(*) BETWEEN 1 AND 2")->rowCount();
    $none = $total - $full - $partial;
    
    echo json_encode(['success' => true, 'total' => $total, 'full' => $full, 'partial' => $partial, 'none' => $none]);
    exit;
}

// ============================================================
//  4.  HELPER FUNCTIONS
// ============================================================
function jalali_to_timestamp($year, $month, $day) {
    // تبدیل تاریخ شمسی به تایم‌استمپ (ساده)
    // برای محاسبه دقیق، از کتابخانه استفاده کنید
    return strtotime("$year-$month-$day");
}

function calculate_age($birth_date) {
    if (empty($birth_date)) return null;
    $parts = explode('/', $birth_date);
    if (count($parts) != 3) return null;
    list($year, $month, $day) = $parts;
    
    // محاسبه سن به روز (ساده)
    $now = date('Y/m/d');
    $nowParts = explode('/', $now);
    $age = $nowParts[0] - $year;
    if ($nowParts[1] < $month || ($nowParts[1] == $month && $nowParts[2] < $day)) {
        $age--;
    }
    return $age;
}

// ============================================================
//  5.  FRONTEND HTML
// ============================================================
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت جامع دام</title>
    
    <!-- DataTables & jQuery -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    
    <!-- SortableJS for drag & drop -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.14.0/Sortable.min.js"></script>
    
    <style>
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
        
        /* Header */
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
        .btn-primary:hover { background:var(--accent-hover); transform:translateY(-2px); box-shadow:0 4px 12px rgba(42,111,219,0.3); }
        .btn-success { background:var(--badge-green); color:#fff; }
        .btn-success:hover { background:#1a9e62; }
        .btn-danger { background:var(--badge-red); color:#fff; }
        .btn-danger:hover { background:#d14a4a; }
        .btn-outline { background:transparent; border:2px solid var(--border-color); }
        .btn-outline:hover { background:var(--border-color); }
        
        .theme-toggle {
            background:var(--bg-table-header); border:none; border-radius:30px;
            padding:8px 16px; font-size:0.9rem; cursor:pointer;
            color:var(--text-primary); display:flex; align-items:center; gap:8px;
            transition:all var(--transition);
        }
        .theme-toggle:hover { background:var(--border-color); }
        
        /* Stats */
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
        
        /* Table */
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
        
        /* Image column */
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
        
        /* Modal */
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
        
        /* Info Card (top of modal) */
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
        
        /* Form */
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
        
        /* Image upload in modal */
        .modal .image-section {
            display:flex;
            flex-wrap:wrap;
            gap:16px;
            padding:16px;
            background:var(--bg-table-stripe);
            border-radius:var(--radius-sm);
            border:1px dashed var(--border-color);
            margin-top:12px;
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
        
        /* Form actions */
        .modal .form-actions {
            display:flex;
            gap:12px;
            justify-content:flex-end;
            margin-top:16px;
            padding-top:16px;
            border-top:1px solid var(--border-color);
            flex-wrap:wrap;
        }
        
        /* Gallery overlay */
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
        
        /* Responsive */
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
        
        /* DataTables override */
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
        
        /* Sortable drag handle */
        .drag-handle {
            cursor:grab; color:var(--text-muted); font-size:0.8rem;
            padding:0 4px;
        }
        .drag-handle:active { cursor:grabbing; }
        
        /* Filter badges */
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
        
        /* Test results */
        #testResults {
            margin-top:12px; padding:12px 18px; background:var(--bg-card);
            border-radius:var(--radius); box-shadow:var(--shadow); font-size:0.9rem;
            display:none;
        }
        #testResults .ok { color:var(--badge-green); }
        #testResults .fail { color:var(--badge-red); }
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
            <button class="btn btn-outline" id="testBtn">🧪 تست</button>
            <button class="theme-toggle" id="themeToggle">🌙 <span>تم</span></button>
        </div>
    </header>

    <!-- Stats -->
    <div class="stats" id="statsBar">
        <span class="stat-item" data-filter="all"><span class="badge blue"></span> کل: <span class="num" id="totalCount">0</span></span>
        <span class="stat-item" data-filter="full"><span class="badge green"></span> کامل: <span class="num" id="fullCount">0</span></span>
        <span class="stat-item" data-filter="partial"><span class="badge yellow"></span> ناقص: <span class="num" id="partialCount">0</span></span>
        <span class="stat-item" data-filter="none"><span class="badge red"></span> بدون: <span class="num" id="noneCount">0</span></span>
    </div>

    <!-- Filter Badges -->
    <div class="filter-badges" id="filterBadges">
        <button class="badge-btn active" data-filter="all">همه <span class="count" id="countAll">0</span></button>
        <button class="badge-btn" data-filter="full">✅ کامل <span class="count" id="countFull">0</span></button>
        <button class="badge-btn" data-filter="partial">🟡 ناقص <span class="count" id="countPartial">0</span></button>
        <button class="badge-btn" data-filter="none">❌ بدون تصویر <span class="count" id="countNone">0</span></button>
    </div>

    <div id="testResults"></div>

    <!-- Table -->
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
                    <th>وضعیت زایمان</th>
                    <th>تاریخ زایش</th>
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
            
            <!-- Info Card -->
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
                
                <!-- Image Section -->
                <div class="image-section" style="grid-column:1/-1;">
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
                
                <div class="form-actions" style="grid-column:1/-1;">
                    <button type="button" class="btn btn-danger" id="deleteRecordBtn">🗑 حذف دام</button>
                    <button type="button" class="btn btn-outline" id="cancelEditBtn">لغو</button>
                    <button type="submit" class="btn btn-success">💾 ذخیره</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Gallery Overlay -->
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
            // دریافت ترتیب ستون‌ها
            await loadColumnOrder();
            renderTable();
            updateStats();
            updateFilterCounts();
        }
    } catch(e) {
        console.error('Error loading records:', e);
        alert('خطا در بارگذاری داده‌ها');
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
    // تعیین ستون‌های قابل نمایش
    const allColumns = ['#', 'تصاویر', 'بدن', 'تاریخ تولد', 'نوع', 'بهاربند', 'وضعیت زایمان', 'تاریخ زایش'];
    const allKeys = ['#', 'images', 'body', 'birth_date', 'type', 'bahar_band', 'pregnancy_status', 'birth_date'];
    // اگر ستون‌های بیشتری در رکوردها وجود دارد، اضافه کن
    if (allRecords.length > 0) {
        const keys = Object.keys(allRecords[0]);
        const extraKeys = keys.filter(k => !['id', 'body', 'birth_date', 'type', 'bahar_band', 'pregnancy_status', 'birth_date', 'created_at', 'updated_at', 'birth_date_timestamp', 'father', 'mother'].includes(k));
        for (const k of extraKeys) {
            if (!allKeys.includes(k)) {
                allKeys.push(k);
                allColumns.push(k);
            }
        }
    }
    
    // ساخت دیتا
    const data = allRecords.map((rec, idx) => {
        const row = { '#': idx + 1 };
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
        
        // بقیه ستون‌ها
        row.body = rec.body || '';
        row.birth_date = rec.birth_date || '';
        row.type = rec.type || '';
        row.bahar_band = rec.bahar_band || '';
        row.pregnancy_status = rec.pregnancy_status || '';
        row.birth_date = rec.birth_date || '';
        
        // ستون‌های اضافی
        for (const k of allKeys) {
            if (!['#', 'images', 'body', 'birth_date', 'type', 'bahar_band', 'pregnancy_status', 'birth_date'].includes(k)) {
                row[k] = rec[k] || '';
            }
        }
        row._id = rec.id;
        return row;
    });
    
    // تعریف ستون‌های DataTable
    const columns = [
        { data: '#', title: '#', width: '40px', orderable: true },
        { data: 'drag', title: '<span class="drag-handle">⠿</span>', width: '30px', orderable: false, render: () => '<span class="drag-handle">⠿</span>' },
        { data: 'images', title: 'تصاویر', width: '120px', orderable: false }
    ];
    
    for (const key of allKeys) {
        if (!['#', 'images', 'drag'].includes(key)) {
            const title = key;
            columns.push({ data: key, title: title });
        }
    }
    columns.push({ data: '_id', visible: false });
    
    if (dataTable) {
        dataTable.destroy();
        dataTable = null;
    }
    
    dataTable = $('#mainTable').DataTable({
        data: data,
        columns: columns,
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
    
    // رویداد کلیک روی ردیف
    $('#mainTable tbody').off('click').on('click', 'tr', function() {
        const data = dataTable.row(this).data();
        if (data && data._id) {
            openEditModal(data._id);
        }
    });
    
    // راه‌اندازی drag & drop با SortableJS
    setTimeout(() => {
        const tableEl = document.querySelector('#mainTable tbody');
        if (tableEl) {
            new Sortable(tableEl, {
                handle: '.drag-handle',
                onEnd: function(evt) {
                    // ذخیره ترتیب جدید
                    const rows = dataTable.rows().data();
                    const newOrder = [];
                    const tbody = document.querySelector('#mainTable tbody');
                    const trs = tbody.querySelectorAll('tr');
                    trs.forEach(tr => {
                        const data = dataTable.row(tr).data();
                        if (data) newOrder.push(data._id);
                    });
                    saveColumnOrder(newOrder);
                }
            });
        }
    }, 500);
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
    // به‌روزرسانی شمارنده‌های فیلتر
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
        
        // ذخیره تصاویر در کش
        window.imageData = window.imageData || {};
        window.imageData[id] = {};
        for (const img of images) {
            window.imageData[id][img.image_index] = img.image_data;
        }
        
        // نمایش اطلاعات در کارت اطلاعاتی
        document.getElementById('infoBody').textContent = rec.body || '-';
        document.getElementById('infoBirth').textContent = rec.birth_date || '-';
        
        // محاسبه سن
        const age = calculateAge(rec.birth_date);
        document.getElementById('infoAge').textContent = age !== null ? age + ' سال' : '-';
        
        document.getElementById('infoBirthDate').textContent = rec.birth_date || '-';
        document.getElementById('infoFather').textContent = rec.father || '-';
        document.getElementById('infoMother').textContent = rec.mother || '-';
        document.getElementById('infoGender').textContent = rec.gender || '-';
        document.getElementById('infoOpenDays').textContent = rec.open_days || '-';
        document.getElementById('infoRegisterDate').textContent = rec.register_date || '-';
        document.getElementById('infoRegisterTime').textContent = rec.register_time || '-';
        
        // تصویر پیش‌نمایش (اولین تصویر موجود)
        const firstImg = images.find(img => img.image_index === 1);
        if (firstImg) {
            document.getElementById('infoImage').src = firstImg.image_data;
        } else {
            document.getElementById('infoImage').src = '';
            document.getElementById('infoImage').alt = 'بدون تصویر';
        }
        
        // ساخت فرم
        const fields = [
            'body', 'birth_date', 'type', 'pregnancy_status', 'bahar_band', 'barcode',
            'plastic_tag', 'metal_tag', 'metal_tag2', 'register', 'milk_production_date',
            'dry_date', 'record_date', 'last_milk_record', 'previous_milk', 'previous_record',
            'age_day', 'insemination_distance', 'last_insemination_distance', 'birth_distance',
            'pregnancy_insemination_age', 'previous_birth_age', 'open_days', 'gender',
            'register_date', 'register_time', 'serial', 'father', 'mother'
        ];
        
        let formHtml = '';
        for (const field of fields) {
            const label = field.replace(/_/g, ' ');
            const val = rec[field] || '';
            formHtml += `
                <div class="form-group">
                    <label>${label}</label>
                    <input type="text" name="${field}" value="${val}" />
                </div>
            `;
        }
        document.getElementById('formFields').innerHTML = formHtml;
        
        // بارگذاری تصاویر در بخش تصاویر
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
        
        document.getElementById('modalTitle').textContent = '✏️ ویرایش دام - ' + rec.body;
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
    
    // پردازش تصاویر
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
            
            if (allRecords.length > 0) {
                if (!confirm('داده‌های موجود پاک و جایگزین شوند؟ ("لغو" برای الحاق)')) {
                    // append
                    for (const row of rows) {
                        if (row.بدن) {
                            await api('save_record', row);
                        }
                    }
                } else {
                    // clear and replace - حذف همه و درج مجدد
                    for (const rec of allRecords) {
                        await api('delete_record', { id: rec.id });
                    }
                    for (const row of rows) {
                        if (row.بدن) {
                            await api('save_record', row);
                        }
                    }
                }
            } else {
                for (const row of rows) {
                    if (row.بدن) {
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
//  DOWNLOAD SAMPLE
// ============================================================
function downloadSampleExcel() {
    const sample = [{
        "body": "12345",
        "birth_date": "1399/01/01",
        "type": "شيري",
        "pregnancy_status": "طبيعي",
        "bahar_band": "پرشير",
        "barcode": "",
        "plastic_tag": "12345",
        "metal_tag": "",
        "metal_tag2": "",
        "register": "",
        "milk_production_date": "1404/06/01",
        "dry_date": "1404/12/01",
        "record_date": "1404/12/15",
        "last_milk_record": "35",
        "previous_milk": "30",
        "previous_record": "1404/11/01",
        "age_day": "1500",
        "insemination_distance": "120",
        "last_insemination_distance": "120",
        "birth_distance": "280",
        "pregnancy_insemination_age": "1400",
        "previous_birth_age": "1300",
        "open_days": "100",
        "gender": "ماده",
        "register_date": "1404/12/20",
        "register_time": "10:30",
        "serial": "4261400010100000",
        "father": "گاو نر ۱",
        "mother": "گاو ماده ۲"
    }];
    const ws = XLSX.utils.json_to_sheet(sample);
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
//  TEST FUNCTION
// ============================================================
async function runTests() {
    const results = document.getElementById('testResults');
    results.style.display = 'block';
    let html = '<h4>نتایج تست:</h4><ul style="list-style:none;padding:0;">';
    
    const libs = [
        { name: 'jQuery', check: typeof $ !== 'undefined' },
        { name: 'DataTables', check: typeof $.fn.dataTable !== 'undefined' },
        { name: 'XLSX', check: typeof XLSX !== 'undefined' },
        { name: 'SortableJS', check: typeof Sortable !== 'undefined' }
    ];
    let allOk = true;
    for (const lib of libs) {
        const ok = lib.check;
        if (!ok) allOk = false;
        html += `<li><span class="${ok?'ok':'fail'}">${ok?'✓':'✕'}</span> ${lib.name}</li>`;
    }
    
    // تست دیتابیس
    try {
        const res = await api('get_stats');
        if (res.success) {
            html += `<li><span class="ok">✓</span> اتصال به دیتابیس</li>`;
            html += `<li>تعداد رکوردهای موجود: <strong>${res.total}</strong></li>`;
        } else {
            html += `<li><span class="fail">✕</span> اتصال به دیتابیس (خطا)</li>`;
            allOk = false;
        }
    } catch(e) {
        html += `<li><span class="fail">✕</span> اتصال به دیتابیس (${e.message})</li>`;
        allOk = false;
    }
    
    html += `</ul>`;
    if (allOk) {
        html += `<p class="ok">✅ همه کتابخانه‌ها و دیتابیس به درستی کار می‌کنند.</p>`;
    } else {
        html += `<p class="fail">❌ برخی از موارد مشکل دارند.</p>`;
    }
    results.innerHTML = html;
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
    // متغیرهای سراسری
    window.imageData = {};
    window.imageCounts = {};
    
    loadRecords();
    
    // رویدادها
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
    $('#testBtn').on('click', function() {
        const results = document.getElementById('testResults');
        if (results.style.display === 'block') {
            results.style.display = 'none';
        } else {
            runTests();
        }
    });
    
    // فیلترها
    $('.badge-btn').on('click', function() {
        $('.badge-btn').removeClass('active');
        $(this).addClass('active');
        const filter = $(this).data('filter');
        currentFilter = filter;
        // اعمال فیلتر روی جدول
        if (dataTable) {
            // فیلتر با استفاده از DataTables
            dataTable.column(2).search(''); // تصاویر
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
    
    // فیلترهای آماری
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
    
    // حذف تصویر
    $('.delete-img').on('click', function() {
        const index = $(this).data('index');
        if (editingId && confirm(`آیا تصویر ${index} حذف شود؟`)) {
            api('delete_image', {
                livestock_id: editingId,
                image_index: index
            }).then(() => {
                // به‌روزرسانی پیش‌نمایش
                const preview = document.getElementById(`preview${index}`);
                preview.innerHTML = 'بدون';
                preview.className = 'preview-placeholder';
                // به‌روزرسانی کش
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
    
    // حرکت با اینتر بین فیلدها
    $(document).on('keydown', '.form-group input', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const inputs = $('.form-group input');
            const current = inputs.index(this);
            if (current < inputs.length - 1) {
                inputs.eq(current + 1).focus();
            } else {
                // در آخرین فیلد، ذخیره
                $('#editForm').submit();
            }
        }
    });
    
    // تنظیم ارتفاع جدول برای پین شدن هدر
    // با DataTables به صورت خودکار انجام می‌شود
    
    console.log('🚀 سیستم مدیریت دام راه‌اندازی شد!');
});
</script>

</body>
</html>