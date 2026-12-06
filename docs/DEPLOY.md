# راهنمای انتشار Araye Modern PHP روی هاست اشتراکی (cPanel / LiteSpeed)

این راهنما برای هاست ایران‌هست با cPanel نوشته شده، اما روی هر هاست PHP 8.2/8.3 + MySQL/MariaDB + Apache/LiteSpeed هم کار می‌کند.
هیچ رمز یا توکنی در این فایل نیست. مقادیر واقعی فقط در `.env` روی سرور قرار می‌گیرند.

---

## ۰) قبل از شروع

- نسخه پشتیبان از وضعیت فعلی هاست و دیتابیس بگیر (cPanel → Backup یا phpMyAdmin → Export).
- مطمئن شو روی هاست فایل/سایت مهمی هست که نباید بازنویسی شود.
- رمز cPanel را اگر جایی منتشر شده عوض کن.
- دامنه: `arayemodern.ir` (ثبت در IRNIC، مدیریت DNS در پنل ثبت‌کننده).
- نیم‌سرورها باید در پنل ثب��‌کننده تنظیم شوند:
  - `clns1.iranhost.com`
  - `clns2.iranhost.com`

> من از این محیط دسترسی به cPanel یا DNS ندارم؛ این مراحل را خودت یا با راهنمایی من انجام می‌دهی.

---

## ۱) پیش‌نیازها (در cPanel چک کن)

| مورد | مقدار لازم |
|---|---|
| PHP | ۸.۲ یا ۸.۳ |
| افزونه‌ها | `pdo_mysql`, `mbstring`, `dom`, `json`, `session`, `openssl`, `fileinfo` |
| دیتابیس | MySQL یا MariaDB |
| وب‌سرور | Apache یا LiteSpeed با `mod_rewrite` |
| SSL | Let's Encrypt/AutoSSL (بعد از اتصال دامنه) |
| SSH/Terminal | برای migration، seed و ساخت کاربر مدیر (اگر نداری بگو) |

مشخص‌کردن نسخه PHP: cPanel → **MultiPHP Manager** یا **Select PHP Version**.
افزونه‌ها: **MultiPHP INI Editor** / **PHP Extensions**.
همچنین `display_errors=Off` و `log_errors=On` در production.

---

## ۲) ساختار فایل‌ها روی هاست

docroot باید پوشه `public_html` باشد. بقیه فایل‌ها **یک سطح بالاتر** از `public_html` قرار می‌گیرند:

```
/home/<cpanel-user>/
├── public_html/          ← محتویات پوشه public پروژه (index.php, index.html, fa/, en/, ar/, _next/, js/, img/, fonts/, .htaccess)
├── app/
├── admin/
├── config/
├── database/
├── storage/              ← قابل نوشتن
├── docs/
├── .env                  ← فقط روی سرور، هرگز در Git
├── .env.example
└── .env.production.example
```

**مهم:** محتویات `public` را داخل `public_html` بریز، نه خود پوشه `public` را.
`router.php` فقط برای سرور داخلی PHP است و روی هاست لازم نیست.

اگر `public_html` از قبل فایل دارد (مثلاً index.html پیش‌فرض)، اول بکاپ بگیر و فقط بعد از مطمئن شدن پاک کن.

---

## ۳) آپلود

1. فایل release را از File Manager آپلود کن (اگر zip است، با Extract).
2. در `public_html`، فایل مخفی `.htaccess` هم باید باشد (File Manager → Settings → Show Hidden Files).
3. اگر فایل‌ها در پوشه‌ای تودرتو استخراج شدند، محتویات را به ریشه `public_html` منتقل کن.

---

## ۴) ساخت دیتابیس

cPanel → **MySQL Databases**:

1. یک دیتابیس بساز، مثلاً `USER_arayemodern`.
2. یک کاربر MySQL بساز.
3. کاربر را به دیتابیس اضافه کن با دسترسی **ALL PRIVILEGES** (فقط روی همین دیتابیس).
4. نام‌ها معمولاً با پیشوند cPanel ساخته می‌شوند (`<user>_arayemodern`).

رمز را فقط در `.env` وارد کن.

---

## ۵) فایل `.env`

از `.env.production.example` کپی بگیر و به `.env` (یک سطح بالاتر از `public_html`) تبدیل کن:

```
APP_ENV=production
APP_DEBUG=0
APP_URL=https://arayemodern.ir
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<user>_arayemodern
DB_USERNAME=<user>_araye
DB_PASSWORD=<رمز واقعی>
SESSION_SECURE=1
```

- مجوز فایل: `600`
- `.env` هرگز در `public_html` یا GitHub نباشد.
- `SESSION_SECURE=1` فقط وقتی HTTPS فعال است. قبل از SSL، ورود ادمین ممکن است کار نکند (کوکی Secure روی HTTP ارسال نمی‌شود).

---

## ۶) Migration و Seed

در cPanel → **Terminal** (یا SSH):

```bash
cd ~
php database/migrate.php
php database/seed.php
```

- `migrate.php` جدول‌ها را idempotent می‌سازد.
- `seed.php` نقش‌ها/مجوزها/تنظیمات را وارد می‌کند.
- **دیتابیس production محلی/تستی را import نکن**؛ از صفر بساز.
- اگر دیتابیس از قبل داده دارد، اول بکاپ بگیر.

