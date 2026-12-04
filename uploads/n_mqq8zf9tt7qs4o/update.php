<?php
// ============================================================
//  مدیریت فایل کد با نسخه‌بندی (Code Manager)
// ============================================================

// تنظیمات
$targetFile = 'index.php'; // فایل هدف (همان فایل اصلی پروژه)
$backupDir = __DIR__ . '/code_backups';
$maxBackups = 50; // حداکثر تعداد نسخه‌های پشتیبان

// ایجاد پوشه بک‌آپ اگر وجود ندارد
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// ============================================================
//  توابع کمکی
// ============================================================
function getPersianDate($timestamp = null) {
    if ($timestamp === null) $timestamp = time();
    $jdf = new DateTime('now', new DateTimeZone('Asia/Tehran'));
    $jdf->setTimestamp($timestamp);
    // استفاده از کتابخانه داخلی PHP برای تبدیل تاریخ شمسی
    // با استفاده از IntlCalendar
    $calendar = IntlCalendar::createInstance('Asia/Tehran', 'fa_IR@calendar=persian');
    $calendar->setTime($timestamp * 1000);
    $year = $calendar->get(IntlCalendar::FIELD_YEAR);
    $month = $calendar->get(IntlCalendar::FIELD_MONTH) + 1;
    $day = $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH);
    return sprintf("%04d/%02d/%02d", $year, $month, $day);
}

function formatFileSize($bytes) {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    if ($bytes < 1073741824) return round($bytes / 1048576, 1) . ' MB';
    return round($bytes / 1073741824, 1) . ' GB';
}

function getBackupFiles() {
    global $backupDir;
    $files = glob($backupDir . '/*.php');
    $backups = [];
    foreach ($files as $file) {
        $backups[] = [
            'path' => $file,
            'name' => basename($file),
            'size' => filesize($file),
            'time' => filemtime($file),
            'mtime' => filemtime($file)
        ];
    }
    // مرتب‌سازی از جدید به قدیم
    usort($backups, function($a, $b) {
        return $b['time'] - $a['time'];
    });
    return $backups;
}

function getCurrentCode() {
    global $targetFile;
    if (file_exists($targetFile)) {
        return file_get_contents($targetFile);
    }
    return '';
}

// ============================================================
//  پردازش درخواست‌ها
// ============================================================
$message = '';
$messageType = 'info';

// ذخیره کد جدید
if (isset($_POST['action']) && $_POST['action'] === 'save') {
    $code = isset($_POST['code']) ? $_POST['code'] : '';
    $code = str_replace("\r\n", "\n", $code);
    
    // ایجاد بک‌آپ از فایل فعلی
    if (file_exists($targetFile)) {
        $backupName = 'backup_' . date('Y-m-d_H-i-s') . '.php';
        $backupPath = $backupDir . '/' . $backupName;
        copy($targetFile, $backupPath);
        
        // حذف بک‌آپ‌های اضافی
        $backups = getBackupFiles();
        if (count($backups) > $maxBackups) {
            $toDelete = array_slice($backups, $maxBackups);
            foreach ($toDelete as $del) {
                if (file_exists($del['path'])) {
                    unlink($del['path']);
                }
            }
        }
    }
    
    // ذخیره کد جدید
    file_put_contents($targetFile, $code);
    $message = '✅ فایل با موفقیت به‌روزرسانی شد.';
    $messageType = 'success';
}

// بازگردانی به نسخه قبلی
if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $index = intval($_GET['restore']);
    $backups = getBackupFiles();
    if (isset($backups[$index])) {
        $backupPath = $backups[$index]['path'];
        $code = file_get_contents($backupPath);
        // ایجاد بک‌آپ از وضعیت فعلی قبل از بازگردانی
        if (file_exists($targetFile)) {
            $backupName = 'before_restore_' . date('Y-m-d_H-i-s') . '.php';
            $backupPath2 = $backupDir . '/' . $backupName;
            copy($targetFile, $backupPath2);
        }
        file_put_contents($targetFile, $code);
        $message = '✅ نسخه با موفقیت بازگردانی شد.';
        $messageType = 'success';
    } else {
        $message = '❌ نسخه مورد نظر یافت نشد.';
        $messageType = 'error';
    }
}

