<?php
declare(strict_types=1);
/** Standalone tests; no MySQL. */
require dirname(__DIR__) . '/app/autoload.php';
require dirname(__DIR__) . '/app/PageRules.php';
require dirname(__DIR__) . '/app/Security.php';
require dirname(__DIR__) . '/app/Auth.php';
require dirname(__DIR__) . '/app/Database.php';
require dirname(__DIR__) . '/app/Repositories/PageRepository.php';

use Araye\Auth;
use Araye\HtmlSanitizer;
use Araye\PageRules;
use Araye\Repositories\PageRepository;
use Araye\Security;

function check(bool $c, string $m): void { if(!$c){fwrite(STDERR,"FAIL: {$m}\n");exit(1);} echo "OK: {$m}\n"; }

if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) @session_start();

// slug
check(PageRules::isValidSlug('about-us'), 'valid slug');
check(!PageRules::isValidSlug('About Us'), 'reject uppercase/space');
check(!PageRules::isValidSlug('about--us'), 'reject double hyphen');
check(!PageRules::isValidSlug('-about'), 'reject leading hyphen');
check(!PageRules::isValidSlug('about-'), 'reject trailing hyphen');
check(!PageRules::isValidSlug('about/us'), 'reject slash');
check(!PageRules::isValidSlug(''), 'reject empty');
check(!PageRules::isValidSlug(str_repeat('a',191)), 'reject >190');
check(PageRules::normalizeSlug('About-US')==='about-us', 'normalize lowercases');
// lang
check(PageRules::isValidLang('fa') && PageRules::isValidLang('en') && PageRules::isValidLang('ar'), 'fa/en/ar valid');
check(!PageRules::isValidLang('fr') && !PageRules::isValidLang('FA'), 'reject invalid lang');
// status
check(PageRules::isValidStatus('draft') && PageRules::isValidStatus('published') && PageRules::isValidStatus('archived'), 'statuses');
check(!PageRules::isValidStatus('live'), 'reject invalid status');
// no duplicate translation key
check(PageRepository::translationKey(1,'fa')==='1|fa', 'translation key');
check(PageRepository::translationKey(1,'fa')!==PageRepository::translationKey(1,'en'), 'different lang key');
check(PageRepository::translationKey(1,'fa')!==PageRepository::translationKey(2,'fa'), 'different page key');
// missing translation safe
$e = PageRepository::emptyTranslation(5,'ar'); check($e['lang']==='ar' && $e['title']==='' && $e['is_complete']===0, 'missing translation no error');
// completeness
check(PageRepository::translationComplete(['title'=>'x','description'=>'y']), 'complete');
check(!PageRepository::translationComplete(['title'=>'x','description'=>'']), 'incomplete');
// only published public
check(!PageRepository::isPublic(['status'=>'draft']) && PageRepository::isPublic(['status'=>'published']), 'draft not public');
// XSS sanitizer
$dirty = '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">x</a>';
$clean = HtmlSanitizer::clean($dirty);
check(!str_contains(strtolower($clean),'<script') && !str_contains(strtolower($clean),'onerror') && !str_contains(strtolower($clean),'javascript:'), 'XSS sanitized');
// CSRF (session started at script top before output)
$_SESSION['csrf'] = 'abc123';
check(Security::csrfValid('abc123'), 'CSRF valid');
check(!Security::csrfValid('wrong') && !Security::csrfValid(null), 'CSRF rejects wrong/missing');

// RBAC against in-memory SQLite (no MySQL). Auth::can uses prepared statements.
if (extension_loaded('pdo_sqlite')) {
    $db = new \PDO('sqlite::memory:'); $db->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY, slug TEXT); CREATE TABLE user_roles(user_id INTEGER, role_id INTEGER); CREATE TABLE permissions(id INTEGER PRIMARY KEY, slug TEXT); CREATE TABLE role_permissions(role_id INTEGER, permission_id INTEGER);");
    $db->exec("INSERT INTO roles(id,slug) VALUES (1,'super_admin'),(2,'editor'); INSERT INTO user_roles(user_id,role_id) VALUES (1,1),(2,2); INSERT INTO permissions(id,slug) VALUES (1,'content.publish');");
    check(Auth::can($db,1,'content.publish'), 'super_admin can');
    check(!Auth::can($db,2,'content.publish'), 'editor cannot publish');
    check(!Auth::can($db,999,'content.publish'), 'unknown user cannot');
}

echo "PAGE STAGE TESTS PASSED\n";
