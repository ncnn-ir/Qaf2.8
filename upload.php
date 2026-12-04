<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$baseUploadDir = __DIR__ . '/uploads/';
$maxFileSize   = 10 * 1024 * 1024;
$maxFiles      = 20;

$allowedExt = [
    'jpg','jpeg','png','gif','webp','svg','bmp','ico','avif',
    'pdf','doc','docx','xls','xlsx','ppt','pptx','txt','md','csv',
    'json','xml','html','css','js','zip','rar','7z',
    'mp3','wav','ogg','mp4','webm','mov','avi','mkv',
    'ttf','otf','woff','woff2'
];

if (!is_dir($baseUploadDir)) @mkdir($baseUploadDir, 0755, true);

$projectId = isset($_POST['projectId'])
    ? preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$_POST['projectId'])
    : '';
$uploadDir = $projectId !== '' ? $baseUploadDir . $projectId . '/' : $baseUploadDir;
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

if (!isset($_FILES['files'])) {
    echo json_encode(['success' => false, 'error' => 'no_files'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (count($_FILES['files']['name']) > $maxFiles) {
    echo json_encode(['success' => false, 'error' => "حداکثر {$maxFiles} فایل"], JSON_UNESCAPED_UNICODE);
    exit;
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? '';
$folder = dirname($_SERVER['SCRIPT_NAME'] ?? '');
$folder = ($folder !== '/' && $folder !== '\\') ? rtrim($folder, '/\\') . '/' : '/';

$uploadedUrls = [];
$errors = [];

foreach ($_FILES['files']['name'] as $i => $origName) {
    $tmpName = $_FILES['files']['tmp_name'][$i] ?? '';
    $err  = $_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
    $size = (int)($_FILES['files']['size'][$i] ?? 0);

    if ($err !== UPLOAD_ERR_OK)       { $errors[] = "خطا در آپلود: {$origName}"; continue; }
    if ($size > $maxFileSize)          { $errors[] = "فایل خیلی بزرگ: {$origName}"; continue; }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) { $errors[] = "فرمت غیرمجاز: {$origName}"; continue; }

    $base = pathinfo($origName, PATHINFO_FILENAME);
    $base = preg_replace('/[^\p{L}\p{N}_\-\. ]/u', '_', $base);
    $base = preg_replace('/\s+/', '_', trim((string)$base));
    if ($base === '' || $base === null) $base = 'file_' . time();
    $safeName = $base . '.' . $ext;

    $destination = $uploadDir . $safeName;
    if (file_exists($destination)) {
        $counter = 1;
        do {
            $safeName = $base . '_' . $counter . '.' . $ext;
            $destination = $uploadDir . $safeName;
            $counter++;
        } while (file_exists($destination) && $counter < 9999);
    }

    if (!move_uploaded_file($tmpName, $destination)) { $errors[] = "خطا در ذخیره: {$origName}"; continue; }

    $rel = ltrim(str_replace(__DIR__, '', $destination), '/\\');
    $uploadedUrls[] = [
        'originalName' => $origName,
        'savedName'    => $safeName,
        'size'         => $size,
        'type'         => function_exists('mime_content_type') ? (mime_content_type($destination) ?: '') : '',
        'url'          => "{$protocol}://{$host}{$folder}{$rel}",
    ];
}

if (!empty($errors) && empty($uploadedUrls)) {
    echo json_encode(['success' => false, 'error' => implode(' | ', $errors)], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['success' => true, 'files' => $uploadedUrls, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
}