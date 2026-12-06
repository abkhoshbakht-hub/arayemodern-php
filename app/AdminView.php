<?php
declare(strict_types=1);

namespace Araye;

/**
 * Shared admin chrome: sidebar navigation, design system and base layout.
 * Server-escaped output only; no user HTML is echoed raw. No external assets.
 */
final class AdminView {
    private static bool $loginMode = false;
    /** @var array<string,array<int,array{0:string,1:string,2:string}>> */
    private const NAV_GROUPS = [
        'محتوا' => [
            ['/admin/site', 'صفحات سایت', 'globe'],
            ['/admin/pages', 'صفحات CMS', 'pages'],
            ['/admin/media', 'رسانه', 'media'],
            ['/admin/menus', 'منوها', 'menus'],
        ],
        'ارتباطات' => [
            ['/admin/inquiries', 'استعلام‌ها', 'inquiries'],
        ],
        'مدیریت' => [
            ['/admin/users', 'کاربران', 'users'],
            ['/admin/password', 'رمز عبور', 'key'],
            ['/admin/settings', 'تنظیمات', 'settings'],
            ['/admin/help', 'راهنما', 'help'],
        ],
    ];

    public static function head(string $title, bool $login = false): string {
        self::$loginMode = $login;
        $h = fn(string $s): string => Security::h($s);
        $head = '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<meta name="color-scheme" content="light dark">'
            . '<title>' . $h($title) . ' · مدیریت آرایه مدرن</title>' . self::css() . '</head>';
        if ($login) return $head . '<body class="login-page">' . self::loginBrand();
        return $head . '<body class="admin-page"><div class="admin-shell">' . self::sidebar() . '<div class="admin-main">';
    }

    public static function foot(): string {
        return self::$loginMode ? '</body></html>' : '</div></div></body></html>';
    }

    /** Kept for compatibility: navigation now lives in the sidebar. */
    public static function navBar(): string { return ''; }
    /** Kept for compatibility: styles are all in css(). */
    public static function navCss(): string { return ''; }

    private static function loginBrand(): string {
        return '<div class="login-brand"><span class="brand-mark">آ</span><div><b>آرایه مدرن</b><small>پنل مدیریت محتوا و استعلام‌ها</small></div></div>';
    }

    private static function sidebar(): string {
        $path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = rtrim($path, '/') ?: '/';

        $out = '<aside class="admin-side">'
            . '<a class="admin-brand" href="/admin"><span class="brand-mark">آ</span><span class="brand-text"><b>آرایه مدرن</b><small>پنل مدیریت</small></span></a>'
            . '<nav class="admin-nav" aria-label="منوی مدیریت">'
            . '<a class="nav-item' . ($path === '/admin' ? ' is-active' : '') . '" href="/admin"' . ($path === '/admin' ? ' aria-current="page"' : '') . '>'
            . self::icon('dashboard') . '<span>داشبورد</span></a>';
        foreach (self::NAV_GROUPS as $group => $items) {
            $out .= '<div class="nav-group">' . Security::h($group) . '</div>';
            foreach ($items as [$url, $label, $icon]) {
                $active = str_starts_with($path, $url);
                $out .= '<a class="nav-item' . ($active ? ' is-active' : '') . '" href="' . Security::h($url) . '"' . ($active ? ' aria-current="page"' : '') . '>'
                    . self::icon($icon) . '<span>' . Security::h($label) . '</span></a>';
            }
        }
        $out .= '</nav>'
            . '<form method="post" action="/admin/logout" class="logout-form">'
            . '<input type="hidden" name="_csrf" value="' . Security::h(Security::csrfToken()) . '">'
            . '<button class="nav-item nav-logout" type="submit">' . self::icon('logout') . '<span>خروج</span></button>'
            . '</form></aside>';
        return $out;
    }

