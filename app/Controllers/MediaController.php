<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Admin media management: validated upload + list + authenticated preview.
 * Files live OUTSIDE public (storage/uploads/media); no direct public URL.
 * MIME is detected from file content, names are random, size is capped. RBAC + CSRF + audit.
 */
final class MediaController {
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];

    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (!Auth::can($db, $userId, 'media.manage')) AdminView::forbid();

        $rest = trim(substr($uri, strlen('/admin/media')), '/');

        if ($rest === '' && $method === 'GET') { self::renderList($db); return; }
        if ($rest === 'upload' && $method === 'GET') { self::renderUpload(); return; }
        if ($rest === 'upload' && $method === 'POST') { self::doUpload($db, $userId); return; }

        if (preg_match('#^(\d+)/file$#', $rest, $m) && $method === 'GET') { self::serve($db, (int)$m[1]); return; }

        AdminView::notFound();
    }

    private static function doUpload(PDO $db, int $userId): void {
        AdminView::guardPost();

        $f = $_FILES['file'] ?? null;
        if (!is_array($f)) AdminView::badRequest('فایلی انتخاب نشده است.');
        $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) AdminView::badRequest('آپلود ناموفق بود (کد ' . $err . ').');
        if (!is_uploaded_file((string)$f['tmp_name'])) AdminView::badRequest('فایل نامعتبر است.');

        $size = (int)$f['size'];
        if ($size <= 0 || $size > self::MAX_BYTES) AdminView::badRequest('حجم فایل باید حداکثر ۵ مگابایت باشد.');

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file((string)$f['tmp_name']);
        if (!isset(self::MIME_EXT[$mime])) AdminView::badRequest('نوع فایل مجاز نیست (JPG/PNG/WEBP/GIF/PDF).');

        $width = null; $height = null;
        if (str_starts_with($mime, 'image/')) {
            $info = @getimagesize((string)$f['tmp_name']);
            if ($info === false) AdminView::badRequest('تصویر نامعتبر است.');
            $width = (int)$info[0]; $height = (int)$info[1];
        }

        $ext = self::MIME_EXT[$mime];
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $relDir = 'storage/uploads/media';
        $dir = dirname(__DIR__, 2) . '/' . $relDir;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) AdminView::badRequest('پوشه آپلود قابل ایجاد نیست.');
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file((string)$f['tmp_name'], $dest)) AdminView::badRequest('ذخیره فایل ناموفق بود.');
        @chmod($dest, 0644);

        $original = mb_substr(basename((string)($f['name'] ?? 'file')), 0, 255);
        $alt = trim((string)($_POST['alt'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        if (mb_strlen($alt) > 500) $alt = mb_substr($alt, 0, 500);
        if (mb_strlen($category) > 120) $category = mb_substr($category, 0, 120);
        $altJson = $alt !== '' ? json_encode(['fa' => $alt], JSON_UNESCAPED_UNICODE) : null;

        try {
            $db->prepare('INSERT INTO media (filename,original_name,mime,size,width,height,storage_path,category,alt_json,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())')
                ->execute([$name, $original, $mime, $size, $width, $height, $relDir . '/' . $name, $category !== '' ? $category : null, $altJson, $userId]);
        } catch (\Throwable $e) {
            @unlink($dest); // remove only the file we just created
            throw $e;
        }
        $id = (int)$db->lastInsertId();
        Auth::audit($db, $userId, 'media_upload', 'media', (string)$id, ['mime' => $mime, 'size' => $size], Security::clientIp());
        AdminView::redirect('/admin/media?saved=1');
    }

    private static function serve(PDO $db, int $id): void {
        $s = $db->prepare('SELECT filename,mime,original_name FROM media WHERE id=? LIMIT 1');
        $s->execute([$id]);
        $row = $s->fetch();
        if (!$row) AdminView::notFound();

        $mime = (string)$row['mime'];
        if (!isset(self::MIME_EXT[$mime])) AdminView::notFound();

        $dir = realpath(dirname(__DIR__, 2) . '/storage/uploads/media');
        $name = basename((string)$row['filename']);
        if ($dir === false || $name === '' || $name === '.' || $name === '..') AdminView::notFound();
        $path = realpath($dir . '/' . $name);
        if ($path === false || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR) || !is_file($path)) AdminView::notFound();

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($path);
        exit;
    }

    private static function renderList(PDO $db): void {
        $h = fn(string $s): string => Security::h($s);
        $rows = $db->query('SELECT id,filename,original_name,mime,size,width,height,category,alt_json,created_at FROM media ORDER BY id DESC')->fetchAll();
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('رسانه');
        echo '<main><header class="bar"><div><h1>رسانه</h1><p class="muted">' . count($rows) . ' فایل؛ ذخیره خارج از public.</p></div><a class="btn primary" href="/admin/media/upload">+ آپلود</a></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        echo '<div class="table-wrap"><table><thead><tr><th>شناسه</th><th>پیش‌نمایش</th><th>نام</th><th>نوع</th><th>حجم</th><th>ابعاد</th><th>دسته</th><th>alt</th><th>تاریخ</th></tr></thead><tbody>';
        if (!$rows) echo '<tr><td colspan="9" class="muted">فایلی آپلود نشده.</td></tr>';
        foreach ($rows as $r) {
            $id = (int)$r['id']; $mime = (string)$r['mime'];
            $preview = str_starts_with($mime, 'image/')
                ? '<img src="/admin/media/' . $id . '/file" alt="" style="max-width:90px;max-height:60px;border-radius:6px">'
                : '<a class="btn" href="/admin/media/' . $id . '/file" target="_blank" rel="noopener">PDF</a>';
            $alt = '';
            if (!empty($r['alt_json'])) { $a = json_decode((string)$r['alt_json'], true); if (is_array($a)) $alt = (string)($a['fa'] ?? reset($a) ?: ''); }
            echo '<tr><td>' . $id . '</td><td>' . $preview . '</td><td>' . $h((string)$r['original_name']) . '</td><td>' . $h($mime) . '</td>'
                . '<td>' . number_format(((int)$r['size']) / 1024, 1) . ' KB</td>'
                . '<td>' . ($r['width'] !== null ? (int)$r['width'] . '×' . (int)$r['height'] : '-') . '</td>'
                . '<td>' . $h((string)($r['category'] ?? '-')) . '</td><td>' . $h($alt) . '</td><td>' . $h((string)$r['created_at']) . '</td></tr>';
        }
        echo '</tbody></table></div></main>' . AdminView::foot();
        exit;
    }

    private static function renderUpload(): void {
        $h = fn(string $s): string => Security::h($s);
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('آپلود رسانه');
        echo '<main><header class="bar"><div><h1>آپلود رسانه</h1><p class="muted">JPG / PNG / WEBP / GIF / PDF — حداکثر ۵ مگابایت. نام فایل تصادفی می‌شود.</p></div><a class="btn" href="/admin/media">بازگشت</a></header>'
            . '<form method="post" action="/admin/media/upload" enctype="multipart/form-data" class="card">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<label>فایل<input type="file" name="file" required accept=".jpg,.jpeg,.png,.webp,.gif,.pdf"></label>'
            . '<label>متن جایگزین (alt)<input name="alt" maxlength="500"></label>'
            . '<label>دسته<input name="category" maxlength="120" placeholder="vessels / services / ..."></label>'
            . '<button class="btn primary" type="submit">آپلود</button></form></main>' . AdminView::foot();
        exit;
    }
}
