<?php
/**
 * ============================================================
 *  QAF AUTO UPDATER v1.0
 *  بروزرسانی خودکار فایل‌های پروژه قاف
 *  نویسنده: تیم قاف
 * ============================================================
 *
 *  طرز استفاده:
 *  1. این فایل را کنار index.html قرار دهید
 *  2. در مرورگر باز کنید
 *  3. دکمه «شروع بروزرسانی» را بزنید
 *  4. بعد از اتمام، این فایل را حذف کنید
 */

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

session_start();

define('QAF_UPDATER_VER', '1.0.0');
define('QAF_BACKUP_DIR', __DIR__ . '/_qaf_backups_' . date('Ymd_His'));

/* ---------- تولید توکن امنیتی ---------- */
if (empty($_SESSION['qaf_upd_token'])) {
    $_SESSION['qaf_upd_token'] = bin2hex(random_bytes(16));
}
$TOKEN = $_SESSION['qaf_upd_token'];

/* ---------- هدرها ---------- */
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

/* ============================================================
   HELPERS
   ============================================================ */
$report = [];
$errors = [];

function qaf_backup(string $path): ?string {
    if (!is_file($path)) return null;
    if (!is_dir(QAF_BACKUP_DIR)) @mkdir(QAF_BACKUP_DIR, 0755, true);
    $bak = QAF_BACKUP_DIR . '/' . basename($path) . '.' . date('His') . '.bak';
    return @copy($path, $bak) ? basename($bak) : null;
}

function qaf_write(string $path, string $content, array &$report): bool {
    $name    = basename($path);
    $exists  = is_file($path);
    $oldSize = $exists ? filesize($path) : 0;
    $backup  = $exists ? qaf_backup($path) : null;

    $bytes = @file_put_contents($path, $content, LOCK_EX);
    if ($bytes === false) {
        $report[] = [
            'file'   => $name,
            'status' => 'error',
            'msg'    => 'نوشتن ناموفق — دسترسی پوشه را بررسی کنید',
        ];
        return false;
    }
    $report[] = [
        'file'    => $name,
        'status'  => $exists ? 'updated' : 'created',
        'bytes'   => $bytes,
        'oldSize' => $oldSize,
        'backup'  => $backup,
    ];
    return true;
}

function qaf_patch_index(string $path, array &$report): bool {
    if (!is_file($path)) {
        $report[] = ['file' => 'index.html', 'status' => 'error', 'msg' => 'فایل یافت نشد'];
        return false;
    }
    $html = @file_get_contents($path);
    if ($html === false) {
        $report[] = ['file' => 'index.html', 'status' => 'error', 'msg' => 'خواندن ناموفق'];
        return false;
    }
    $backup = qaf_backup($path);
    $changes = [];
    $wasPatched = false;

    /* ---- 1) تزریق لینک manifest ---- */
    if (strpos($html, 'rel="manifest"') === false) {
        $patterns = [
            '/(<link\s+rel="icon"[^>]*>\s*\n?)/i',
            '/(<link\s+rel="apple-touch-icon"[^>]*>\s*\n?)/i',
            '/(<meta\s+charset=[^>]*>\s*\n?)/i',
            '/(<head[^>]*>\s*\n?)/i',
        ];
        $pwaBlock = <<<'QAF_PWA_HEAD'
<!-- QAF_PWA_META -->
<link rel="manifest" href="manifest.json">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="قاف">
<meta name="mobile-web-app-capable" content="yes">
<link rel="apple-touch-icon" href="https://ncnn.ir/oi/Qaf.webp">
<!-- /QAF_PWA_META -->
QAF_PWA_HEAD;
        foreach ($patterns as $p) {
            if (preg_match($p, $html, $m)) {
                $html = preg_replace($p, $m[0] . "\n" . $pwaBlock . "\n", $html, 1);
                $changes[] = 'manifest-meta';
                $wasPatched = true;
                break;
            }
        }
    } else {
        $changes[] = 'manifest-meta-exists';
    }

    /* ---- 2) تزریق اسکریپت Service Worker ---- */
    $alreadyHasSW = strpos($html, 'QAF_SW_REGISTER') !== false
        || preg_match('/navigator\.serviceWorker\.register\s*\(\s*[\'"]sw\.js[\'"]/', $html);
    if (!$alreadyHasSW) {
        $swBlock = <<<'QAF_SW_SCRIPT'
<!-- QAF_SW_REGISTER -->
<script>
(function () {
  if (!('serviceWorker' in navigator)) return;
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('sw.js', { scope: './' })
      .then(function (reg) {
        console.log('%c✅ QAF SW registered', 'color:#20c997;font-weight:bold', reg.scope);
        reg.addEventListener('updatefound', function () {
          var nw = reg.installing;
          if (!nw) return;
          nw.addEventListener('statechange', function () {
            if (nw.state === 'installed' && navigator.serviceWorker.controller) {
              if (typeof toast === 'function') toast('🔄 نسخه جدید آماده — رفرش کنید', 'warn');
            }
          });
        });
      })
      .catch(function (e) { console.warn('QAF SW register failed:', e); });
  });
})();