    private static function icon(string $name): string {
        $paths = match ($name) {
            'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.6"/><rect x="14" y="3" width="7" height="7" rx="1.6"/><rect x="3" y="14" width="7" height="7" rx="1.6"/><rect x="14" y="14" width="7" height="7" rx="1.6"/>',
            'pages' => '<path d="M6 2.8h7l4 4v14.4H6Z"/><path d="M13 2.8v4h4"/><path d="M9 12h6M9 16h6"/>',
            'inquiries' => '<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l1.6-4.2A8.5 8.5 0 1 1 21 11.5Z"/><path d="M8 10.5h8M8 14h5"/>',
            'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M3.4 20a5.6 5.6 0 0 1 11.2 0"/><path d="M16 5.2a3 3 0 0 1 0 5.6"/><path d="M17.6 14.4A5.6 5.6 0 0 1 21 20"/>',
            'menus' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09A1.7 1.7 0 0 0 9 19.4a1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09A1.7 1.7 0 0 0 15 4.6a1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9v.09a1.7 1.7 0 0 0 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1Z"/>',
            'media' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="m4 17 5-4.5 4 3.5 3-2.5 4 3.5"/>',
            'key' => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.8 12.2 8.7-8.7M16 7l3 3M14 9l2 2"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3.5 9h17M3.5 15h17"/><path d="M12 3a14.5 14.5 0 0 1 0 18 14.5 14.5 0 0 1 0-18Z"/>',
            'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.2a2.5 2.5 0 0 1 4.9.7c0 1.7-2.5 2-2.5 3.6"/><path d="M12 17.2h.01"/>',
            'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
            default => '',
        };
        return '<svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }

    // ---------- shared response helpers ----------
    public static function redirect(string $url): void { header('Location: ' . $url, true, 303); exit; }

    public static function forbid(string $msg = 'Forbidden'): void { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo $msg; exit; }

    public static function badRequest(string $msg): void { http_response_code(400); header('Content-Type: text/html; charset=utf-8'); echo self::errorPage($msg); exit; }

    public static function notFound(): void { http_response_code(404); header('Content-Type: text/html; charset=utf-8'); echo self::errorPage('صفحه مدیریت یافت نشد.'); exit; }

    public static function errorPage(string $msg): string {
        $h = fn(string $s): string => Security::h($s);
        return '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . $h($msg) . '</title><body style="font-family:Tahoma;padding:24px"><p>' . $h($msg) . '</p><a href="/admin">بازگشت به داشبورد</a></body></html>';
    }

    public static function guardPost(): void {
        $token = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!Security::csrfValid($token)) self::forbid('CSRF token invalid');
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if (!Security::sameOrigin($origin, $_SERVER['HTTP_HOST'] ?? null)) self::forbid('bad origin');
    }

