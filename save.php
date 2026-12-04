<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$uploadDir = __DIR__ . '/uploaded_texts/';
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

$action = $_POST['action'] ?? '';

function sendResponse($success, $message = '', $data = []) {
    echo json_encode(
        array_merge(['success' => $success, 'message' => $message], $data),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function sanitizeFilename($name) {
    $name = basename((string)$name);
    $name = preg_replace('/[^\p{L}\p{N}_\-\. ]/u', '_', $name);
    $name = preg_replace('/\s+/', '_', $name);
    if ($name === '' || $name === '.') $name = 'untitled';
    if (!preg_match('/\.txt$/i', $name)) $name .= '.txt';
    return $name;
}

function maxSizeGuard() {
    $limit = 512 * 1024;
    $len = strlen($_POST['content'] ?? '');
    if ($len > $limit) sendResponse(false, 'حجم فایل بیشتر از حد مجاز (512KB) است');
}

switch ($action) {
    case 'list':
        $files = @scandir($uploadDir) ?: [];
        $txtFiles = [];
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'txt') $txtFiles[] = $file;
        }
        sendResponse(true, '', ['files' => $txtFiles]);
        break;

    case 'read':
        $filename = sanitizeFilename($_POST['filename'] ?? '');
        $filepath = $uploadDir . $filename;
        if (!is_file($filepath)) sendResponse(false, 'فایل وجود ندارد');
        $content = @file_get_contents($filepath);
        if ($content === false) sendResponse(false, 'خطا در خواندن فایل');
        sendResponse(true, '', ['content' => $content]);
        break;

    case 'save':
        maxSizeGuard();
        $filename = sanitizeFilename($_POST['filename'] ?? 'untitled');
        $content = (string)($_POST['content'] ?? '');
        $filepath = $uploadDir . $filename;
        if (@file_put_contents($filepath, $content, LOCK_EX) === false) {
            sendResponse(false, 'خطا در ذخیره فایل');
        }
        sendResponse(true, "فایل «{$filename}» با موفقیت ذخیره شد.");
        break;

    case 'update':
        maxSizeGuard();
        $filename = sanitizeFilename($_POST['filename'] ?? '');
        $content = (string)($_POST['content'] ?? '');
        $filepath = $uploadDir . $filename;
        if (!is_file($filepath)) sendResponse(false, 'فایل برای بروزرسانی یافت نشد');
        if (@file_put_contents($filepath, $content, LOCK_EX) === false) {
            sendResponse(false, 'خطا در بروزرسانی');
        }
        sendResponse(true, "فایل «{$filename}» بروزرسانی شد.");
        break;

    case 'delete':
        $filename = sanitizeFilename($_POST['filename'] ?? '');
        $filepath = $uploadDir . $filename;
        if (!is_file($filepath)) sendResponse(false, 'فایل وجود ندارد');
        if (@unlink($filepath)) sendResponse(true, "فایل «{$filename}» حذف شد.");
        sendResponse(false, 'خطا در حذف فایل');
        break;

    default:
        sendResponse(false, 'درخواست نامعتبر');
}