<?php
declare(strict_types=1);
/** Phase 4 standalone tests; no MySQL. */
require dirname(__DIR__) . '/app/autoload.php';
require dirname(__DIR__) . '/app/PageRules.php';
require dirname(__DIR__) . '/app/Security.php';
require dirname(__DIR__) . '/app/Services/PublicPageService.php';
require dirname(__DIR__) . '/app/Repositories/PageRepository.php';
require dirname(__DIR__) . '/app/Database.php';

use Araye\PageRules;
use Araye\Repositories\PageRepository;
use Araye\Services\PublicPageService;

function check(bool $c, string $m): void { if(!$c){fwrite(STDERR,"FAIL: {$m}\n");exit(1);} echo "OK: {$m}\n"; }

// lang + slug
check(PageRules::isValidLang('fa') && PageRules::isValidLang('en') && PageRules::isValidLang('ar'), 'fa/en/ar');
check(!PageRules::isValidLang('fr') && !PageRules::isValidLang('') && !PageRules::isValidLang('FA'), 'invalid lang');
check(PageRules::isValidSlug('about-us'), 'valid slug');
check(!PageRules::isValidSlug('about/us') && !PageRules::isValidSlug('..') && !PageRules::isValidSlug('a b') && !PageRules::isValidSlug('About'), 'invalid slug rejected');
// status public
check(PageRepository::isPublic(['status'=>'published']), 'published public');
check(!PageRepository::isPublic(['status'=>'draft']) && !PageRepository::isPublic(['status'=>'archived']) && !PageRepository::isPublic([]), 'draft/archived/missing not public');
// safe JSON
check(PublicPageService::safeJson('not json')===[], 'invalid json -> empty');
check(PublicPageService::safeJson('null')===[], 'null json -> empty');
check(PublicPageService::safeJson('[]')===[], 'array json -> []');
check(PublicPageService::safeJson('{"a":1}')===['a'=>1], 'object json');
// safe URL
check(PublicPageService::safeUrl('javascript:alert(1)')==='', 'javascript blocked');
check(PublicPageService::safeUrl('JaVaScRiPt:alert(1)')==='', 'case/space javascript blocked');
check(PublicPageService::safeUrl('vbscript:x')==='' && PublicPageService::safeUrl('data:text/html,x')==='' && PublicPageService::safeUrl('data:image/svg+xml,x')==='', 'data/text/html + svg blocked');
check(PublicPageService::safeUrl('https://example.com/x')==='https://example.com/x', 'https ok');
check(PublicPageService::safeUrl('/img/x.jpg')==='/img/x.jpg', 'relative ok');
// canonical
check(PublicPageService::canonical('', 'https://site', '/content/fa/x')==='https://site/content/fa/x', 'canonical fallback');
check(PublicPageService::canonical('https://site/fa/x', 'https://site', '/y')==='https://site/fa/x', 'canonical https');
check(PublicPageService::canonical('/fa/x', 'https://site', '/y')==='https://site/fa/x', 'canonical relative absolute');
check(!str_starts_with(PublicPageService::canonical('javascript:x','https://site','/y'),'javascript'), 'canonical blocks javascript');

// render published translated page: RTL/LTR, SEO, XSS, sanitized HTML, no raw invalid JSON
$page = [
  'page_slug'=>'about-us','translation_slug'=>'about-us','lang'=>'fa','title'=>'<script>alert(1)</script>درباره ما',
  'short_description'=>'توضیح','description'=>'<p>ok</p><script>alert(1)</script><a href="javascript:alert(1)">x</a><img src=x onerror=alert(1)>',
  'seo_title'=>'درباره','seo_description'=>'توضیح سئو','canonical'=>'','og_image'=>'javascript:x','noindex'=>0,
  'data_json'=>'not json','media_json'=>'not json','meta_json'=>'not json','page_type'=>'page'
];
$html = PublicPageService::render($page, 'https://site');
check(str_contains($html,'lang="fa" dir="rtl"'), 'fa RTL');
check(!str_contains(strtolower($html),'<script>alert') && !str_contains(strtolower($html),'onerror') && !str_contains(strtolower($html),'javascript:'), 'XSS sanitized');
check(str_contains($html,'<link rel="canonical" href="https://site/content/fa/about-us"'), 'canonical safe');
check(str_contains($html,'name="robots" content="index,follow"'), 'indexable default');
check(!str_contains($html,'not json'), 'invalid json not raw output');
$page['noindex']=1; $h2=PublicPageService::render($page,'https://site'); check(str_contains($h2,'noindex,nofollow'), 'noindex honored');
$page['lang']='en'; $page['noindex']=0; $h3=PublicPageService::render($page,'https://site'); check(str_contains($h3,'lang="en" dir="ltr"'), 'en LTR');
$page['lang']='ar'; $h4=PublicPageService::render($page,'https://site'); check(str_contains($h4,'lang="ar" dir="rtl"'), 'ar RTL');

echo "PUBLIC PAGES TESTS PASSED\n";
