<?php
declare(strict_types=1);

/* Qaf 2.9 server-side authentication. Configure QAF_ADMIN_PASSWORD_HASH in the hosting environment. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('QAFSESSID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/',
        'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

function qafAuthConfigured(): bool {
    $hash = getenv('QAF_ADMIN_PASSWORD_HASH');
    return is_string($hash) && $hash !== '' && password_get_info($hash)['algo'] !== null;
}
function qafAuthJson(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function qafAuthCsrfValid(): bool {
    $sent = $_SERVER['HTTP_X_QAF_CSRF'] ?? '';
    $known = $_SESSION['qaf_csrf'] ?? '';
    return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
}
function qafAuthRequire(bool $csrf = false): void {
    if (!qafAuthConfigured()) qafAuthJson(['success'=>false,'error'=>'auth_not_configured','message'=>'احراز هویت سرور پیکربندی نشده است'], 503);
    if (empty($_SESSION['qaf_user']) || $_SESSION['qaf_user'] !== 'Amir') qafAuthJson(['success'=>false,'error'=>'unauthorized'], 401);
    if ($csrf && !qafAuthCsrfValid()) qafAuthJson(['success'=>false,'error'=>'csrf_failed'], 403);
}
