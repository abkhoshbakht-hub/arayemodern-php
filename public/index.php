<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/autoload.php';
require dirname(__DIR__) . '/app/InquiryService.php';

use Araye\Database;
use Araye\InquiryService;
use Araye\RateLimiter;
use Araye\Security;

$cfg = require dirname(__DIR__) . '/config/config.php';
$root = dirname(__DIR__);
$uri = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------- Managed public pages: /content/{lang}/{slug} (published only; no draft/archived; no static hijack) ----------
if (preg_match('#^/content/([^/]+)/([^/]+)$#', $uri, $m)) {
    // $uri already rawurldecoded; validators reject slashes/lang/slug tricks. No user PHP errors.
    \Araye\Controllers\PublicPageController::handle($m[1], $m[2], null, (string)($cfg['app']['url'] ?? 'http://localhost'));
    exit;
}

// ---------- Admin panel (server-side auth + CSRF + RBAC in AdminController) ----------
if ($uri === '/admin' || str_starts_with($uri, '/admin/')) {
    require dirname(__DIR__) . '/admin/index.php';
    exit;
}

function sendJson(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonBody(): array {
    $max = 1024 * 1024;
    $raw = file_get_contents('php://input', false, null, 0, $max + 1);
    if ($raw === false || strlen($raw) > $max) sendJson(413, ['ok'=>false,'error'=>'payload_too_large']);
    if (trim($raw) === '') return [];
    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($type, 'application/x-www-form-urlencoded')) { $a=[]; parse_str($raw,$a); return $a; }
    try { $d = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); return is_array($d) ? $d : []; }
    catch (\Throwable) { sendJson(400, ['ok'=>false,'error'=>'invalid_json']); }
}

// ---------- Public inquiry API ----------
if ($uri === '/api/public/inquiries' && $method === 'POST') {
    Security::startSession();
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (!Security::sameOrigin($origin, $_SERVER['HTTP_HOST'] ?? null)) sendJson(403, ['ok'=>false,'error'=>'bad_origin','message'=>faEnAr('origin', $lang ?? 'fa')]);
    $body = jsonBody();
    $lang = in_array($body['lang'] ?? 'fa', ['fa','en','ar'], true) ? $body['lang'] : 'fa';
    // honeypot silent success
    if (!empty($body['website'])) sendJson(200, ['ok'=>true]);
    // attachments disabled
    if (!empty($body['drawings']) || !empty($_FILES)) sendJson(400, ['ok'=>false,'error'=>'attachments_disabled','message'=>faEnAr('attachments_disabled', $lang)]);
    // rate limit public inquiries (file-based; shared hosting safe). Default 5 per 10 min per IP.
    if (RateLimiter::tooMany('inquiry', Security::clientIp(), 5, 600, $root . '/storage/ratelimit')) {
        sendJson(429, ['ok'=>false,'error'=>'rate_limited','message'=>faEnAr('rate_limited', $lang)]);
    }
    $validation = InquiryService::validate($body);
    if (!$validation['ok']) sendJson(400, ['ok'=>false,'error'=>$validation['error'],'field'=>$validation['field'] ?? null,'message'=>faEnAr($validation['error'], $lang)]);
    try {
        $db = Database::connect($cfg);
        $svc = new InquiryService($db);
        $id = $svc->store($body, Security::clientIp(), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        sendJson(200, ['ok'=>true,'id'=>$id,'message'=>faEnAr('ok', $lang)]);
    } catch (\Throwable $e) {
        Araye\Logger::error('inquiry store failed: ' . $e->getMessage());
        sendJson(503, ['ok'=>false,'error'=>'database_unavailable','message'=>faEnAr('db_unavailable', $lang)]);
    }
}

// helper defined after use in PHP: function declarations hoisted.
function faEnAr(string $key, string $lang): string {
    $m = [
        'ok' => ['fa'=>'درخواست شما ثبت شد. به‌زودی پاسخ می‌دهیم.','en'=>'Your enquiry has been received. We will reply shortly.','ar'=>'تم استلام طلبك. سنرد عليك قريباً.'],
        'name_required' => ['fa'=>'لطفاً نام را پر کنید.','en'=>'Please fill in your name.','ar'=>'يرجى تعبئة الاسم.'],
        'email_invalid' => ['fa'=>'ایمیل معتبر نیست.','en'=>'That email address is not valid.','ar'=>'البريد الإلكتروني غير صالح.'],
        'phone_invalid' => ['fa'=>'شماره تلفن معتبر نیست.','en'=>'That phone number is not valid.','ar'=>'رقم الهاتف غير صالح.'],
        'too_long' => ['fa'=>'متن واردشده طولانی است.','en'=>'Text is too long.','ar'=>'النص طويل جداً.'],
        'attachments_disabled' => ['fa'=>'ارسال فایل پیوست تا تکمیل ذخیره‌سازی امن غیرفعال است.','en'=>'File attachments are disabled until secure storage is ready.','ar'=>'إرفاق الملفات معطّل حتى اكتمال التخزين الآمن.'],
        'rate_limited' => ['fa'=>'تعداد درخواست‌ها زیاد است؛ کمی صبر کنید.','en'=>'Too many requests; please wait.','ar'=>'طلبات كثيرة؛ يرجى الانتظار.'],
        'db_unavailable' => ['fa'=>'ارسال نشد. لطفاً بعداً تلاش کنید.','en'=>'Sending failed. Please try again later.','ar'=>'فشل الإرسال. يرجى المحاولة لاحقاً.'],
        'bad_origin' => ['fa'=>'درخواست غیرمجاز است.','en'=>'Request not allowed.','ar'=>'الطلب غير مسموح.'],
    ];
    return $m[$key][$lang] ?? $m[$key]['fa'] ?? $key;
}

// ---------- DB-managed /fa/about (published record first; static fallback below) ----------
if ($uri === '/fa/about') {
    $aboutStatus = \Araye\Controllers\PublicPageController::renderPublished('fa', 'about');
    if ($aboutStatus === \Araye\Controllers\PublicPageController::PUBLISHED) exit;
}

// ---------- Public static site (unchanged copied frontend) ----------
// Serve existing static file if safe and present.
$safePath = $uri === '/' ? '/index.html' : $uri;
// Docroot is wherever this front controller lives (public/ locally, public_html/ on cPanel).
$candidate = realpath(__DIR__ . '/' . ltrim($safePath, '/'));
$publicRoot = realpath(__DIR__);
if ($candidate && $publicRoot && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR) && is_file($candidate)) {
    $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    $mimes = ['html'=>'text/html; charset=utf-8','css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8','json'=>'application/json; charset=utf-8','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif','svg'=>'image/svg+xml','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2','txt'=>'text/plain; charset=utf-8','xml'=>'application/xml; charset=utf-8'];
    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    readfile($candidate); exit;
}
// extensionless -> .html
$html = realpath(__DIR__ . '/' . ltrim($safePath, '/') . '.html');
if ($html && $publicRoot && str_starts_with($html, $publicRoot . DIRECTORY_SEPARATOR) && is_file($html)) { header('Content-Type: text/html; charset=utf-8'); readfile($html); exit; }
// /fa|/en|/ar homes
if (preg_match('#^/(fa|en|ar)$#', $uri)) { $f = realpath(__DIR__ . '/' . substr($uri,1) . '.html'); if ($f && is_file($f)) { header('Content-Type: text/html; charset=utf-8'); readfile($f); exit; } }

http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo '404 Not Found';