// حذف یک بک‌آپ
if (isset($_GET['delete_backup']) && is_numeric($_GET['delete_backup'])) {
    $index = intval($_GET['delete_backup']);
    $backups = getBackupFiles();
    if (isset($backups[$index])) {
        $backupPath = $backups[$index]['path'];
        if (file_exists($backupPath)) {
            unlink($backupPath);
            $message = '✅ بک‌آپ با موفقیت حذف شد.';
            $messageType = 'success';
        }
    }
}

// دریافت کد فعلی
$currentCode = getCurrentCode();
$backups = getBackupFiles();

// ============================================================
//  نمایش صفحه
// ============================================================
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت کد - نسخه‌بندی</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background: #0f172a;
            min-height: 100vh;
            padding: 20px;
            color: #e2e8f0;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: rgba(30, 41, 59, 0.9);
            backdrop-filter: blur(12px);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        h1 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #f1f5f9;
        }
        h1 small {
            font-size: 14px;
            font-weight: 400;
            color: #94a3b8;
        }
        .subtitle {
            color: #94a3b8;
            font-size: 13px;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #334155;
        }
        .subtitle code {
            background: #1e293b;
            padding: 2px 10px;
            border-radius: 6px;
            color: #38bdf8;
            font-size: 12px;
        }

        /* Message */
        .message {
            padding: 12px 18px;
            border-radius: 12px;
            margin-bottom: 16px;
            font-weight: 500;
            display: none;
        }
        .message.show {
            display: block;
        }
        .message.success {
            background: #064e3b;
            color: #86efac;
            border: 1px solid #22c55e;
        }
        .message.error {
            background: #7f1d1d;
            color: #fca5a5;
            border: 1px solid #ef4444;
        }
        .message.info {
            background: #1e3a5f;
            color: #93c5fd;
            border: 1px solid #3b82f6;
        }

        /* Editor */
        .editor-section {
            margin-bottom: 20px;
        }
        .editor-section label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            color: #cbd5e1;
            font-size: 14px;
        }
        .editor-section textarea {
            width: 100%;
            min-height: 450px;
            padding: 16px;
            background: #0f172a;
            color: #e2e8f0;
            border: 2px solid #334155;
            border-radius: 14px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            line-height: 1.7;
            resize: vertical;
            outline: none;
            transition: border-color 0.3s;
            tab-size: 4;
            direction: ltr;
            text-align: left;
        }
        .editor-section textarea:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
            align-items: center;
        }
        .btn {
            padding: 8px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #334155;
            color: #e2e8f0;
            border: 1px solid #475569;
        }
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }
        .btn-primary {
            background: #2563eb;
            color: white;
            border: none;
        }
        .btn-primary:hover {
            background: #3b82f6;
        }
        .btn-success {
            background: #16a34a;
            color: white;
            border: none;
        }
        .btn-success:hover {
            background: #22c55e;
        }
        .btn-danger {
            background: #dc2626;
            color: white;
            border: none;
        }
        .btn-danger:hover {
            background: #ef4444;
        }
        .btn-outline {
            background: transparent;
            border: 1px solid #475569;
        }
        .btn-outline:hover {
            background: #1e293b;
        }
        .btn-sm {
            padding: 4px 12px;
            font-size: 11px;
        }

        /* File info */
        .file-info {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            padding: 12px 16px;
            background: #1e293b;
            border-radius: 12px;
            margin-bottom: 16px;
            border: 1px solid #334155;
            font-size: 13px;
            color: #94a3b8;
        }
        .file-info strong {
            color: #e2e8f0;
        }
        .file-info .badge {
            background: #2563eb;
            color: white;
            padding: 2px 12px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 600;
        }

        /* Backups list */
        .backups-section {
            margin-top: 16px;
        }
        .backups-section h3 {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #cbd5e1;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .backups-section h3 .count {
            background: #1e293b;
            padding: 0 10px;
            border-radius: 30px;
            font-size: 12px;
            color: #94a3b8;
        }
        .backup-table-wrap {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid #334155;
            background: #1e293b;
        }
        .backup-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        .backup-table th {
            background: #0f172a;
            padding: 10px 12px;
            text-align: center;
            font-weight: 600;
            color: #94a3b8;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #334155;
            white-space: nowrap;
        }
        .backup-table td {
            padding: 8px 12px;
            text-align: center;
            border-bottom: 1px solid #2d3a4f;
            color: #cbd5e1;
            vertical-align: middle;
        }
        .backup-table tr:hover td {
            background: #2d3a4f;
        }
        .backup-table .actions {
            display: flex;
            gap: 4px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .backup-table .actions .btn {
            font-size: 10px;
            padding: 3px 10px;
        }
        .backup-table .empty-row td {
            padding: 30px;
            color: #64748b;
            font-style: italic;
        }
        .backup-table .current-badge {
            background: #22c55e20;
            color: #86efac;
            padding: 2px 12px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 600;
            border: 1px solid #22c55e40;
        }

        /* Responsive */
        @media (max-width: 768px) {
            body { padding: 12px; }
            .container { padding: 16px; }
            .editor-section textarea { min-height: 300px; font-size: 12px; }
            .toolbar { flex-direction: column; align-items: stretch; }
            .toolbar .btn { justify-content: center; }
            .backup-table { font-size: 11px; }
            .backup-table th, .backup-table td { padding: 6px 8px; }
            .file-info { flex-direction: column; gap: 6px; }
        }
        @media (max-width: 480px) {
            .backup-table .actions { flex-direction: column; align-items: center; }
            .backup-table .actions .btn { width: 100%; justify-content: center; }
        }

        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: #1e293b;
            border-radius: 10px;
        }
        ::-webkit-scrollbar-thumb {
            background: #475569;
            border-radius: 10px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #64748b;
        }

        /* Keyboard shortcut hint */
        .shortcut-hint {
            font-size: 11px;
            color: #64748b;
            margin-top: 4px;
        }
        .shortcut-hint kbd {
            background: #1e293b;
            padding: 1px 8px;
            border-radius: 4px;
            border: 1px solid #334155;
            font-size: 10px;
            font-family: monospace;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>
        📝 مدیریت کد
        <small>نسخه‌بندی خودکار</small>
    </h1>
    <div class="subtitle">
        فایل هدف: <code><?php echo htmlspecialchars($targetFile); ?></code>
        &nbsp;|&nbsp; مسیر بک‌آپ: <code><?php echo htmlspecialchars($backupDir); ?></code>
        &nbsp;|&nbsp; تعداد بک‌آپ‌ها: <strong><?php echo count($backups); ?></strong>
    </div>

    <!-- پیام -->
    <?php if ($message): ?>
    <div class="message show <?php echo $messageType; ?>">
        <?php echo $message; ?>
    </div>
    <?php endif; ?>

    <!-- اطلاعات فایل -->
    <div class="file-info">
        <span>📄 <strong>فایل فعلی:</strong> <?php echo htmlspecialchars(basename($targetFile)); ?></span>
        <span>📦 <strong>حجم:</strong> <?php echo file_exists($targetFile) ? formatFileSize(filesize($targetFile)) : '0 B'; ?></span>
        <span>🕒 <strong>آخرین تغییر:</strong> <?php echo file_exists($targetFile) ? getPersianDate(filemtime($targetFile)) . ' - ' . date('H:i:s', filemtime($targetFile)) : '-'; ?></span>
        <span class="badge"><?php echo count($backups); ?> نسخه پشتیبان</span>
    </div>

    <!-- ویرایشگر -->
    <form method="POST" action="" id="codeForm">
        <div class="editor-section">
            <label for="codeEditor">✏️ کد فایل (ویرایش مستقیم)</label>
            <textarea id="codeEditor" name="code" spellcheck="false"><?php echo htmlspecialchars($currentCode); ?></textarea>
            <div class="shortcut-hint">
                <kbd>Ctrl+S</kbd> ذخیره &nbsp;|&nbsp; <kbd>Ctrl+Z</kbd> بازگشت
            </div>
        </div>
        <div class="toolbar">
            <input type="hidden" name="action" value="save">
            <button type="submit" class="btn btn-primary" id="saveBtn">💾 ذخیره فایل</button>
            <button type="button" class="btn btn-success" id="executeBtn">▶️ اجرا (Preview)</button>
            <button type="button" class="btn btn-outline" id="formatBtn">🧹 فرمت‌بندی</button>
            <span style="flex:1;"></span>
            <span style="font-size:12px;color:#64748b;" id="statusText">آماده</span>
        </div>
    </form>

    <!-- لیست بک‌آپ‌ها -->
    <div class="backups-section">
        <h3>
            📋 نسخه‌های پشتیبان
            <span class="count"><?php echo count($backups); ?></span>
        </h3>

        <div class="backup-table-wrap">
            <table class="backup-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>نام فایل</th>
                        <th>تاریخ</th>
                        <th>ساعت</th>
                        <th>حجم</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($backups)): ?>
                    <tr>
                        <td colspan="7" class="empty-row">هنوز هیچ نسخه پشتیبانی ثبت نشده است.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($backups as $index => $backup): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td style="text-align:right;direction:ltr;font-size:11px;font-family:monospace;"><?php echo htmlspecialchars($backup['name']); ?></td>
                        <td><?php echo getPersianDate($backup['time']); ?></td>
                        <td><?php echo date('H:i:s', $backup['time']); ?></td>
                        <td><?php echo formatFileSize($backup['size']); ?></td>
                        <td>
                            <?php if ($backup['name'] === basename($targetFile)): ?>
                            <span class="current-badge">فعلی</span>
                            <?php else: ?>
                            <span style="color:#64748b;">پشتیبان</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="actions">
                                <a href="?restore=<?php echo $index; ?>" class="btn btn-sm btn-success" onclick="return confirm('بازگردانی به این نسخه؟')">↩️ بازگردانی</a>
                                <a href="?delete_backup=<?php echo $index; ?>" class="btn btn-sm btn-danger" onclick="return confirm('حذف این نسخه پشتیبان؟')">🗑️ حذف</a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// ============================================================