/* دکمه نصب PWA */
var _qafInstallPrompt = null;
window.addEventListener('beforeinstallprompt', function (e) {
  e.preventDefault();
  _qafInstallPrompt = e;
  var header = document.querySelector('.hdr-l');
  if (!header || document.getElementById('qafInstallBtn')) return;
  var btn = document.createElement('button');
  btn.id = 'qafInstallBtn';
  btn.title = 'نصب اپلیکیشن';
  btn.className = 'icon-btn';
  btn.style.cssText = 'background:linear-gradient(135deg,#7c5cff,#a78bfa);color:#fff;';
  btn.innerHTML = '📥';
  btn.addEventListener('click', async function () {
    if (!_qafInstallPrompt) return;
    _qafInstallPrompt.prompt();
    try { await _qafInstallPrompt.userChoice; } catch (err) {}
    _qafInstallPrompt = null;
    btn.remove();
  });
  header.insertBefore(btn, header.firstChild);
});
window.addEventListener('appinstalled', function () {
  if (typeof toast === 'function') toast('🎉 قاف نصب شد');
});
</script>
<!-- /QAF_SW_REGISTER -->
QAF_SW_SCRIPT;

        if (strpos($html, '</body>') !== false) {
            $html = str_replace('</body>', "\n" . $swBlock . "\n</body>", $html);
            $changes[] = 'service-worker';
            $wasPatched = true;
        }
    } else {
        $changes[] = 'service-worker-exists';
    }

    if (!$wasPatched) {
        $report[] = [
            'file'   => 'index.html',
            'status' => 'unchanged',
            'msg'    => 'قبلاً با موفقیت پچ شده بود',
            'backup' => $backup,
        ];
        return true;
    }

    $bytes = @file_put_contents($path, $html, LOCK_EX);
    if ($bytes === false) {
        $report[] = ['file' => 'index.html', 'status' => 'error', 'msg' => 'نوشتن ناموفق'];
        return false;
    }
    $report[] = [
        'file'    => 'index.html',
        'status'  => 'patched',
        'bytes'   => $bytes,
        'backup'  => $backup,
        'changes' => $changes,
    ];
    return true;
}

/* ============================================================
   اجرای بروزرسانی
   ============================================================ */
