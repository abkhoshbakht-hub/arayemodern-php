<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use PDO;

/**
 * Admin help: a simple, complete, visual guide to using the panel.
 * Static content only; no user input is rendered.
 */
final class HelpController {
    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (trim(substr($uri, strlen('/admin/help')), '/') !== '') AdminView::notFound();
        if ($method !== 'GET') { http_response_code(405); header('Allow: GET'); echo 'Method Not Allowed'; exit; }

        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('راهنمای استفاده');
        echo self::body();
        echo AdminView::foot();
        exit;
    }

    private static function body(): string {
        return <<<'HTML'
<main class="help">
  <section class="help-hero">
    <h1>راهنمای پنل مدیریت</h1>
    <p>هر کاری که برای مدیریت سایت لازم داری، ساده و مرحله‌به‌مرحله. از ویرایش متن صفحات تا کاربران و تنظیمات.</p>
    <div class="chips"><span class="chip">فارسی / English / العربية</span><span class="chip">ویرایش همه صفحات سایت</span><span class="chip">امن و با نسخه پشتیبان</span></div>
  </section>

  <nav class="help-toc" aria-label="فهرست راهنما">
    <a href="#start">🚀 شروع سریع</a>
    <a href="#login">🔑 ورود و خروج</a>
    <a href="#dashboard">📊 داشبورد</a>
    <a href="#site">✏️ ویرایش صفحات سایت</a>
    <a href="#cms">🗂️ صفحات CMS</a>
    <a href="#media">🖼️ رسانه</a>
    <a href="#menus">📋 منوها</a>
    <a href="#settings">⚙️ تنظیمات</a>
    <a href="#inquiries">📨 استعلام‌ها</a>
    <a href="#users">👥 کاربران و نقش‌ها</a>
    <a href="#security">🛡️ امنیت</a>
    <a href="#faq">❓ پرسش‌ها و خطاها</a>
  </nav>

  <section class="card help-sec" id="start">
    <div class="help-h"><span class="num">۱</span><h2>شروع سریع</h2></div>
    <p class="muted">اگر تازه وارد شده‌ای، همین پنج قدم برای یک ویرایش کامل کافی است:</p>
    <ol class="help-steps">
      <li>با نام کاربری و رمز وارد شو: <code>/admin/login</code></li>
      <li>از منوی کنار، <b>صفحات سایت</b> را باز کن.</li>
      <li>صفحه‌ای را که می‌خواهی (مثلاً «تماس با ما») پیدا کن و <b>ویرایش</b> را بزن.</li>
      <li>در تب <b>متن‌ها</b> متن مورد نظر را عوض کن و <b>ذخیره متن‌ها</b> را بزن.</li>
      <li>با دکمه <b>مشاهده سایت</b> نتیجه را ببین؛ اگر دیده نشد <b>Ctrl+F5</b> بزن.</li>
    </ol>
    <div class="flow"><span class="flow-step">ورود</span><span class="flow-arrow">←</span><span class="flow-step">صفحات سایت</span><span class="flow-arrow">←</span><span class="flow-step">انتخاب صفحه</span><span class="flow-arrow">←</span><span class="flow-step">ویرایش متن</span><span class="flow-arrow">←</span><span class="flow-step on">ذخیره + پشتیبان</span></div>
  </section>

  <section class="card help-sec" id="login">
    <div class="help-h"><span class="num">۲</span><h2>ورود و خروج</h2></div>
    <ul class="help-steps">
      <li>آدرس ورود: <code>/admin/login</code> — نام کاربری و رمز عبور را وارد کن.</li>
      <li>هیچ حساب پیش‌فرضی وجود ندارد؛ اولین کاربر را مدیر سرور با دستور CLI می‌سازد.</li>
      <li>برای خروج، پایین منوی کنار، دکمه <b>خروج</b> را بزن.</li>
    </ul>
    <div class="help-note">رمز عبور هرگز در آدرس یا لاگ ذخیره نمی‌شود. اگر رمز را فراموش کردی، از دسترسی سرور یک کاربر مدیر جدید با CLI بساز و قدیمی را غیرفعال کن.</div>
  </section>

  <section class="card help-sec" id="dashboard">
    <div class="help-h"><span class="num">۳</span><h2>داشبورد</h2></div>
    <p>اولین صفحه بعد از ورود است و خلاصه واقعی سایت را نشان می‌دهد: تعداد صفحات، محتوا، پیش‌نویس/منتشرشده، کاربران، استعلام‌ها و آخرین فعالیت مدیران.</p>
    <div class="mock" aria-hidden="true">
      <div class="mock-bar"><span class="mock-dot"></span> پنل مدیریت آرایه مدرن</div>
      <div class="mock-body">
        <div class="mock-side"><span class="on">داشبورد</span><span>صفحات سایت</span><span>صفحات CMS</span><span>استعلام‌ها</span><span>راهنما</span></div>
        <div class="mock-main"><div class="mock-line w40"></div><div class="mock-kpi"><div>صفحات<br>۳۱</div><div>استعلام<br>۰</div><div>کاربران<br>۱</div></div><div class="mock-line w60"></div><div class="mock-line"></div></div>
      </div>
    </div>
    <div class="help-tip">اگر عددی صفر است، یعنی هنوز واقعاً داده‌ای ثبت نشده؛ آمار ساختگی نمایش داده نمی‌شود.</div>
  </section>

  <section class="card help-sec" id="site">
    <div class="help-h"><span class="num">۴</span><h2>ویرایش صفحات سایت (مهم‌ترین بخش)</h2></div>
    <p>در <b>صفحات سایت</b> همه صفحات عمومی HTML دیده می‌شوند: صفحه انتخاب زبان، سه زبان فارسی/انگلیسی/عربی و صفحات داخلی. برای هر صفحه:</p>
    <ul class="help-steps">
      <li><b>مشاهده:</b> همان صفحه را در سایت باز می‌کند.</li>
      <li><b>ویرایش:</b> ویرایشگر همان فایل را باز می‌کند.</li>
      <li><b>ویرایش CMS:</b> فقط برای صفحاتی که در دیتابیس هم رکورد دارند (مثل <code>/fa/about</code>).</li>
    </ul>
    <h2 style="margin-top:18px">سه حالت ویرایش</h2>
    <div class="flow"><span class="flow-step on">متن‌ها</span><span class="flow-arrow">←</span><span class="flow-step">SEO و عنوان</span><span class="flow-arrow">←</span><span class="flow-step">HTML خام</span></div>
    <table>
      <thead><tr><th>حالت</th><th>چه کاری می‌کند</th><th>برای چه کسی</th></tr></thead>
      <tbody>
        <tr><td><b>متن‌ها</b></td><td>هر متن قابل مشاهده را جدا نشان می‌دهد؛ تگ‌ها و طراحی تغییر نمی‌کنند.</td><td>همه؛ امن‌ترین راه</td></tr>
        <tr><td><b>SEO</b></td><td>عنوان، توضیحات و canonical صفحه.</td><td>کسی که می‌خواهد در گوگل درست دیده شود</td></tr>
        <tr><td><b>HTML خام</b></td><td>کل سند؛ برای تغییر ساختار، کلاس، لینک و اسکریپت.</td><td>فقط مدیر آشنا به HTML</td></tr>
      </tbody>
    </table>
    <div class="help-warn">در حالت متن، متن‌های <b>تکراری</b> فقط خواندنی‌اند تا اشتباهی چند جا عوض نشوند. برای آن‌ها از HTML خام استفاده کن.</div>
    <div class="help-tip">قبل از هر ذخیره، یک نسخه پشتیبان در <code>storage/backups/site-html</code> ساخته می‌شود؛ بنابراین اشتباه قابل بازگشت است.</div>
    <div class="help-note">پیش‌نمایش کنار فرم، نسخه <b>ذخیره‌شده</b> سایت است؛ تغییرات ذخیره‌نشده در آن دیده نمی‌شوند. بعد از ذخیره دوباره نگاه کن.</div>
    <div class="help-warn">صفحه <code>/fa/about</code> هم فایل static دارد و هم رکورد CMS. چون Router اول محتوای منتشرشده دیتابیس را می‌خواند، برای تغییر آن از <b>ویرایش CMS</b> استفاده کن، نه ویرایش فایل.</div>
  </section>

  <section class="card help-sec" id="cms">
    <div class="help-h"><span class="num">۵</span><h2>صفحات CMS</h2></div>
    <p>مدیریت رکوردهای محتوا در دیتابیس (جدول صفحات + ترجمه‌ها):</p>
    <ul class="help-steps">
      <li><b>ایجاد:</b> نامک، نوع صفحه و وضعیت را بده.</li>
      <li><b>ویرایش:</b> صفحه را باز کن؛ برای هر زبان (fa/en/ar) تب جدا دارد.</li>
      <li><b>انتشار:</b> دکمه انتشار؛ پیش‌نویس و بایگانی هم موجود است.</li>
      <li><b>حذف:</b> انجام نمی‌شود؛ به‌جای آن بایگانی کن.</li>
    </ul>
    <div class="help-note">وضعیت‌ها: <span class="badge draft">draft</span> فقط در پنل · <span class="badge published">published</span> در سایت · <span class="badge archived">archived</span> کنار گذاشته‌شده.</div>
  </section>

  <section class="card help-sec" id="media">
    <div class="help-h"><span class="num">۶</span><h2>رسانه</h2></div>
    <ul class="help-steps">
      <li>آپلود فقط JPG/PNG/WEBP/GIF/PDF تا ۵ مگابایت.</li>
      <li>نام فایل تصادفی و نوع آن از محتوای فایل تشخیص داده می‌شود.</li>
      <li>فایل‌ها خارج از <code>public</code> ذخیره می‌شوند و پیش‌نمایش فقط با ورود مدیر باز می‌شود.</li>
    </ul>
    <div class="help-note">آپلود ناموفق را دوباره امتحان کن؛ خطای ۴۰۰ یعنی نوع یا حجم فایل مجاز نیست.</div>
  </section>

  <section class="card help-sec" id="menus">
    <div class="help-h"><span class="num">۷</span><h2>منوها</h2></div>
    <ul class="help-steps">
      <li>آیتم جدید بساز: آدرس، برچسب فارسی/انگلیسی/عربی، والد و ترتیب.</li>
      <li>والد می‌تواند منو را زیرمنو کند؛ ساختار حلقه‌ای رد می‌شود.</li>
      <li>با دکمه مخفی/نمایش، آیتم را بدون حذف کنار بگذار.</li>
    </ul>
  </section>

  <section class="card help-sec" id="settings">
    <div class="help-h"><span class="num">۸</span><h2>تنظیمات</h2></div>
    <p>کلیدهای واقعی تنظیمات (ایمیل، تلفن، واتساپ، آدرس‌ها و…) با مقدار JSON. مقدار را ویرایش کن و ذخیره بزن؛ JSON نامعتبر رد می‌شود.</p>
    <div class="help-warn">ساختار JSON را عوض نکن مگر مطمئن باشی؛ مثلاً رشته باید داخل دابل‌کوت باشد: <code>"مقدار"</code>.</div>
  </section>

  <section class="card help-sec" id="inquiries">
    <div class="help-h"><span class="num">۹</span><h2>استعلام‌ها</h2></div>
    <ul class="help-steps">
      <li>فرم‌های سایت در همین بخش ذخیره می‌شوند؛ با جست‌وجو و فیلتر زبان/وضعیت پیدا کن.</li>
      <li>وضعیت را عوض کن: جدید، در حال بررسی، منتظر مشتری، انجام‌شده، بایگانی.</li>
      <li>یادداشت داخلی بنویس؛ فقط مدیران آن را می‌بینند.</li>
    </ul>
    <div class="help-note">پیوست فایل تا آماده شدن ذخیره‌سازی امن غیرفعال است. هیچ پیام خارجی (تلگرام/ایمیل) از پنل ارسال نمی‌شود.</div>
  </section>

  <section class="card help-sec" id="users">
    <div class="help-h"><span class="num">۱۰</span><h2>کاربران و نقش‌ها</h2></div>
    <table>
      <thead><tr><th>نقش</th><th>دسترسی</th></tr></thead>
      <tbody>
        <tr><td><b>super_admin</b></td><td>همه‌چیز: کاربران، تنظیمات، انتشار، رسانه، استعلام‌ها</td></tr>
        <tr><td><b>content_manager</b></td><td>محتوا، انتشار، رسانه، منو، SEO، استعلام‌ها</td></tr>
        <tr><td><b>editor</b></td><td>ایجاد و ویرایش محتوا و رسانه، مشاهده استعلام‌ها؛ بدون انتشار و کاربران</td></tr>
      </tbody>
    </table>
    <ul class="help-steps">
      <li>کاربر جدید: نام کاربری، نام، ایمیل اختیاری، نقش و رمز حداقل ۱۲ کاراکتر.</li>
      <li>غیرفعال کردن کاربر همه نشست‌های او را می‌بندد.</li>
      <li>حساب خودت از همین صفحه قابل تغییر نیست؛ از حساب مدیر دیگری استفاده کن.</li>
    </ul>
  </section>

  <section class="card help-sec" id="security">
    <div class="help-h"><span class="num">۱۱</span><h2>امنیت</h2></div>
    <ul class="help-steps">
      <li>رمز اولیه در فایل <code>storage/admin-initial-password.txt</code> است؛ بعد از اولین ورود پاک کن.</li>
      <li><b>تغییر رمز خودت:</b> از منوی <b>رمز عبور</b> رمز فعلی و رمز جدید (حداقل ۱۲ کاراکتر) را وارد کن. نشست‌های دیگر بسته می‌شوند.</li>
      <li><b>فراموشی رمز:</b> اگر مدیر دیگری داری، او از <b>کاربران → تعیین رمز</b> رمز تو را عوض می‌کند. اگر دسترسی سرور/دیتابیس داری: <code>php admin/reset-password.php --username=owner</code> و رمز جدید در <code>storage/password-reset-owner.txt</code> نوشته می‌شود.</li>
      <li>در production حتماً HTTPS فعال باشد.</li>
      <li>فایل <code>.env</code> و رمزها را با هیچ‌کس به اشتراک نگذار و در GitHub نگذار.</li>
      <li>بعد از کار روی کامپیوتر مشترک، خارج شو.</li>
      <li>همه فرم‌ها CSRF و same-origin دارند؛ خطای ۴۰۳ یعنی صفحه را دوباره باز کن.</li>
    </ul>
  </section>

  <section class="card help-sec" id="faq">
    <div class="help-h"><span class="num">۱۲</span><h2>پرسش‌های رایج و خطاها</h2></div>
    <details class="help-faq"><summary>متن را عوض کردم ولی در سایت عوض نشد</summary><p>۱) شاید صفحه از CMS پاسخ می‌دهد (نشان CMS)؛ از ویرایش CMS استفاده کن. ۲) مرورگر کش کرده؛ Ctrl+F5 بزن. ۳) ممکن است متن تکراری بوده و ذخیره نشده باشد.</p></details>
    <details class="help-faq"><summary>چرا بعضی متن‌ها قابل ویرایش نیستند؟</summary><p>آن متن چند بار در صفحه تکرار شده و برای جلوگیری از تغییر اشتباه فقط خواندنی است؛ از HTML خام استفاده کن.</p></details>
    <details class="help-faq"><summary>خطای ۴۰۳ (Forbidden / CSRF)</summary><p>نشست یا توکن صفحه منقضی شده؛ صفحه را دوباره باز کن و فرم را از نو بفرست.</p></details>
    <details class="help-faq"><summary>خطای ۴۲۹ (تعداد تلاش زیاد)</summary><p>محدودیت ورود؛ ۱۵ دقیقه صبر کن.</p></details>
    <details class="help-faq"><summary>خطای ۵۰۳ (دیتابیس)</summary><p>اتصال MySQL/MariaDB برقرار نیست؛ سرویس دیتابیس و تنظیمات <code>.env</code> را بررسی کن.</p></details>
    <details class="help-faq"><summary>رمز عبور را فراموش کردم</summary><p>از دسترسی سرور با CLI یک کاربر مدیر جدید بساز، وارد شو و کاربر قبلی را غیرفعال کن.</p></details>
    <details class="help-faq"><summary>اگر اشتباه ذخیره کردم چه کنم؟</summary><p>هر ذخیره یک نسخه پشتیبان در <code>storage/backups/site-html</code> دارد؛ با دسترسی سرور قابل بازگردانی است. پنل از قبل ذخیره، پشتیبان می‌سازد.</p></details>
  </section>
</main>
HTML;
    }
}