    public static function css(): string {
        return '<style>'
            . '@font-face{font-family:Vazirmatn;src:url(/fonts/vazirmatn-arabic.woff2) format("woff2");font-weight:100 900;font-display:swap;unicode-range:u+06??,u+0750-077f,u+08a0-08ff,u+fb50-fdff,u+fe70-feff,u+200c-200e}'
            . '@font-face{font-family:Vazirmatn;src:url(/fonts/vazirmatn-latin.woff2) format("woff2");font-weight:100 900;font-display:swap;unicode-range:u+00??,u+2000-206f,u+20ac,u+2122}'
            . '@font-face{font-family:Vazirmatn;src:url(/fonts/vazirmatn-latin-ext.woff2) format("woff2");font-weight:100 900;font-display:swap;unicode-range:u+0100-024f}'
            . ':root{--bg:#eef2f7;--panel:#fff;--panel-2:#f8fafc;--text:#0b1e33;--muted:#5f7488;--line:#e1e8ef;--brand:#0a192f;--brand-2:#12304d;--accent:#00a3e0;--accent-2:#4ecdf0;--ok:#067647;--ok-bg:#ecfdf3;--warn:#b54708;--warn-bg:#fffaeb;--danger:#b42318;--danger-bg:#fef3f2;--radius:18px;--shadow:0 10px 30px rgba(10,25,47,.07);--shadow-sm:0 2px 8px rgba(10,25,47,.05);--ring:0 0 0 4px rgba(0,163,224,.16);--font:Vazirmatn,"Segoe UI",Tahoma,system-ui,sans-serif}'
            . '*{box-sizing:border-box}html,body{margin:0;padding:0}'
            . 'body{background:var(--bg);color:var(--text);font-family:var(--font);line-height:1.75;-webkit-font-smoothing:antialiased}'
            . 'a{color:var(--accent);text-decoration:none}a:hover{text-decoration:underline}'
            . '::selection{background:rgba(0,163,224,.25)}'
            // shell + sidebar
            . '.admin-shell{display:grid;grid-template-columns:262px minmax(0,1fr);min-height:100vh}'
            . '.admin-side{position:sticky;top:0;height:100vh;display:flex;flex-direction:column;gap:22px;padding:22px 16px;background:linear-gradient(180deg,#0a192f 0%,#0d233a 60%,#0a192f 100%);color:#dbe7f3;overflow:auto}'
            . '.admin-brand{display:flex;align-items:center;gap:12px;padding:4px 8px;color:#fff;text-decoration:none}'
            . '.admin-brand:hover{text-decoration:none}'
            . '.brand-mark{display:grid;place-items:center;width:44px;height:44px;border-radius:14px;background:linear-gradient(135deg,var(--accent) 0%,#00719e 100%);color:#fff;font-weight:900;font-size:1.25rem;box-shadow:0 8px 20px rgba(0,163,224,.35)}'
            . '.brand-text{display:flex;flex-direction:column;line-height:1.35}.brand-text b{font-size:1rem}.brand-text small{color:#91a2b3;font-size:.75rem}'
            . '.admin-nav{display:flex;flex-direction:column;gap:6px}'
            . '.nav-item{display:flex;align-items:center;gap:11px;padding:11px 13px;border-radius:12px;color:#c6d6e7;font-weight:600;font-size:.94rem;border:0;background:transparent;cursor:pointer;font-family:inherit;text-align:start;width:100%;transition:background .18s,color .18s,transform .18s}'
            . '.nav-item:hover{background:rgba(255,255,255,.07);color:#fff;text-decoration:none}'
            . '.nav-item.is-active{background:linear-gradient(135deg,rgba(0,163,224,.22),rgba(78,205,240,.12));color:#fff;box-shadow:inset 0 0 0 1px rgba(78,205,240,.25)}'
            . '.nav-ico{width:19px;height:19px;flex:none;opacity:.9}'
            . '.logout-form{margin-top:auto}.nav-logout{color:#f3b4ae}.nav-logout:hover{background:rgba(217,45,32,.16);color:#fff}'
            // main
            . '.admin-main{padding:28px clamp(16px,3vw,40px);min-width:0;max-width:1500px;width:100%}'
            . '.admin-page h1{margin:0 0 4px;font-size:clamp(1.35rem,1rem + 1vw,1.8rem);letter-spacing:-.01em}'
            . 'h2{font-size:1.12rem;margin:0 0 14px;letter-spacing:-.01em}'
            . '.muted{color:var(--muted)}.small{font-size:.84rem}'
            . '.bar{display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:18px}'
            // cards
            . '.card{background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);padding:20px;margin:16px 0;box-shadow:var(--shadow-sm)}'
            . '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin:18px 0}'
            . '.stat{position:relative;overflow:hidden;margin:0;padding:18px}'
            . '.stat::after{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,var(--accent),var(--accent-2));opacity:.9}'
            . '.stat b{display:block;font-size:2rem;line-height:1.2;color:var(--brand);font-weight:800}'
            . '.stat span{color:var(--muted);font-size:.86rem}'
            // buttons
            . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid var(--line);background:var(--panel);border-radius:11px;padding:8px 14px;cursor:pointer;text-decoration:none;color:var(--text);font-weight:700;font:inherit;font-size:.88rem;transition:background .16s,border-color .16s,box-shadow .16s,transform .16s}'
            . '.btn:hover{background:var(--panel-2);border-color:#cdd9e5;text-decoration:none;transform:translateY(-1px)}'
            . '.btn:focus-visible{outline:0;box-shadow:var(--ring)}'
            . '.btn.primary{background:linear-gradient(135deg,var(--brand-2),var(--brand));color:#fff;border-color:transparent;box-shadow:0 8px 20px rgba(10,25,47,.22)}'
            . '.btn.primary:hover{box-shadow:0 12px 26px rgba(10,25,47,.3)}'
            . '.btn.danger{color:var(--danger);border-color:#fecdca;background:#fff}'
            . '.btn[disabled]{opacity:.5;cursor:not-allowed;transform:none}'
            // forms
            . 'input,select,textarea{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:11px;font:inherit;margin-top:5px;background:var(--panel);color:var(--text);transition:border-color .16s,box-shadow .16s}'
            . 'input:focus,select:focus,textarea:focus{outline:0;border-color:var(--accent);box-shadow:var(--ring)}'
            . 'label{display:block;margin:12px 0;font-weight:700;font-size:.9rem}'
            . '.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 14px}'
            . '.filters{display:grid;grid-template-columns:minmax(0,2fr) 1fr 1fr auto;gap:10px;align-items:end}'
            . '.inline{display:inline;margin:0}.inline-check{display:flex;gap:8px;align-items:center;font-weight:600}.inline-check input{width:auto;margin:0}'
            // tables
            . '.table-wrap{overflow:auto;background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow-sm)}'
            . 'table{width:100%;border-collapse:collapse;font-size:.9rem}'
            . 'th,td{text-align:start;padding:11px 14px;border-bottom:1px solid var(--line);vertical-align:middle}'
            . 'th{color:var(--muted);font-size:.78rem;font-weight:800;letter-spacing:.02em;background:var(--panel-2);position:sticky;top:0;z-index:1}'
            . 'tbody tr{transition:background .14s}tbody tr:hover{background:var(--panel-2)}tbody tr:last-child td{border-bottom:0}'
            // badges
            . '.badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;border:1px solid var(--line);font-size:.76rem;font-weight:700;background:var(--panel-2);color:var(--muted)}'
            . '.badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;opacity:.7}'
            . '.badge.published,.badge.active,.badge.done{background:var(--ok-bg);color:var(--ok);border-color:#abefc6}'
            . '.badge.draft,.badge.new,.badge.waiting{background:var(--warn-bg);color:var(--warn);border-color:#fedf89}'
            . '.badge.archived,.badge.inactive,.badge.archived{background:var(--panel-2);color:var(--muted)}'
            . '.badge.in_progress{background:#eef4ff;color:#175cd3;border-color:#c7d7fe}'
            . '.badge.archived{background:#f2f4f7;color:#475467;border-color:#e4e7ec}'
            // alerts
            . '.alert{padding:11px 14px;border-radius:12px;font-weight:600;margin:12px 0}'
            . '.alert.err{background:var(--danger-bg);color:var(--danger);border:1px solid #fecdca}'
            . '.alert.ok{background:var(--ok-bg);color:var(--ok);border:1px solid #abefc6}'
            // misc
            . '.row{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0;align-items:center}'
            . '.tabs{display:flex;gap:6px;margin:12px 0;flex-wrap:wrap}'
            . '.tab{padding:7px 14px;border:1px solid var(--line);border-radius:999px;text-decoration:none;color:var(--text);font-weight:700;font-size:.86rem;background:var(--panel)}'
            . '.tab:hover{text-decoration:none;background:var(--panel-2)}.tab.active{background:var(--brand);color:#fff;border-color:var(--brand)}'
            . '.detail{display:grid;grid-template-columns:180px minmax(0,1fr);gap:8px 16px;margin:0}'
            . '.detail dt{color:var(--muted);font-weight:700}.detail dd{margin:0;overflow-wrap:anywhere}'
            . '.pre{white-space:pre-wrap;overflow-wrap:anywhere;background:var(--panel-2);border:1px solid var(--line);border-radius:12px;padding:14px;line-height:1.9}'
            . '.pager{display:flex;gap:10px;align-items:center;margin:14px 0;color:var(--muted)}'
            // login
            . '.login-page{min-height:100vh;display:grid;place-items:center;padding:20px;background:radial-gradient(1100px 600px at 15% 0%,#12304d 0%,#0a192f 55%,#050d18 100%);position:relative;overflow:hidden}'
            . '.login-page::before{content:"";position:absolute;width:min(520px,100vw);height:min(520px,100vw);border-radius:50%;background:radial-gradient(circle,rgba(0,163,224,.22),transparent 65%);top:-160px;inset-inline-start:0}'
            . '.login-page::after{content:"";position:absolute;width:min(460px,100vw);height:min(460px,100vw);border-radius:50%;background:radial-gradient(circle,rgba(78,205,240,.14),transparent 65%);bottom:-180px;inset-inline-end:0}'
            . '.login-brand{position:absolute;top:24px;inset-inline-start:50%;transform:translateX(50%);display:flex;align-items:center;gap:12px;color:#fff;z-index:1}'
            . '.login-brand .brand-mark{width:40px;height:40px;border-radius:12px;font-size:1.1rem}'
            . '.login-brand div{display:flex;flex-direction:column;line-height:1.3}.login-brand b{font-size:1rem}.login-brand small{color:#91a2b3;font-size:.74rem}'
            . '.login-wrap{width:100%;max-width:430px;position:relative;z-index:1}'
            . '.login-card{margin:0;padding:30px;border-radius:24px;border:0;box-shadow:0 40px 90px rgba(0,0,0,.45);background:rgba(255,255,255,.985)}'
            . '.login-card .brand{font-weight:900;color:var(--accent);letter-spacing:.02em;margin-bottom:6px}'
            . '.login-card h1{font-size:1.55rem;margin:0 0 4px}'
            . '.login-card .btn.primary{width:100%;margin-top:16px;padding:12px}'
            . '.login-card p a{font-weight:700}'
            // responsive
            . '@media(max-width:960px){.admin-shell{grid-template-columns:1fr}.admin-side{position:static;height:auto;flex-direction:row;align-items:center;gap:12px;padding:12px 14px;overflow-x:auto}.admin-brand{padding:0}.brand-text{display:none}.admin-nav{flex-direction:row;gap:4px}.nav-item{padding:8px 10px;white-space:nowrap}.nav-item span{display:none}.logout-form{margin:0}.admin-main{padding:18px 14px}.field-grid,.filters{grid-template-columns:1fr}.detail{grid-template-columns:1fr}.admin-page h1{font-size:1.35rem}}'
            . '@media(max-width:520px){.stat b{font-size:1.6rem}.card{padding:14px}.table-wrap{border-radius:14px}th,td{padding:9px 10px}}'
            // dark mode (system)
            . '@media(prefers-color-scheme:dark){:root{--bg:#071324;--panel:#0d233a;--panel-2:#0a192f;--text:#e6eef7;--muted:#91a2b3;--line:#1b4166;--brand:#e6eef7;--brand-2:#12304d;--shadow:0 10px 30px rgba(0,0,0,.35);--shadow-sm:0 2px 8px rgba(0,0,0,.25)}.login-card{background:#0d233a}.login-card h1,.login-card .muted{color:#e6eef7}.btn.primary{background:linear-gradient(135deg,#00719e,#00a3e0);box-shadow:none}.stat b{color:#e6eef7}}'
            // nav groups
            . '.nav-group{padding:12px 10px 2px;font-size:.68rem;letter-spacing:.06em;color:#6f87a1;font-weight:800}'
            // site pages + editor
            . '.page-group{margin:18px 0}'
            . '.page-group>h2{display:flex;align-items:center;gap:8px;margin:0 0 10px}'
            . '.page-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:space-between;background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:12px 14px;margin:8px 0;box-shadow:var(--shadow-sm)}'
            . '.page-row:hover{border-color:#c7d7e5}'
            . '.page-info{min-width:0;flex:1 1 320px}.page-info b{display:block;font-size:.98rem;overflow-wrap:anywhere}'
            . '.page-info .path{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;direction:ltr;unicode-bidi:embed;color:var(--accent);font-size:.82rem;display:inline-block}'
            . '.page-meta{color:var(--muted);font-size:.78rem;display:flex;gap:10px;flex-wrap:wrap;margin-top:2px}'
            . '.page-badges{display:flex;gap:6px;flex-wrap:wrap}'
            . '.page-actions{display:flex;gap:8px;flex-wrap:wrap}'
            . '.editor-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,380px);gap:18px;align-items:start}'
            . '.editor-preview{position:sticky;top:20px}'
            . '.editor-preview iframe{width:100%;height:68vh;border:1px solid var(--line);border-radius:14px;background:#fff}'
            . '.block{border:1px solid var(--line);border-radius:14px;padding:12px 14px;margin:10px 0;background:var(--panel)}'
            . '.block-head{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:6px}'
            . '.block-head .ctx{color:var(--muted);font-size:.78rem;overflow-wrap:anywhere}'
            . '.block textarea{margin:0;min-height:64px}'
            . '.block.is-ro{background:var(--panel-2)}'
            . '@media(max-width:1100px){.editor-layout{grid-template-columns:1fr}.editor-preview{position:static}}'
            // help
            . '.help{max-width:1100px}'
            . '.help-hero{background:linear-gradient(135deg,#0a192f,#12304d);color:#fff;border-radius:22px;padding:28px 26px;margin:18px 0;position:relative;overflow:hidden}'
            . '.help-hero::after{content:"";position:absolute;width:320px;height:320px;border-radius:50%;background:radial-gradient(circle,rgba(0,163,224,.25),transparent 65%);top:-140px;inset-inline-start:-80px}'
            . '.help-hero h1{color:#fff;margin:0 0 6px;font-size:1.7rem;position:relative}'
            . '.help-hero p{color:#c6d6e7;margin:0;position:relative}'
            . '.chips{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;position:relative}'
            . '.chip{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.16);color:#e6eef7;border-radius:999px;padding:4px 12px;font-size:.8rem}'
            . '.help-toc{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:16px 0}'
            . '.help-toc a{display:flex;align-items:center;gap:8px;background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:10px 12px;color:var(--text);font-weight:700;font-size:.88rem}'
            . '.help-toc a:hover{text-decoration:none;border-color:var(--accent)}'
            . '.help-sec{scroll-margin-top:16px}'
            . '.help-h{display:flex;align-items:center;gap:10px;margin-bottom:4px}'
            . '.help-h .num{display:grid;place-items:center;width:30px;height:30px;border-radius:10px;background:linear-gradient(135deg,var(--accent),#00719e);color:#fff;font-weight:800;font-size:.9rem;flex:none}'
            . '.help-h h2{margin:0}'
            . '.help-steps{list-style:none;margin:12px 0;padding:0;counter-reset:hs}'
            . '.help-steps li{counter-increment:hs;position:relative;padding:0 40px 12px 0;margin:0}'
            . '.help-steps li::before{content:counter(hs);position:absolute;right:0;top:0;width:24px;height:24px;border-radius:50%;background:rgba(0,163,224,.12);color:#00719e;font-weight:800;font-size:.8rem;display:grid;place-items:center}'
            . '.help-steps li::after{content:"";position:absolute;right:11px;top:26px;bottom:2px;width:2px;background:var(--line)}'
            . '.help-steps li:last-child::after{display:none}'
            . '.help-note,.help-warn,.help-tip{border-radius:12px;padding:10px 14px;margin:10px 0;font-size:.9rem;border:1px solid}'
            . '.help-note{background:var(--panel-2);border-color:var(--line)}'
            . '.help-tip{background:#ecfdf3;border-color:#abefc6;color:#067647}'
            . '.help-warn{background:#fffaeb;border-color:#fedf89;color:#b54708}'
            . '.flow{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:12px 0}'
            . '.flow-step{background:#f8fafc;border:1px solid var(--line);border-radius:999px;padding:6px 14px;font-weight:700;font-size:.85rem;color:#0b1e33}'
            . '.flow-step.on{background:#ecfdf3;border-color:#abefc6;color:#067647}'
            . '.flow-arrow{color:var(--muted);font-weight:800}'
            . '.mock{border:1px solid var(--line);border-radius:16px;overflow:hidden;margin:12px 0;background:var(--panel)}'
            . '.mock-bar{background:#0a192f;color:#dbe7f3;padding:8px 12px;font-size:.8rem;font-weight:700;display:flex;gap:6px;align-items:center}'
            . '.mock-dot{width:8px;height:8px;border-radius:50%;background:#4ecdf0}'
            . '.mock-body{padding:12px;display:grid;grid-template-columns:170px 1fr;gap:12px;font-size:.82rem}'
            . '.mock-side{background:#0d233a;border-radius:12px;padding:10px;color:#c6d6e7;display:flex;flex-direction:column;gap:4px}'
            . '.mock-side span{padding:5px 8px;border-radius:8px}'
            . '.mock-side span.on{background:rgba(0,163,224,.22);color:#fff}'
            . '.mock-main{background:var(--panel-2);border-radius:12px;padding:10px;display:flex;flex-direction:column;gap:8px}'
            . '.mock-line{height:9px;border-radius:999px;background:var(--line)}'
            . '.mock-line.w60{width:60%}.mock-line.w40{width:40%}'
            . '.mock-kpi{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}'
            . '.mock-kpi div{background:var(--panel);border:1px solid var(--line);border-radius:10px;padding:8px;text-align:center;font-weight:800;color:#0b1e33}'
            . '.help-faq{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
            . '.help-faq summary{cursor:pointer;font-weight:700}'
            . '.help-faq p{margin:8px 0 0;color:var(--muted)}'
            . '@media(max-width:960px){.nav-group{display:none}.admin-side{gap:8px}}'
            . '@media(max-width:700px){.mock-body{grid-template-columns:1fr}.mock-side{flex-direction:row;overflow-x:auto}.mock-kpi{grid-template-columns:repeat(2,1fr)}.page-row{align-items:flex-start}}'
            . '</style>';
    }
}