$didRun = false;
$runAt  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted = $_POST['token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!hash_equals($TOKEN, (string)$posted)) {
        $errors[] = 'توکن امنیتی نامعتبر است. صفحه را رفرش کنید.';
    } elseif ($action === 'update') {
        $didRun = true;
        $runAt  = date('Y-m-d H:i:s');

        /* ------- بررسی پوشه ------- */
        if (!is_file(__DIR__ . '/index.html')) {
            $errors[] = 'فایل index.html در این پوشه پیدا نشد. اسکریپت را در پوشه صحیح قرار دهید.';
        }

        /* ====================================================
           ۱. manifest.json
           ==================================================== */
        $manifestContent = <<<'QAF_FILE'
{
  "name": "قاف — استودیوی طراحی پروژه",
  "short_name": "قاف",
  "description": "مدیریت پروژه، رویداد و ایده‌های گروه هنری اقاقیا",
  "lang": "fa",
  "dir": "rtl",
  "start_url": "./index.html",
  "scope": "./",
  "display": "standalone",
  "display_override": ["standalone", "minimal-ui", "browser"],
  "orientation": "portrait",
  "background_color": "#0b0d18",
  "theme_color": "#0b0d18",
  "categories": ["productivity", "business", "utilities"],
  "prefer_related_applications": false,
  "icons": [
    { "src": "https://ncnn.ir/oi/Qaf.webp", "sizes": "192x192", "type": "image/webp", "purpose": "any" },
    { "src": "https://ncnn.ir/oi/Qaf.webp", "sizes": "512x512", "type": "image/webp", "purpose": "any" },
    { "src": "https://ncnn.ir/oi/Qaf.webp", "sizes": "512x512", "type": "image/webp", "purpose": "maskable" },
    { "src": "icon-192.png", "sizes": "192x192", "type": "image/png", "purpose": "any" },
    { "src": "icon-512.png", "sizes": "512x512", "type": "image/png", "purpose": "any maskable" }
  ],
  "shortcuts": [
    { "name": "پروژه جدید", "short_name": "پروژه",   "url": "./index.html?action=new" },
    { "name": "روزنامه",    "short_name": "روزنامه", "url": "./index.html?view=news" },
    { "name": "تاریخچه",    "short_name": "تاریخچه", "url": "./index.html?view=history" }
  ]
}
QAF_FILE;
        qaf_write(__DIR__ . '/manifest.json', $manifestContent, $report);

        /* ====================================================
           ۲. sw.js
           ==================================================== */
        $swContent = <<<'QAF_FILE'
/* ============================================================
   Service Worker — قاف ۲.۴
   استراتژی: Cache First برای استاتیک، Network First برای API
   ============================================================ */

const CACHE_VERSION = 'qaf-v24';
const CACHE_STATIC  = CACHE_VERSION + '-static';
const CACHE_DYNAMIC = CACHE_VERSION + '-dynamic';
const CACHE_IMAGES  = CACHE_VERSION + '-images';

const STATIC_ASSETS = [
  './',
  './index.html',
  './manifest.json',
  './offline.html',
  'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
  'https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js',
  'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800;900&display=swap'
];

const NETWORK_ONLY_PATTERNS = [/save\.php/, /sync\.php/, /upload\.php/, /\/api\//, /ipify\.org/];
const IMAGE_PATTERNS = [/\.(png|jpg|jpeg|gif|webp|svg|avif|ico)$/i, /ncnn\.ir/];

self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(CACHE_STATIC).then(cache =>
      Promise.allSettled(STATIC_ASSETS.map(url => cache.add(url).catch(() => null)))
    )
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(k => !k.startsWith(CACHE_VERSION)).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  if (NETWORK_ONLY_PATTERNS.some(p => p.test(url.href))) {
    event.respondWith(networkFirst(req, CACHE_DYNAMIC));
    return;
  }
  if (IMAGE_PATTERNS.some(p => p.test(url.pathname))) {
    event.respondWith(cacheFirst(req, CACHE_IMAGES));
    return;
  }
  if (req.mode === 'navigate') {
    event.respondWith(navigationHandler(req));
    return;
  }
  event.respondWith(cacheFirst(req, CACHE_STATIC));
});

async function cacheFirst(req, cacheName) {
  const cache = await caches.open(cacheName);
  const cached = await cache.match(req);
  if (cached) return cached;
  try {
    const net = await fetch(req);
    if (net && net.status === 200) cache.put(req, net.clone());
    return net;
  } catch (e) {
    return new Response('Offline', { status: 503, statusText: 'Offline' });
  }
}

async function networkFirst(req, cacheName) {
  const cache = await caches.open(cacheName);
  try {
    const net = await fetch(req, { cache: 'no-store' });
    if (net && net.status === 200) cache.put(req, net.clone());
    return net;
  } catch (e) {
    const cached = await cache.match(req);
    if (cached) return cached;
    return new Response(JSON.stringify({ success: false, error: 'offline' }), {
      status: 503, headers: { 'Content-Type': 'application/json' }
    });
  }
}

