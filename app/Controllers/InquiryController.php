<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Admin inquiries management. Real DB data only; server-side RBAC + CSRF + prepared statements + audit.
 * Internal notes are admin-only and never rendered publicly.
 */
final class InquiryController {
    private const STATUSES = ['new', 'in_progress', 'waiting', 'done', 'archived'];
    private const LANGS = ['fa', 'en', 'ar'];

    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        $canView = Auth::can($db, $userId, 'inquiries.view');
        $canManage = Auth::can($db, $userId, 'inquiries.manage');

        $rest = trim(substr($uri, strlen('/admin/inquiries')), '/');

        // GET list
        if ($rest === '' && $method === 'GET') {
            if (!$canView) AdminView::forbid();
            $q = trim((string)($_GET['q'] ?? ''));
            $status = (string)($_GET['status'] ?? '');
            $lang = (string)($_GET['lang'] ?? '');
            $page = max(1, (int)($_GET['page'] ?? 1));
            if ($status !== '' && !in_array($status, self::STATUSES, true)) AdminView::badRequest('وضعیت نامعتبر است.');
            if ($lang !== '' && !in_array($lang, self::LANGS, true)) AdminView::badRequest('زبان نامعتبر است.');

            $where = []; $params = [];
            if ($status !== '') { $where[] = 'status=?'; $params[] = $status; }
            if ($lang !== '') { $where[] = 'lang=?'; $params[] = $lang; }
            if ($q !== '') {
                $where[] = '(name LIKE ? OR company LIKE ? OR email LIKE ? OR phone LIKE ? OR message LIKE ?)';
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like, $like);
            }
            $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $perPage = 20; $offset = ($page - 1) * $perPage;

            $count = $db->prepare('SELECT COUNT(*) FROM inquiries' . $whereSql);
            $count->execute($params);
            $total = (int)$count->fetchColumn();

            $stmt = $db->prepare('SELECT id,name,company,email,phone,service,status,lang,created_at FROM inquiries' . $whereSql . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
            $stmt->execute($params);
            $items = $stmt->fetchAll();
            $pages = max(1, (int)ceil($total / $perPage));

            self::renderList($items, $total, $page, $pages, $q, $status, $lang);
            return;
        }

        // GET/POST detail
        if (preg_match('#^(\d+)$#', $rest, $m)) {
            $id = (int)$m[1];
            $stmt = $db->prepare('SELECT * FROM inquiries WHERE id=? LIMIT 1');
            $stmt->execute([$id]);
            $inq = $stmt->fetch();
            if (!$inq) AdminView::notFound();

            if ($method === 'GET') {
                if (!$canView) AdminView::forbid();
                self::renderDetail($inq, $canManage);
                return;
            }

            if ($method === 'POST') {
                if (!$canManage) AdminView::forbid();
                AdminView::guardPost();
                $status = (string)($_POST['status'] ?? '');
                if (!in_array($status, self::STATUSES, true)) AdminView::badRequest('وضعیت نامعتبر است.');
                $note = trim((string)($_POST['internal_note'] ?? ''));
                if (mb_strlen($note) > 5000) AdminView::badRequest('یادداشت طولانی است.');
                $db->prepare('UPDATE inquiries SET status=?, internal_note=?, updated_at=NOW() WHERE id=?')->execute([$status, $note, $id]);
                Auth::audit($db, $userId, 'inquiry_update', 'inquiry', (string)$id, ['status' => $status, 'note_changed' => $note !== (string)($inq['internal_note'] ?? '')], Security::clientIp());
                AdminView::redirect('/admin/inquiries/' . $id . '?saved=1');
            }
        }