اگر Terminal نداری، با phpMyAdmin فقط `database/migrations/001_create_tables.sql` و `database/seeds/seed.sql` قابل اجرا هستند، اما ساخت کاربر مدیر بدون CLI ممکن نیست؛ بگو تا راه جایگزین آماده کنیم.

---

## ۷) ساخت اولین کاربر مدیر

در Terminal (رمز در تاریخچه شل ذخیره نشود):

```bash
cd ~
read -s -p "Admin password: " ADMIN_PASSWORD; echo
export ADMIN_PASSWORD
php admin/create-user.php --username=owner --name="Owner" --role=super_admin
unset ADMIN_PASSWORD
```

- رمز حداقل ۱۲ کاراکتر.
- هیچ حساب پیش‌فرضی وجود ندارد.
- ورود: `https://arayemodern.ir/admin/login`

---

## ۸) مجوزهای فایل

```bash
find ~ -type d -name storage -exec chmod 775 {} \;
chmod -R 775 ~/storage
chmod 600 ~/.env
chmod 644 ~/public_html/.htaccess
```

فایل‌های دیگری که سایت در runtime می‌نویسد: `storage/logs`, `storage/ratelimit`, `storage/uploads`, `storage/tmp`.

---

## ۹) SSL و دامنه

1. نیم‌سرورها را در پنل ثبت‌کننده روی `clns1.iranhost.com` و `clns2.iranhost.com` بگذار.
2. ۲ تا ۴ ساعت صبر کن.
3. cPanel → **SSL/TLS Status** → Run AutoSSL برای `arayemodern.ir` و `www`.
4. بعد از فعال شدن HTTPS، `.env` را با `SESSION_SECURE=1` تأیید کن.

---

## ۱۰) تست نهایی (Smoke Test)

- `https://arayemodern.ir/` → صفحه انتخاب زبان
- `/fa`, `/en`, `/ar` → 200
- `/fa/about` → 200 (اگر رکورد CMS نبود، نسخه استاتیک)
- `/admin/login` → 200
- `/fa/quote` → فرم و `rfq.js`
- CSS/JS/تصاویر/فونت‌ها → 200 در Network
- ورود ادمین → داشبورد
- `/admin/site` → ۳۱ صفحه
- `/admin/help` → راهنما
- یک استعلام آزمایشی ثبت کن و در `/admin/inquiries` ببین (بعد پاک/بایگانی کن)
- `/some-missing` → 404
- `/fa/about.html` → 301 به `/fa/about`

---

## ۱۱) امنیت production

- HTTPS فعال و `SESSION_SECURE=1`.
- `display_errors=Off`, `APP_DEBUG=0`.
- `.env` با مجوز ۶۰۰ و خارج از `public_html`.
- کاربر MySQL با حداقل دسترسی روی همان دیتابیس.
- رمز ادمین و cPanel قوی و غیرتکراری.
- بکاپ دوره‌ای دیتابیس + فایل‌ها.
- `storage/` و `app/` هرگز داخل `public_html` نباشند.
- آپلودهای رسانه خارج از `public_html` هستند و فقط با ورود مدیر قابل مشاهده‌اند.

---

## ۱۲) برگشت (Rollback)

- فایل‌ها: بکاپ قبلی `public_html` و پوشه‌های اپ را برگردان.
- دیتابیس: از dump گرفته‌شده restore کن.
- هر ذخیره در ویرایشگر صفحات سایت، نسخه پشتیبان در `storage/backups/site-html` می‌سازد.

---

## ۱۳) خطاهای رایج

| نشانه | علت احتمالی | راه‌حل |
|---|---|---|
| 500 | PHP version/extension یا `.env` | لاگ `error_log` و MultiPHP را چک کن |
| 503 در ادمین | اتصال دیتابیس | `DB_*` در `.env` و دسترسی کاربر |
| redirect loop | HTTPS پشت proxy | `X-Forwarded-Proto` در `.htaccess` هست؛ SSL را در cPanel چک کن |
| ورود ادمین انجام نمی‌شود | کوکی Secure روی HTTP | تا فعال شدن SSL صبر کن یا موقتاً `SESSION_SECURE=0` |
| 403 CSRF | نشست منقضی | صفحه را دوباره باز کن |
| 404 برای صفحه داخلی | `.htaccess` یا docroot اشتباه | `mod_rewrite` و اینکه محتویات در ریشه `public_html` است |
| صفحات قدیمی | کش مرورگر | Ctrl+F5 |

---

## ۱۴) رمز عبور مدیر

- تغییر رمز خودت: `/admin/password`
- بازنشانی رمز کاربر دیگر: `/admin/users/{id}/password` (نیاز به مجوز `users.manage`)
- اگر به پنل دسترسی نداری و مدیر دیگری هم نیست:
  - با SSH/Terminal: `php admin/reset-password.php --username=owner`
    رمز جدید در `storage/password-reset-owner.txt` نوشته می‌شود (چاپ نمی‌شود).
  - بدون Terminal: از phpMyAdmin مقدار `password_hash` را عوض کن (هش را با PHP محلی بساز) یا از پشتیبانی هاست کمک بگیر.
- هیچ رمزی در URL، لاگ یا خروجی CLI چاپ نمی‌شود.