async function navigationHandler(req) {
  try {
    const net = await fetch(req);
    if (net && net.status === 200) {
      const cache = await caches.open(CACHE_STATIC);
      cache.put(req, net.clone());
    }
    return net;
  } catch (e) {
    const cache = await caches.open(CACHE_STATIC);
    const cached = await cache.match('./index.html') || await cache.match('./');
    if (cached) return cached;
    const offline = await cache.match('./offline.html');
    if (offline) return offline;
    return new Response('<h1>Offline</h1>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }
}

self.addEventListener('message', event => {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
  if (event.data && event.data.type === 'CLEAR_CACHE') {
    caches.keys().then(keys => keys.forEach(k => caches.delete(k)));
  }
});
QAF_FILE;
        qaf_write(__DIR__ . '/sw.js', $swContent, $report);

        /* ====================================================
           ۳. offline.html
           ==================================================== */
        $offlineContent = <<<'QAF_FILE'
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0b0d18">
<title>آفلاین — قاف</title>
<link rel="icon" type="image/webp" href="https://ncnn.ir/oi/Qaf.webp">
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Vazirmatn',system-ui,sans-serif;background:radial-gradient(circle at 50% 50%,#15182a 0%,#08091a 70%,#04050f 100%);min-height:100dvh;display:flex;align-items:center;justify-content:center;color:#eef1fa;padding:20px;direction:rtl;overflow:hidden}
.container{text-align:center;padding:2.5rem 2rem;max-width:420px;width:100%;background:rgba(24,28,46,.88);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.09);border-radius:24px;box-shadow:0 22px 60px -20px rgba(0,0,0,.7);animation:popIn .5s cubic-bezier(.34,1.4,.5,1)}
@keyframes popIn{from{opacity:0;transform:scale(.92)}to{opacity:1;transform:none}}
.logo{width:70px;height:70px;border-radius:20px;margin:0 auto 1rem;background:linear-gradient(135deg,#7c5cff,#a78bfa);display:grid;place-items:center;color:#fff;font-size:2rem;font-weight:900;box-shadow:0 10px 30px rgba(124,92,255,.5)}
.icon{font-size:3.5rem;margin-bottom:1rem;animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.7;transform:scale(1.05)}}
h1{font-size:1.4rem;margin-bottom:.6rem;font-weight:900}
p{opacity:.85;margin-bottom:1.8rem;line-height:1.9;font-size:.85rem}
.btn{background:linear-gradient(135deg,#7c5cff,#a78bfa);color:#fff;border:none;padding:12px 28px;border-radius:50px;font-size:.9rem;font-weight:700;cursor:pointer;font-family:inherit;transition:all .3s cubic-bezier(.34,1.4,.5,1);box-shadow:0 6px 20px rgba(124,92,255,.4)}
.btn:hover{transform:translateY(-2px) scale(1.03);box-shadow:0 10px 28px rgba(124,92,255,.6)}
.btn:active{transform:scale(.96)}
.status{margin-top:1.5rem;padding-top:1.2rem;border-top:1px solid rgba(255,255,255,.09);font-size:.65rem;color:#6e7492;letter-spacing:.1em;font-family:monospace}
.dot{display:inline-block;width:6px;height:6px;border-radius:50%;background:#ff8787;margin-inline-end:6px;vertical-align:middle}
</style>
</head>
<body>
<div class="container">
  <div class="logo">ق</div>
  <div class="icon">📡</div>
  <h1>شما آفلاین هستید</h1>
  <p>اتصال اینترنت قطع است. نگران نباشید — تمام اطلاعات شما به‌صورت محلی ذخیره شده و به‌محض اتصال دوباره، همگام‌سازی خواهد شد.</p>
  <button class="btn" onclick="location.reload()">🔄 تلاش مجدد</button>
  <div class="status"><span class="dot"></span>QAF 2.4 · OFFLINE MODE</div>
</div>
</body>
</html>
QAF_FILE;
        qaf_write(__DIR__ . '/offline.html', $offlineContent, $report);

        /* ====================================================
           ۴. save.php
           ==================================================== */
        $saveContent = <<<'QAF_FILE'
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
QAF_FILE;
        qaf_write(__DIR__ . '/save.php', $saveContent, $report);

        /* ====================================================
           ۵. sync.php
           ==================================================== */
        $syncContent = <<<'QAF_FILE'
<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$dataFile  = __DIR__ . '/projects.json';
$backupDir = __DIR__ . '/backups/';

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function atomicWrite($file, $content) {
    $tmp = $file . '.tmp.' . uniqid('', true);
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
    return @rename($tmp, $file);
}

function rotateBackups($file, $backupDir, $keep = 20) {
    if (!is_file($file)) return;
    if (!is_dir($backupDir)) @mkdir($backupDir, 0755, true);
    @copy($file, $backupDir . 'projects_' . date('Ymd_His') . '.json');
    $files = glob($backupDir . 'projects_*.json') ?: [];
    if (count($files) > $keep) {
        sort($files);
        foreach (array_slice($files, 0, count($files) - $keep) as $f) @unlink($f);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!is_file($dataFile)) jsonResponse(['success' => true, 'projects' => [], 'meta' => ['empty' => true]]);
    $raw = @file_get_contents($dataFile);
    $projects = json_decode($raw, true);
    if (!is_array($projects)) $projects = [];
    jsonResponse([
        'success' => true,
        'projects' => $projects,
        'meta' => [
            'count'    => count($projects),
            'modified' => date('c', filemtime($dataFile) ?: time()),
            'size'     => filesize($dataFile) ?: 0,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    if (strlen($rawInput) > 5 * 1024 * 1024) jsonResponse(['success' => false, 'error' => 'payload_too_large'], 413);
    $input = json_decode($rawInput, true);
    if (!is_array($input) || !isset($input['projects'])) jsonResponse(['success' => false, 'error' => 'no_projects'], 400);
    $projects = $input['projects'];
    if (!is_array($projects)) jsonResponse(['success' => false, 'error' => 'invalid_projects'], 400);

    if (!empty($input['merge']) && is_file($dataFile)) {
        $existing = json_decode(@file_get_contents($dataFile), true);
        if (is_array($existing)) $projects = array_merge($existing, $projects);
    }

    rotateBackups($dataFile, $backupDir, 20);
    $json = json_encode($projects, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (atomicWrite($dataFile, $json) === false) jsonResponse(['success' => false, 'error' => 'write_failed'], 500);
    jsonResponse(['success' => true, 'saved' => count($projects), 'at' => date('c')]);
}

jsonResponse(['success' => false, 'error' => 'method_not_allowed'], 405);
QAF_FILE;
        qaf_write(__DIR__ . '/sync.php', $syncContent, $report);

        /* ====================================================
           ۶. upload.php
           ==================================================== */
        $uploadContent = <<<'QAF_FILE'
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
QAF_FILE;
        qaf_write(__DIR__ . '/upload.php', $uploadContent, $report);

        /* ====================================================
           ۷. پچ index.html
           ==================================================== */
        qaf_patch_index(__DIR__ . '/index.html', $report);
    }
}

/* ------- Self-delete ------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'selfdelete') {
    $posted = $_POST['token'] ?? '';
    if (hash_equals($TOKEN, (string)$posted)) {
        @unlink(__FILE__);
        header('Location: ' . basename(dirname(__FILE__)) . '/');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>بروزرسانی خودکار قاف</title>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Vazirmatn',system-ui,sans-serif;background:radial-gradient(circle at 50% 50%,#15182a 0%,#08091a 70%,#04050f 100%);min-height:100dvh;padding:24px 12px;color:#eef1fa;direction:rtl;line-height:1.8}
.wrap{max-width:820px;margin:0 auto}
.card{background:rgba(24,28,46,.88);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.09);border-radius:20px;padding:24px;margin-bottom:16px;box-shadow:0 22px 60px -20px rgba(0,0,0,.7)}
.logo{width:60px;height:60px;border-radius:18px;margin:0 auto 14px;background:linear-gradient(135deg,#7c5cff,#a78bfa);display:grid;place-items:center;color:#fff;font-size:1.8rem;font-weight:900;box-shadow:0 10px 30px rgba(124,92,255,.5)}
h1{font-size:1.4rem;font-weight:900;text-align:center;margin-bottom:6px}
h2{font-size:1.1rem;font-weight:800;margin-bottom:14px;color:#a78bfa}
.sub{text-align:center;color:#a4a9c9;font-size:.82rem;margin-bottom:20px}
.files-list{display:flex;flex-direction:column;gap:6px;margin-bottom:16px}
.file-row{display:flex;align-items:center;gap:10px;padding:10px 14px;background:rgba(124,92,255,.05);border:1px solid rgba(255,255,255,.09);border-radius:10px;font-family:monospace;font-size:.78rem;color:#eef1fa;direction:ltr;text-align:left}
.file-row .ico{font-size:1rem;flex-shrink:0}
.file-row .name{flex:1;font-weight:700}
.file-row .meta{color:#a4a9c9;font-size:.7rem}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:14px 32px;border:none;border-radius:50px;font-family:inherit;font-size:.95rem;font-weight:800;cursor:pointer;transition:all .3s cubic-bezier(.34,1.4,.5,1);text-decoration:none}
.btn-pri{background:linear-gradient(135deg,#7c5cff,#a78bfa);color:#fff;box-shadow:0 10px 26px rgba(124,92,255,.5);width:100%}
.btn-pri:hover{transform:translateY(-3px) scale(1.02);box-shadow:0 14px 34px rgba(124,92,255,.7)}
.btn-pri:active{transform:scale(.97)}
.btn-gho{background:rgba(124,92,255,.1);color:#8b7cf7;border:1px solid rgba(124,92,255,.3)}
.btn-gho:hover{background:rgba(124,92,255,.2);transform:translateY(-2px)}
.btn-err{background:rgba(229,50,45,.15);color:#ff8787;border:1px solid rgba(229,50,45,.3)}
.btn-err:hover{background:rgba(229,50,45,.25);transform:translateY(-2px)}
.report-item{display:flex;align-items:center;gap:12px;padding:12px 14px;margin-bottom:8px;background:rgba(124,92,255,.05);border:1px solid rgba(255,255,255,.09);border-radius:12px;border-inline-start:3px solid #6e7492}
.report-item.ok{border-inline-start-color:#20c997;background:rgba(32,201,151,.06)}
.report-item.updated{border-inline-start-color:#8b7cf7;background:rgba(124,92,255,.08)}
.report-item.created{border-inline-start-color:#3bc9db;background:rgba(34,184,207,.07)}
.report-item.patched{border-inline-start-color:#e0b45c;background:rgba(224,180,92,.07)}
.report-item.unchanged{border-inline-start-color:#6e7492;opacity:.75}
.report-item.error{border-inline-start-color:#ff8787;background:rgba(229,50,45,.08)}
.report-item .status-ico{font-size:1.4rem;flex-shrink:0;width:30px;text-align:center}
.report-item .info{flex:1;min-width:0}
.report-item .fname{font-family:monospace;font-weight:800;font-size:.85rem;direction:ltr;text-align:left}
.report-item .detail{color:#a4a9c9;font-size:.7rem;margin-top:3px}
.report-item .badge{font-size:.65rem;padding:3px 10px;border-radius:20px;font-weight:700;white-space:nowrap}
.badge.ok{background:rgba(32,201,151,.2);color:#20c997}
.badge.updated{background:rgba(124,92,255,.2);color:#a78bfa}
.badge.created{background:rgba(34,184,207,.2);color:#3bc9db}
.badge.patched{background:rgba(224,180,92,.2);color:#e0b45c}
.badge.unchanged{background:rgba(110,116,146,.2);color:#a4a9c9}
.badge.error{background:rgba(229,50,45,.25);color:#ff8787}
.warn{background:rgba(255,192,120,.1);border:1px solid rgba(255,192,120,.3);color:#ffc078;padding:14px;border-radius:12px;font-size:.8rem;margin-bottom:16px}
.warn strong{color:#ffc078;display:block;margin-bottom:6px}
.warn ul{padding-inline-start:20px;line-height:2;font-size:.78rem}
.success-box{background:rgba(32,201,151,.12);border:1px solid rgba(32,201,151,.35);color:#20c997;padding:16px;border-radius:12px;font-size:.85rem;text-align:center;font-weight:700;margin-bottom:14px}
.success-box .big{font-size:2.4rem;display:block;margin-bottom:6px}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
.actions form{flex:1;min-width:200px}
.actions .btn{width:100%}
.code-inline{background:rgba(124,92,255,.15);padding:2px 8px;border-radius:6px;font-family:monospace;font-size:.75rem;color:#c5beff;direction:ltr;display:inline-block}
.hr{height:1px;background:rgba(255,255,255,.09);margin:16px 0}
.footnote{text-align:center;color:#6e7492;font-size:.7rem;font-family:monospace;letter-spacing:.05em}
</style>
</head>
<body>
<div class="wrap">

<?php if (!$didRun): ?>

  <div class="card">
    <div class="logo">ق</div>
    <h1>بروزرسانی خودکار قاف</h1>
    <div class="sub">نسخه اسکریپت: <?= QAF_UPDATER_VER ?> · پوشه: <span class="code-inline"><?= htmlspecialchars(basename(__DIR__), ENT_QUOTES, 'UTF-8') ?></span></div>

    <?php if (!is_file(__DIR__ . '/index.html')): ?>
      <div class="warn">
        <strong>⚠️ فایل index.html پیدا نشد</strong>
        این اسکریپت را در همان پوشه‌ای قرار دهید که فایل <span class="code-inline">index.html</span> پروژه قاف وجود دارد.
      </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
      <div class="warn">
        <strong>خطاها:</strong>
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <h2>📦 فایل‌هایی که بروزرسانی می‌شوند</h2>
    <div class="files-list">
      <div class="file-row"><span class="ico">📱</span><span class="name">manifest.json</span><span class="meta">تنظیمات PWA</span></div>
      <div class="file-row"><span class="ico">⚙️</span><span class="name">sw.js</span><span class="meta">Service Worker</span></div>
      <div class="file-row"><span class="ico">📡</span><span class="name">offline.html</span><span class="meta">صفحه آفلاین</span></div>
      <div class="file-row"><span class="ico">💾</span><span class="name">save.php</span><span class="meta">ذخیره متن (با فارسی سالم)</span></div>
      <div class="file-row"><span class="ico">🔄</span><span class="name">sync.php</span><span class="meta">همگام‌سازی (اتمیک + بک‌آپ)</span></div>
      <div class="file-row"><span class="ico">📤</span><span class="name">upload.php</span><span class="meta">آپلود ایمن فایل</span></div>
      <div class="file-row"><span class="ico">🧩</span><span class="name">index.html</span><span class="meta">پچ PWA (فقط یک‌بار)</span></div>
    </div>

    <div class="warn">
      <strong>📌 نکات مهم قبل از ادامه</strong>
      <ul>
        <li>از همه فایل‌های موجود، بک‌آپ خودکار در پوشه <span class="code-inline">_qaf_backups_*</span> گرفته می‌شود.</li>
        <li>فایل <span class="code-inline">index.html</span> فقط یک‌بار پچ می‌شود؛ اجرای مجدد مشکلی ندارد.</li>
        <li>بعد از اتمام، این اسکریپت را از سرور حذف کنید.</li>
      </ul>
    </div>

    <form method="post">
      <input type="hidden" name="token" value="<?= htmlspecialchars($TOKEN, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="update">
      <button type="submit" class="btn btn-pri">🚀 شروع بروزرسانی</button>
    </form>
  </div>

<?php else: ?>

  <div class="card">
    <div class="success-box">
      <span class="big">✅</span>
      بروزرسانی با موفقیت انجام شد
      <div style="font-size:.72rem;font-weight:400;margin-top:8px;opacity:.85"><?= htmlspecialchars($runAt ?? '', ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <h2>📋 گزارش</h2>

    <?php foreach ($report as $r):
      $status = $r['status'];
      $ico = [
        'ok'        => '✅',
        'updated'   => '♻️',
        'created'   => '🆕',
        'patched'   => '🧩',
        'unchanged' => '⚪',
        'error'     => '❌',
      ][$status] ?? 'ℹ️';
      $label = [
        'ok'        => 'موفق',
        'updated'   => 'جایگزین شد',
        'created'   => 'ایجاد شد',
        'patched'   => 'پچ شد',
        'unchanged' => 'بدون تغییر',
        'error'     => 'خطا',
      ][$status] ?? $status;
    ?>
      <div class="report-item <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
        <span class="status-ico"><?= $ico ?></span>
        <div class="info">
          <div class="fname"><?= htmlspecialchars($r['file'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="detail">
            <?php if (isset($r['bytes']) && $r['bytes'] > 0): ?>
              <?= number_format((int)$r['bytes']) ?> بایت نوشته شد
              <?php if (!empty($r['oldSize']) && $r['oldSize'] != $r['bytes']): ?>
                · قبلاً <?= number_format((int)$r['oldSize']) ?> بایت
              <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($r['changes']) && is_array($r['changes'])): ?>
              · تغییرات: <?= htmlspecialchars(implode(', ', $r['changes']), ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
            <?php if (!empty($r['msg'])): ?>
              <?= htmlspecialchars($r['msg'], ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
            <?php if (!empty($r['backup'])): ?>
              · بک‌آپ: <span class="code-inline"><?= htmlspecialchars($r['backup'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
          </div>
        </div>
        <span class="badge <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"><?= $label ?></span>
      </div>
    <?php endforeach; ?>

    <?php if (is_dir(QAF_BACKUP_DIR)): ?>
      <div class="warn" style="background:rgba(124,92,255,.08);border-color:rgba(124,92,255,.3);color:#a78bfa">
        <strong>📦 پوشه بک‌آپ:</strong>
        <span class="code-inline"><?= htmlspecialchars(basename(QAF_BACKUP_DIR), ENT_QUOTES, 'UTF-8') ?></span>
        — در صورت مشکل می‌توانید فایل‌های قبلی را از آنجا بازیابی کنید.
      </div>
    <?php endif; ?>

    <div class="hr"></div>

    <h2>🧪 مرحله بعدی — تست کنید</h2>
    <div class="warn" style="background:rgba(32,201,151,.08);border-color:rgba(32,201,151,.3);color:#20c997">
      <strong>✓ چک‌لیست تست PWA</strong>
      <ul style="color:#eef1fa">
        <li>صفحه را رفرش کنید و وارد <span class="code-inline">DevTools → Application → Manifest</span> شوید.</li>
        <li>در <span class="code-inline">Application → Service Workers</span> وضعیت <b>activated and is running</b> را ببینید.</li>
        <li>بعد از چند ثانیه، دکمه <b>📥 نصب</b> در هدر ظاهر می‌شود.</li>
        <li>در <span class="code-inline">Network → Offline</span> حالت آفلاین را تست کنید — باید صفحه <span class="code-inline">offline.html</span> نمایش داده شود.</li>
      </ul>
    </div>

    <div class="actions">
      <form method="post" onsubmit="return confirm('این اسکریپت از سرور حذف شود؟ بعد از این کار دوباره قابل اجرا نیست.')">
        <input type="hidden" name="token" value="<?= htmlspecialchars($TOKEN, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="selfdelete">
        <button type="submit" class="btn btn-err">🗑️ حذف این اسکریپت (توصیه می‌شود)</button>
      </form>
      <form method="post">
        <input type="hidden" name="token" value="<?= htmlspecialchars($TOKEN, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="update">
        <button type="submit" class="btn btn-gho">🔄 اجرای مجدد بروزرسانی</button>
      </form>
    </div>
  </div>

<?php endif; ?>

  <div class="footnote">QAF AUTO UPDATER · v<?= QAF_UPDATER_VER ?> · <?= date('Y-m-d H:i') ?></div>

</div>
</body>
</html>