        AdminView::notFound();
    }

    /** @param array<int,array<string,mixed>> $items */
    private static function renderList(array $items, int $total, int $page, int $pages, string $q, string $status, string $lang): void {
        $h = fn(string $s): string => Security::h($s);
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('استعلام‌ها');
        echo '<main><header class="bar"><div><h1>مدیریت استعلام‌ها</h1><p class="muted">' . $total . ' درخواست؛ داده واقعی دیتابیس.</p></div></header>';
        echo '<form method="get" action="/admin/inquiries" class="card filters">'
            . '<input name="q" value="' . $h($q) . '" placeholder="جست‌وجو در نام/شرکت/ایمیل/تلفن/متن">'
            . '<select name="lang"><option value="">همه زبان‌ها</option>' . self::langOptions($lang) . '</select>'
            . '<select name="status"><option value="">همه وضعیت‌ها</option>' . self::statusOptions($status) . '</select>'
            . '<button class="btn" type="submit">فیلتر</button></form>';
        echo '<div class="table-wrap"><table><thead><tr><th>شناسه</th><th>نام</th><th>شرکت</th><th>خدمت</th><th>وضعیت</th><th>زبان</th><th>تاریخ</th><th>عملیات</th></tr></thead><tbody>';
        if (!$items) echo '<tr><td colspan="8" class="muted">درخواستی یافت نشد.</td></tr>';
        foreach ($items as $it) {
            echo '<tr><td>' . (int)$it['id'] . '</td><td>' . $h((string)$it['name']) . '</td><td>' . $h((string)($it['company'] ?? '-')) . '</td>'
                . '<td>' . $h((string)($it['service'] ?? '-')) . '</td><td><span class="badge ' . $h((string)$it['status']) . '">' . $h((string)$it['status']) . '</span></td>'
                . '<td>' . $h((string)$it['lang']) . '</td><td>' . $h((string)$it['created_at']) . '</td>'
                . '<td><a class="btn" href="/admin/inquiries/' . (int)$it['id'] . '">مشاهده</a></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<div class="pager">صفحه ' . $page . ' از ' . $pages
            . ' · <a class="btn" href="/admin/inquiries?page=' . max(1, $page - 1) . '">قبلی</a>'
            . ' <a class="btn" href="/admin/inquiries?page=' . min($pages, $page + 1) . '">بعدی</a></div>';
        echo '</main>' . AdminView::foot();
        exit;
    }

    /** @param array<string,mixed> $inq */
    private static function renderDetail(array $inq, bool $canManage): void {
        $h = fn(string $s): string => Security::h($s);
        $id = (int)$inq['id'];
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('استعلام #' . $id);
        echo '<main><header class="bar"><div><h1>استعلام #' . $id . '</h1><p class="muted">' . $h((string)$inq['created_at']) . '</p></div><a class="btn" href="/admin/inquiries">بازگشت</a></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        echo '<section class="card"><h2>اطلاعات درخواست</h2><dl class="detail">';
        $fields = [
            'نام' => 'name', 'شرکت' => 'company', 'ایمیل' => 'email', 'تلفن' => 'phone',
            'صنعت' => 'industry', 'خدمت' => 'service', 'متریال' => 'material', 'تعداد' => 'quantity',
            'تحویل' => 'delivery', 'ابعاد' => 'dimensions', 'زبان' => 'lang', 'وضعیت' => 'status',
            'منبع' => 'source_url', 'تاریخ' => 'created_at', 'آخرین تغییر' => 'updated_at',
        ];
        foreach ($fields as $label => $key) {
            $val = (string)($inq[$key] ?? '');
            echo '<dt>' . $h($label) . '</dt><dd>' . ($val !== '' ? $h($val) : '-') . '</dd>';
        }
        echo '</dl>';
        $message = (string)($inq['message'] ?? '');
        if ($message !== '') echo '<h2>شرح پروژه</h2><div class="pre">' . $h($message) . '</div>';
        echo '</section>';

        if ($canManage) {
            $csrf = Security::csrfToken();
            echo '<section class="card"><h2>به‌روزرسانی</h2><form method="post" action="/admin/inquiries/' . $id . '">'
                . '<input type="hidden" name="_csrf" value="' . $h($csrf) . '">'
                . '<label>وضعیت<select name="status">' . self::statusOptions((string)$inq['status']) . '</select></label>'
                . '<label>یادداشت داخلی (فقط مدیران می‌بینند)<textarea name="internal_note" rows="4" maxlength="5000">' . $h((string)($inq['internal_note'] ?? '')) . '</textarea></label>'
                . '<button class="btn primary" type="submit">ذخیره</button></form></section>';
        } else {
            echo '<p class="muted">شما اجازه ویرایش این درخواست را ندارید.</p>';
        }
        echo '</main>' . AdminView::foot();
        exit;
    }

    private static function statusOptions(string $cur): string {
        $labels = ['new' => 'جدید', 'in_progress' => 'در حال بررسی', 'waiting' => 'منتظر مشتری', 'done' => 'انجام‌شده', 'archived' => 'بایگانی'];
        $o = '';
        foreach (self::STATUSES as $s) $o .= '<option value="' . $s . '"' . ($s === $cur ? ' selected' : '') . '>' . Security::h($labels[$s] ?? $s) . '</option>';
        return $o;
    }

    private static function langOptions(string $cur): string {
        $o = '';
        foreach (self::LANGS as $l) $o .= '<option value="' . $l . '"' . ($l === $cur ? ' selected' : '') . '>' . $l . '</option>';
        return $o;
    }
}
