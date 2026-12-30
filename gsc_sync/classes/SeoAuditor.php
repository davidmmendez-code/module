<?php
require_once __DIR__ . '/SeoFinding.php';
require_once __DIR__ . '/ContentRules.php';
require_once __DIR__ . '/HtmlInspector.php';
require_once __DIR__ . '/TechRules.php';
require_once __DIR__ . '/GscInsights.php';
require_once __DIR__ . '/Monitor404.php';
require_once __DIR__ . '/PsiRules.php';
require_once __DIR__ . '/IndexRules.php';
require_once __DIR__ . '/StructureRules.php';
require_once __DIR__ . '/SchemaRules.php';
require_once __DIR__ . '/LinkSuggester.php';

/**
 * Runs the audit: reads the catalogue from the database, opens a few sample pages of the shop
 * (with ?gsc_scan=1 so this module's own markup is not injected) and applies the rules.
 */
class SeoAuditor
{
    const MAX_ROWS = 20000;

    private $context;
    private $fetch;
    private $insights;

    /** $fetch: fn(string $url): array{0:int,1:string} (status, body). $insights: Search Console data, or null if not connected. */
    public function __construct(Context $context, ?callable $fetch = null, ?GscInsights $insights = null)
    {
        $this->context = $context;
        $this->fetch = $fetch ?: [self::class, 'curlFetch'];
        $this->insights = $insights;
    }

    public function run(): array
    {
        $rows = $this->collectRows();
        $pages = [];
        foreach ($this->samplePages() as $kind => $url) {
            $pages[$kind] = $this->inspectPage($url);
        }
        [$code, $body] = $this->fetchSafe($this->context->link->getBaseLink() . 'robots.txt');
        $robots = $code === 200 ? $body : null;

        $auto = (bool) Configuration::get('GSC_SD_AUTO');
        $gsc = null;
        $gscFindings = [];
        $gscError = '';
        if ($this->insights) {
            try {
                $g = $this->insights->analyze($rows);
                $gsc = $g['summary'];
                $gscFindings = $g['findings'];
            } catch (Throwable $e) {
                $gscError = $e->getMessage(); // the rest of the audit still works without Search Console
            }
        } else {
            $gscError = 'not_configured';
        }
        $schema = SchemaRules::analyze(array_diff_key($pages, ['category_sorted' => 1]));
        $findings = SeoFinding::sort(array_merge(
            ContentRules::analyze($rows),
            $schema['findings'],
            TechRules::analyze($pages, $robots, $this->hasStores(), $auto),
            $gscFindings,
            array_filter([$this->finding404()]),
            $this->structureFindings(),
            array_filter([LinkSuggester::analyze($rows), $this->imageAltFinding()]),
            $this->savedFindings()
        ));
        $this->saveScan($pages);

        return [
            'generated' => date('Y-m-d H:i'), 'score' => SeoFinding::score($findings), 'findings' => $findings,
            'entities' => count($rows), 'schema' => $schema['pages'], 'gsc' => $gsc, 'gsc_error' => $gscError,
            'pages_ok' => count(array_filter($pages, function ($p, $k) { return $k !== 'category_sorted' && empty($p['error']); }, ARRAY_FILTER_USE_BOTH)),
        ];
    }

