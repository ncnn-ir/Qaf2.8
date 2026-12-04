<?php
declare(strict_types=1);
require_once __DIR__ . '/qaf-auth-core.php';

if (!qafAuthConfigured()) qafAuthJson(['success'=>true,'configured'=>false,'authenticated'=>false,'message'=>'برای فعال‌سازی، QAF_ADMIN_PASSWORD_HASH را در محیط PHP تنظیم کنید.']);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    qafAuthJson([
        'success'=>true,'configured'=>true,
        'authenticated'=>!empty($_SESSION['qaf_user']) && $_SESSION['qaf_user']==='Amir',
        'username'=>'Amir',
        'csrf'=>$_SESSION['qaf_csrf'] ?? null
    ]);
}
if ($method !== 'POST') qafAuthJson(['success'=>false,'error'=>'method_not_allowed'],405);
$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) qafAuthJson(['success'=>false,'error'=>'invalid_json'],400);
$action = $input['action'] ?? '';

if ($action === 'logout') {
    if (!qafAuthCsrfValid()) qafAuthJson(['success'=>false,'error'=>'csrf_failed'],403);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p=session_get_cookie_params();
        setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'] ?? '',$p['secure'],$p['httponly']);
    }
    session_destroy();
    qafAuthJson(['success'=>true,'authenticated'=>false]);
}
if ($action !== 'login') qafAuthJson(['success'=>false,'error'=>'unknown_action'],400);

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'qaf-login-' . hash('sha256',$ip) . '.json';
$now=time(); $rate=['start'=>$now,'count'=>0];
if (is_file($rateFile)) {
    $loaded=json_decode((string)@file_get_contents($rateFile),true);
    if (is_array($loaded) && ($now-(int)($loaded['start']??0))<900) $rate=$loaded;
}
if ((int)$rate['count'] >= 5) qafAuthJson(['success'=>false,'error'=>'rate_limited','message'=>'تلاش‌های ورود بیش از حد است؛ ۱۵ دقیقه دیگر تلاش کنید.'],429);

$username = (string)($input['username'] ?? '');
$password = (string)($input['password'] ?? '');
$expectedUser = getenv('QAF_ADMIN_USERNAME') ?: 'Amir';
$hash = getenv('QAF_ADMIN_PASSWORD_HASH') ?: '';
if (hash_equals($expectedUser,$username) && password_verify($password,$hash)) {
    session_regenerate_id(true);
    $_SESSION['qaf_user']='Amir';
    $_SESSION['qaf_csrf']=bin2hex(random_bytes(32));
    @unlink($rateFile);
    qafAuthJson(['success'=>true,'authenticated'=>true,'username'=>'Amir','csrf'=>$_SESSION['qaf_csrf']]);
}
$rate['count']=(int)$rate['count']+1;
@file_put_contents($rateFile,json_encode($rate),LOCK_EX);
@chmod($rateFile,0600);
usleep(350000);
qafAuthJson(['success'=>false,'error'=>'invalid_credentials','message'=>'نام کاربری یا رمز عبور نادرست است.'],401);