//  کلاینت ساید - امکانات اضافی
// ============================================================

document.addEventListener('DOMContentLoaded', function() {
    const textarea = document.getElementById('codeEditor');
    const saveBtn = document.getElementById('saveBtn');
    const executeBtn = document.getElementById('executeBtn');
    const formatBtn = document.getElementById('formatBtn');
    const statusText = document.getElementById('statusText');
    const form = document.getElementById('codeForm');

    // ============================================================
    //  ذخیره با Ctrl+S
    // ============================================================
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            if (document.activeElement === textarea || document.activeElement === document.body) {
                form.submit();
                statusText.textContent = '✅ ذخیره شد!';
                setTimeout(() => {
                    statusText.textContent = 'آماده';
                }, 2000);
            }
        }
    });

    // ============================================================
    //  دکمه اجرا (باز کردن در پنجره جدید)
    // ============================================================
    executeBtn.addEventListener('click', function() {
        const code = textarea.value;
        // ذخیره موقت در localStorage و باز کردن در window
        const blob = new Blob([code], { type: 'text/html;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        window.open(url, '_blank');
        statusText.textContent = '👀 پنجره پیش‌نمایش باز شد';
        setTimeout(() => {
            statusText.textContent = 'آماده';
        }, 3000);
    });

    // ============================================================
    //  فرمت‌بندی ساده (مرتب‌سازی کد)
    // ============================================================
    formatBtn.addEventListener('click', function() {
        const code = textarea.value;
        // یک فرمت‌بندی ساده: حذف فاصله‌های اضافی آخر خطوط
        const formatted = code
            .split('\n')
            .map(line => line.replace(/\s+$/, ''))
            .join('\n');
        textarea.value = formatted;
        statusText.textContent = '🧹 فرمت‌بندی شد';
        setTimeout(() => {
            statusText.textContent = 'آماده';
        }, 1500);
    });

    // ============================================================
    //  شمارش خطوط (نمایش در status)
    // ============================================================
    textarea.addEventListener('input', function() {
        const lines = this.value.split('\n').length;
        const chars = this.value.length;
        statusText.textContent = `📄 ${lines} خط | ${chars} کاراکتر`;
    });

    // ============================================================
    //  نمایش خطای پیام‌ها با انیمیشن
    // ============================================================
    const msg = document.querySelector('.message');
    if (msg) {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.5s';
            msg.style.opacity = '0.8';
        }, 3000);
        setTimeout(() => {
            msg.style.opacity = '0';
            setTimeout(() => {
                msg.style.display = 'none';
            }, 500);
        }, 7000);
    }

    // ============================================================
    //  تایید قبل از خروج با تغییرات ذخیره نشده
    // ============================================================
    let originalCode = textarea.value;
    window.addEventListener('beforeunload', function(e) {
        if (textarea.value !== originalCode) {
            e.preventDefault();
            e.returnValue = 'تغییرات ذخیره نشده است. آیا مطمئن هستید؟';
            return e.returnValue;
        }
    });

    // وقتی فرم ارسال شد، originalCode رو به‌روز کن
    form.addEventListener('submit', function() {
        originalCode = textarea.value;
    });

    console.log('🚀 مدیر کد با نسخه‌بندی راه‌اندازی شد!');
    console.log('📋 تعداد بک‌آپ‌ها:', <?php echo count($backups); ?>);
});
</script>

</body>
</html>