    /** 404s need their own table: if it is missing (module not upgraded yet) the audit just skips them. */
    private function finding404(): ?array
    {
        try {
            Monitor404::ignoreNoise();
            return Rules404::finding(Monitor404::pending(50), $this->context->link->getBaseLink());
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Products in no active category and empty categories, from the database. */
    /** Images whose alternative text is empty (default language). One finding with the products affected; fixed from the audit panel. */
    private function imageAltFinding(): ?array
    {
        try {
            $db = Db::getInstance();
            $p = _DB_PREFIX_;
            $lang = (int) Configuration::get('PS_LANG_DEFAULT');
            $shop = (int) $this->context->shop->id;
            $link = $this->context->link;
            $total = (int) $db->getValue("SELECT COUNT(*) FROM {$p}image i JOIN {$p}product_shop ps ON ps.id_product = i.id_product AND ps.id_shop = $shop AND ps.active = 1
                LEFT JOIN {$p}image_lang il ON il.id_image = i.id_image AND il.id_lang = $lang WHERE il.legend IS NULL OR il.legend = ''");
            if ($total === 0) {
                return null;
            }
            $items = [];
            foreach ($db->executeS("SELECT i.id_product AS id, pl.name, COUNT(*) AS n FROM {$p}image i JOIN {$p}product_shop ps ON ps.id_product = i.id_product AND ps.id_shop = $shop AND ps.active = 1
                JOIN {$p}product_lang pl ON pl.id_product = i.id_product AND pl.id_lang = $lang AND pl.id_shop = $shop
                LEFT JOIN {$p}image_lang il ON il.id_image = i.id_image AND il.id_lang = $lang WHERE il.legend IS NULL OR il.legend = '' GROUP BY i.id_product, pl.name ORDER BY n DESC LIMIT 100") ?: [] as $r) {
                $items[] = ['label' => '#' . $r['id'] . ' ' . $r['name'], 'url' => $link->getProductLink((int) $r['id'], null, null, null, $lang, $shop), 'type' => 'product', 'id' => (int) $r['id'],
                    'detail' => (int) $r['n'] . ' imagen' . ((int) $r['n'] === 1 ? '' : 'es') . ' sin texto alternativo'];
            }
            $f = SeoFinding::make('images_no_alt', 'medium', 'Imágenes de producto sin texto alternativo',
                'El texto alternativo es lo que Google lee para entender una imagen y mostrarla en Google Imágenes, y lo que escuchan las personas que usan lector de pantalla. ' . $total . ' imágenes no lo tienen.',
                'Usa el botón «Rellenar los textos alternativos» de este análisis: pone el nombre del producto (y «vista 2», «vista 3»… en las siguientes fotos), sin tocar los que ya tengan texto. Se puede deshacer.',
                $items, false);
            $f['count'] = $total;
            return $f;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function structureFindings(): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $link = $this->context->link;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        try {
            $orph = [];
            foreach ($db->executeS("SELECT ps.id_product AS id, pl.name FROM {$p}product_shop ps
                JOIN {$p}product_lang pl ON pl.id_product = ps.id_product AND pl.id_lang = $lang AND pl.id_shop = $shop
                WHERE ps.id_shop = $shop AND ps.active = 1 AND ps.visibility IN ('both','catalog') AND NOT EXISTS (
                    SELECT 1 FROM {$p}category_product cp JOIN {$p}category c ON c.id_category = cp.id_category AND c.active = 1
                    WHERE cp.id_product = ps.id_product) LIMIT 200") ?: [] as $r) {
                $orph[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'url' => $link->getProductLink((int) $r['id'], null, null, null, $lang, $shop)];
            }
            $empty = [];
            foreach ($db->executeS("SELECT c.id_category AS id, cl.name FROM {$p}category c
                JOIN {$p}category_shop cs ON cs.id_category = c.id_category AND cs.id_shop = $shop
                JOIN {$p}category_lang cl ON cl.id_category = c.id_category AND cl.id_lang = $lang AND cl.id_shop = $shop
                WHERE c.active = 1 AND c.id_category <> $home AND c.is_root_category = 0 AND c.id_parent > 0
                AND NOT EXISTS (SELECT 1 FROM {$p}category_product cp JOIN {$p}product_shop ps2 ON ps2.id_product = cp.id_product
                    AND ps2.id_shop = $shop AND ps2.active = 1 WHERE cp.id_category = c.id_category)
                AND NOT EXISTS (SELECT 1 FROM {$p}category ch WHERE ch.id_parent = c.id_category AND ch.active = 1) LIMIT 200") ?: [] as $r) {
                $empty[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'url' => $link->getCategoryLink((int) $r['id'], null, $lang, null, $shop)];
            }
            return StructureRules::analyze($orph, $empty);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function blob(int $id): ?array
    {
        try {
            $raw = Db::getInstance()->getValue('SELECT data FROM `' . _DB_PREFIX_ . 'gsc_sync_report` WHERE id_report = ' . $id);
            $j = $raw ? json_decode($raw, true) : null;
            return is_array($j) ? $j : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Speed and index-status checks are slow, so they run on their own button; the audit shows the last saved result. */
    private function savedFindings(): array
    {
        $out = [];
        if (($b = $this->blob(3)) && isset($b['pages'])) {
            $out = array_merge($out, PsiRules::analyze($b['pages'], $b['urls'] ?? [], (string) ($b['measured'] ?? '')));
        }
        if (($b = $this->blob(4)) && isset($b['results'])) {
            $out = array_merge($out, IndexRules::analyze($b['results'], (string) ($b['measured'] ?? '')));
        }
        return $out;
    }

    /** URLs of one sample page per kind (home, product, category, cms, contact). */
    public function sampleUrls(): array
    {
        $pages = $this->samplePages();
        unset($pages['category_sorted']);
        return $pages;
    }

    /** What each sampled page already has, so the header hook only adds what is missing. */
    private function saveScan(array $pages): void
    {
        $scan = [];
        $local = false;
        foreach ($pages as $kind => $p) {
            if ($kind === 'category_sorted' || !empty($p['error']) || empty($p['facts'])) {
                continue;
            }
            $types = HtmlInspector::types($p['facts']);
            $scan[$kind] = ['types' => $types, 'og' => array_keys($p['facts']['og'])];
            foreach ($types as $t) {
                if (in_array($kind, ['home', 'contact'], true) && ($t === 'LocalBusiness' || substr($t, -5) === 'Store')) {
                    $local = true;
                }
            }
        }
        $scan['_local_missing'] = !$local && isset($pages['home']) && empty($pages['home']['error']);
        Configuration::updateValue('GSC_SCAN', json_encode($scan));
    }

    private function inspectPage(string $url): array
    {
        $scanUrl = $url . (strpos($url, '?') === false ? '?' : '&') . 'gsc_scan=1';
        [$code, $body] = $this->fetchSafe($scanUrl);
        if ($code !== 200) {
            return ['url' => $url, 'error' => $code === 0 ? 'sin respuesta' : 'HTTP ' . $code];
        }
        return ['url' => $url, 'facts' => HtmlInspector::inspect($body)];
    }

    private function fetchSafe(string $url): array
    {
        try {
            return ($this->fetch)($url);
        } catch (Throwable $e) {
            return [0, ''];
        }
    }

    public static function curlFetch(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'GscSyncAudit/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$body === false ? 0 : $code, $body === false ? '' : mb_substr((string) $body, 0, 2000000)];
    }

    private function samplePages(): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $link = $this->context->link;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $pages = ['home' => $link->getBaseLink($shop)];

        $id = (int) $db->getValue("SELECT ps.id_product FROM {$p}product_shop ps WHERE ps.id_shop = $shop AND ps.active = 1
            AND ps.visibility IN ('both','catalog') AND ps.price > 0 ORDER BY ps.date_upd DESC");
        if ($id) {
            $pages['product'] = $link->getProductLink($id, null, null, null, $lang, $shop);
        }
        $id = (int) $db->getValue("SELECT c.id_category FROM {$p}category c JOIN {$p}category_shop cs ON cs.id_category = c.id_category
            AND cs.id_shop = $shop WHERE c.active = 1 AND c.id_category <> $home AND c.is_root_category = 0 AND c.id_parent > 0 ORDER BY c.id_category");
        if ($id) {
            $pages['category'] = $link->getCategoryLink($id, null, $lang, null, $shop);
            $pages['category_sorted'] = $pages['category'] . '?order=product.price.asc'; // for the duplicate-URL check
        }
        $id = (int) $db->getValue("SELECT c.id_cms FROM {$p}cms c JOIN {$p}cms_shop cs ON cs.id_cms = c.id_cms
            AND cs.id_shop = $shop WHERE c.active = 1 ORDER BY c.id_cms");
        if ($id) {
            $pages['cms'] = $link->getCMSLink($id, null, null, $lang, $shop);
        }
        $pages['contact'] = $link->getPageLink('contact', true, $lang);
        return $pages;
    }

    private function hasStores(): bool
    {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'store` WHERE active = 1') > 0;
    }

    private function collectRows(): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $link = $this->context->link;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $rows = [];
        $lim = self::MAX_ROWS;

        $products = $db->executeS("SELECT p.id_product AS id, pl.name, pl.meta_title, pl.meta_description,
                pl.description_short AS short, pl.description AS long_text,
                (SELECT COUNT(*) FROM {$p}image i WHERE i.id_product = p.id_product) AS images
            FROM {$p}product p JOIN {$p}product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = $shop
            JOIN {$p}product_lang pl ON pl.id_product = p.id_product AND pl.id_lang = $lang AND pl.id_shop = $shop
            WHERE ps.active = 1 AND ps.visibility IN ('both','catalog') ORDER BY p.id_product LIMIT $lim") ?: [];
        foreach ($products as $r) {
            $rows[] = $this->row('product', $r, $link->getProductLink((int) $r['id'], null, null, null, $lang, $shop), (int) $r['images']);
        }
        $cats = $db->executeS("SELECT c.id_category AS id, cl.name, cl.meta_title, cl.meta_description, '' AS short, cl.description AS long_text
            FROM {$p}category c JOIN {$p}category_shop cs ON cs.id_category = c.id_category AND cs.id_shop = $shop
            JOIN {$p}category_lang cl ON cl.id_category = c.id_category AND cl.id_lang = $lang AND cl.id_shop = $shop
            WHERE c.active = 1 AND c.id_category <> $home AND c.is_root_category = 0 AND c.id_parent > 0 ORDER BY c.id_category LIMIT $lim") ?: [];
        foreach ($cats as $r) {
            $rows[] = $this->row('category', $r, $link->getCategoryLink((int) $r['id'], null, $lang, null, $shop), null);
        }
        $cms = $db->executeS("SELECT c.id_cms AS id, cl.meta_title AS name, cl.meta_title, cl.meta_description, '' AS short, cl.content AS long_text
            FROM {$p}cms c JOIN {$p}cms_shop cs ON cs.id_cms = c.id_cms AND cs.id_shop = $shop
            JOIN {$p}cms_lang cl ON cl.id_cms = c.id_cms AND cl.id_lang = $lang AND cl.id_shop = $shop
            WHERE c.active = 1 ORDER BY c.id_cms LIMIT $lim") ?: [];
        foreach ($cms as $r) {
            $rows[] = $this->row('cms', $r, $link->getCMSLink((int) $r['id'], null, null, $lang, $shop), null);
        }
        return $rows;
    }

    private function row(string $type, array $r, string $url, ?int $images): array
    {
        return ['type' => $type, 'id' => (int) $r['id'], 'name' => (string) $r['name'], 'meta_title' => (string) $r['meta_title'],
            'meta_description' => (string) $r['meta_description'], 'short' => (string) $r['short'], 'long' => (string) $r['long_text'],
            'url' => $url, 'images' => $images];
    }
}
