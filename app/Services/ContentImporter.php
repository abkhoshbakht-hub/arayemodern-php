<?php
declare(strict_types=1);

namespace Araye\Services;

use Araye\PageRules;
use DOMDocument;

/**
 * Repeatable DRY-RUN content importer. Never writes DB. Never changes files. No schema change.
 * Reads original HTML, maps fa/en/ar + slug, preserves source in data_json (as data; no frontend rewrite).
 */
final class ContentImporter {
    private const LANGS = ['fa','en','ar'];

    /** @return array{pages:array,groups:array,issues:array,summary:array} */
    public static function scan(string $publicRoot): array {
        $publicRoot = rtrim(realpath($publicRoot) ?: $publicRoot, DIRECTORY_SEPARATOR);
        $files = self::htmlFiles($publicRoot); $pages=[]; $issues=[];
        foreach ($files as $file) {
            $rel = ltrim(str_replace('\\','/',substr($file, strlen($publicRoot))), '/');
            $source = file_get_contents($file); if ($source===false) { $issues[]=['type'=>'unreadable','file'=>$rel]; continue; }
            $page = self::parsePage($file,$rel,$source);
            $pages[] = $page;
        }
        $groups = self::group($pages);
        // flag inconsistent groups / missing languages as decisions, no silent write.
        foreach ($groups as &$g) {
            $have = array_keys($g['translations']); sort($have);
            $missing = array_values(array_diff(self::LANGS,$have)); $g['missing_langs']=$missing;
            if ($missing) $issues[]=['type'=>'missing_translation','slug'=>$g['slug'],'missing'=>$missing];
            // slug compatibility check against current schema rule.
            if (!PageRules::isValidSlug($g['slug'])) { $g['slug_compatible']=false; $issues[]=['type'=>'incompatible_slug','slug'=>$g['slug']]; } else { $g['slug_compatible']=true; }
        } unset($g);
        return [
            'pages'=>$pages, 'groups'=>$groups, 'issues'=>$issues,
            'summary'=>['pages'=>count($pages),'groups'=>count($groups),'dry_run'=>true,'db_write'=>false,'schema_change'=>false],
        ];
    }

    /** @return array<string,mixed> */
    public static function parsePage(string $file, string $rel, string $source): array {
        [$lang,$slug,$kind] = self::classify($rel);
        $title=''; $description=''; $canonical=''; $seoTitle=''; $seoDescription=''; $ogImage=''; $noindex=false; $body=''; $innerBody='';
        $dom = new DOMDocument('1.0','UTF-8');
        $prev = libxml_use_internal_errors(true);
        @$dom->loadHTML('<?xml encoding="UTF-8"?>' . $source); // preserve source separately; no destructive output.
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        $xp = new \DOMXPath($dom);
        $t = $xp->query('//title'); if ($t && $t->length>0) $title=trim((string)$t->item(0)->textContent);
        $m = $xp->query('//meta[@name="description"]'); if($m&&$m->length>0){ $seoDescription=trim((string)$m->item(0)->getAttribute('content')); }
        $c = $xp->query('//link[@rel="canonical"]'); if($c&&$c->length>0){ $canonical=trim((string)$c->item(0)->getAttribute('href')); }
        $ot = $xp->query('//meta[@property="og:title"]'); if($ot&&$ot->length>0){ $seoTitle=trim((string)$ot->item(0)->getAttribute('content')); }
        $od = $xp->query('//meta[@property="og:description"]'); if($od&&$od->length>0){ $od2=trim((string)$od->item(0)->getAttribute('content')); if($od2!=='') $seoDescription=$od2; }
        $oi = $xp->query('//meta[@property="og:image"]'); if($oi&&$oi->length>0){ $ogImage=trim((string)$oi->item(0)->getAttribute('content')); }
        $ni = $xp->query('//meta[@name="robots"]'); if($ni&&$ni->length>0){ $noindex=str_contains(strtolower((string)$ni->item(0)->getAttribute('content')),'noindex'); }
        $b = $xp->query('//body'); if($b&&$b->length>0){ $innerBody=trim(self::innerHtml($dom,$b->item(0))); }
        return [
            'file'=>$rel,'lang'=>$lang,'slug'=>$slug,'kind'=>$kind,
            'title'=>$title,'seo_title'=>$seoTitle!==''?$seoTitle:$title,'seo_description'=>$seoDescription,
            'short_description'=>$seoDescription,'description'=>$innerBody,'canonical'=>$canonical,'og_image'=>$ogImage,'noindex'=>$noindex,
            'full_html'=>$source, // stored only in dry-run output / future data_json; no frontend rewrite.
            'meta'=>['dir'=>$xp->query('//html')->item(0) instanceof \DOMElement ? (string)$xp->query('//html')->item(0)->getAttribute('dir') : ''],
        ];
    }

    /** @return array{0:string,1:string,2:string} */
    private static function classify(string $rel): array {
        $rel=trim(str_replace('\\','/',$rel),'/');
        if ($rel==='index.html') return ['fa','home','root'];
        if (preg_match('#^(fa|en|ar)\.html$#',$rel,$m)) return [$m[1],'home','language_home'];
        if (preg_match('#^(fa|en|ar)/(.+)\.html$#',$rel,$m)) { $slug=$m[2]; if($slug==='index')$slug='home'; return [$m[1],$slug,'inner']; }
        return ['fa', preg_replace('/\.html$/','',basename($rel)) ?: 'unknown','unknown'];
    }

    /** @param array<string,mixed> $page */
    private static function slugForGroup(array $page): string { return (string)($page['slug'] ?? 'unknown'); }

    /** @param array<int,array<string,mixed>> $pages @return array<int,array<string,mixed>> */
    private static function group(array $pages): array {
        $groups=[];
        foreach ($pages as $p) {
            if (($p['kind'] ?? '')==='root') { // root picker not a fa/en/ar translated page.
                $groups['root']['slug']='home'; $groups['root']['kind']='root'; $groups['root']['translations']['root']=$p; continue;
            }
            $slug=self::slugForGroup($p); $key='page:'.$slug;
            $groups[$key]['slug']=$slug; $groups[$key]['kind']=$p['kind'] ?? 'inner'; $groups[$key]['translations'][$p['lang'] ?? 'fa']=$p;
        }
        return array_values($groups);
    }

    /** @return array<int,string> */
    private static function htmlFiles(string $root): array {
        if (!is_dir($root)) return []; $out=[];
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) { if ($f->isFile() && str_ends_with(strtolower($f->getFilename()),'.html')) { $rp=realpath($f->getPathname()); if($rp && str_starts_with($rp,$root.DIRECTORY_SEPARATOR)) $out[]=$rp; } }
        sort($out,SORT_STRING); return $out;
    }

    private static function innerHtml(DOMDocument $dom, \DOMNode $node): string { $html=''; foreach($node->childNodes as $child){ $html.=$dom->saveHTML($child); } return $html; }
}
