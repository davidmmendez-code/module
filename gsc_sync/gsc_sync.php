<?php
/**
 * Search Console Sync – keeps Google Search Console informed: serves a sitemap with a reliable
 * lastmod and resubmits it whenever products, categories or pages change. It also audits the shop's SEO
 * (content, technical, structured data, Search Console data) with prioritised recommendations, and adds missing structured data.
 * Targets PrestaShop 1.7.8 (PHP 7.1-7.4), 8.x and 9.x (PHP 8.1+).
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/GscClient.php';
require_once __DIR__ . '/classes/GscSecret.php';
require_once __DIR__ . '/classes/SitemapBuilder.php';
require_once __DIR__ . '/classes/SeoAuditor.php';
require_once __DIR__ . '/classes/SeoReportView.php';
require_once __DIR__ . '/classes/StructuredData.php';
require_once __DIR__ . '/classes/StoreHours.php';

class Gsc_Sync extends Module
{
    const HOOKS = [
        'actionObjectProductAddAfter', 'actionObjectProductUpdateAfter', 'actionObjectProductDeleteAfter',
        'actionObjectCategoryAddAfter', 'actionObjectCategoryUpdateAfter',
        'actionObjectCmsAddAfter', 'actionObjectCmsUpdateAfter',
    ];
    const CONFIG = ['GSC_SITE_URL', 'GSC_SITEMAP_URL', 'GSC_SA_JSON', 'GSC_MIN_INTERVAL', 'GSC_LAST_SITEMAP', 'GSC_SD_AUTO', 'GSC_SCAN'];

    public function __construct()
    {
        $this->name = 'gsc_sync';
        $this->tab = 'seo';
        $this->version = '1.2.0';
        $this->author = 'Dynamic';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.8', 'max' => '9.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Search Dimension';
        $this->description = 'Keeps Google Search Console informed and audits the shop SEO with recommendations.';
    }

    public function install()
    {
        $ok = parent::install();
        foreach (self::HOOKS as $hook) {
            $ok = $ok && $this->registerHook($hook);
        }
        return $ok && $this->registerHook('displayHeader') && $this->runSql(__DIR__ . '/sql/install.php')
            && Configuration::updateValue('GSC_MIN_INTERVAL', 60)
            && Configuration::updateValue('GSC_SD_AUTO', 1);
    }

    /** Keeps the log table; removes only the settings (and with them the stored key). */
    public function uninstall()
    {
        foreach (self::CONFIG as $k) {
            Configuration::deleteByName($k);
        }
        return parent::uninstall();
    }

    private function runSql(string $file): bool
    {
        foreach (require $file as $query) {
            if (!Db::getInstance()->execute(str_replace('PREFIX_', _DB_PREFIX_, $query))) {
                return false;
            }
        }
        return true;
    }

    // ---- Configure page ----------------------------------------------------

    public function getContent()
    {
        $notice = '';
        if (Tools::isSubmit('save_gsc')) {
            $notice = $this->saveSettings();
        } elseif (Tools::isSubmit('send_now')) {
            $notice = $this->sendNow();
        } elseif (Tools::isSubmit('test_gsc')) {
            $notice = $this->testConnection();
        } elseif (Tools::isSubmit('run_audit')) {
            $notice = $this->runAudit();
        }
        $baseUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        return $notice . $this->auditPanel($baseUrl) . $this->settingsForm($baseUrl) . $this->logTable();
    }

    private function saveSettings(): string
    {
        $json = trim((string) Tools::getValue('sa_json'));
        if ($json !== '') {
            $key = json_decode($json, true);
            if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
                return '<div class="alert alert-danger">El JSON de la cuenta de servicio no es válido (falta client_email o private_key). No se ha guardado nada.</div>';
            }
            Configuration::updateValue('GSC_SA_JSON', GscSecret::encrypt($json, $this->secretKey()));
        }
        Configuration::updateValue('GSC_SITE_URL', trim((string) Tools::getValue('site_url')));
        Configuration::updateValue('GSC_SITEMAP_URL', trim((string) Tools::getValue('sitemap_url')));
        Configuration::updateValue('GSC_MIN_INTERVAL', max(1, (int) Tools::getValue('min_interval')));
        return '<div class="alert alert-success">Configuración guardada.</div>';
    }

    private function sendNow(): string
    {
        try {
            $this->submitSitemap(true);
            return '<div class="alert alert-success">Sitemap enviado a Search Console.</div>';
        } catch (Throwable $e) {
            return '<div class="alert alert-danger">' . $this->h($e->getMessage()) . '</div>';
        }
    }

    /** Checks the key works and that the service account is an owner of the configured property. */
    private function testConnection(): string
    {
        try {
            $sites = $this->client()->listSites();
        } catch (Throwable $e) {
            return '<div class="alert alert-danger">No se pudo conectar: ' . $this->h($e->getMessage()) . '</div>';
        }
        $site = (string) Configuration::get('GSC_SITE_URL');
        if (!isset($sites[$site])) {
            return '<div class="alert alert-warning">La conexión funciona, pero la cuenta de servicio no tiene acceso a «' . $this->h($site)
                . '». Añade su email como propietario en Search Console. Propiedades visibles: '
                . $this->h($sites ? implode(', ', array_keys($sites)) : 'ninguna') . '.</div>';
        }
        if ($sites[$site] !== 'siteOwner') {
            return '<div class="alert alert-warning">Conectado, pero el permiso es «' . $this->h($sites[$site])
                . '». Para enviar sitemaps hace falta ser propietario.</div>';
        }
        return '<div class="alert alert-success">Conexión correcta: la cuenta es propietaria de ' . $this->h($site) . '.</div>';
    }

    // ---- SEO audit -----------------------------------------------------------

    private function runAudit(): string
    {
        Configuration::updateValue('GSC_SD_AUTO', Tools::getValue('sd_auto') ? 1 : 0);
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        try {
            $insights = $this->isConfigured() ? new GscInsights($this->client(), (string) Configuration::get('GSC_SITE_URL')) : null;
            $report = (new SeoAuditor($this->context, null, $insights))->run();
            Db::getInstance()->execute('REPLACE INTO `' . _DB_PREFIX_ . "gsc_sync_report` (id_report, data) VALUES (1, '"
                . pSQL(json_encode($report, JSON_UNESCAPED_UNICODE), true) . "')");
            return '<div class="alert alert-success">Análisis completado.</div>';
        } catch (Throwable $e) {
            return '<div class="alert alert-danger">No se pudo completar el análisis: ' . $this->h($e->getMessage()) . '</div>';
        }
    }

    private function lastReport(): ?array
    {
        $raw = Db::getInstance()->getValue('SELECT data FROM `' . _DB_PREFIX_ . 'gsc_sync_report` WHERE id_report = 1');
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    private function auditPanel(string $action): string
    {
        return '<div class="panel"><h3>Auditoría SEO</h3>'
            . '<form method="post" action="' . $this->h($action) . '">'
            . '<div class="checkbox"><label><input type="checkbox" name="sd_auto" value="1"' . (Configuration::get('GSC_SD_AUTO') ? ' checked' : '') . '> '
            . 'Añadir automáticamente los datos estructurados y etiquetas Open Graph que falten '
            . '<span class="text-muted">(solo los que el análisis no encuentre ya en el tema, para no duplicarlos)</span></label></div>'
            . '<button class="btn btn-primary" type="submit" name="run_audit" value="1">Analizar ahora</button> '
            . '<span class="text-muted">Revisa el catálogo y abre unas pocas páginas de la tienda. Vuelve a analizar si cambias de tema.</span>'
            . '</form><hr>' . SeoReportView::render($this->lastReport()) . '</div>';
    }

    // ---- Structured data & Open Graph (only what the audit found missing) ----

    private function currentKind(): string
    {
        $map = ['index' => 'home', 'product' => 'product', 'category' => 'category', 'cms' => 'cms', 'contact' => 'contact'];
        $page = (string) ($this->context->controller->php_self ?? '');
        return $map[$page] ?? '';
    }

    public function hookDisplayHeader($params)
    {
        // Markup must never break the storefront page.
        try {
            return $this->headMarkup();
        } catch (Throwable $e) {
            error_log('Search Console Sync displayHeader: ' . $e->getMessage());
            return '';
        }
    }

    private function headMarkup(): string
    {
        if (!Configuration::get('GSC_SD_AUTO') || Tools::getValue('gsc_scan')) {
            return '';
        }
        $scan = json_decode((string) Configuration::get('GSC_SCAN'), true);
        $kind = $this->currentKind();
        if (!is_array($scan) || $kind === '' || !isset($scan[$kind])) {
            return ''; // no audit yet, or this kind of page was not analysed: add nothing
        }
        $has = function (string $t) use ($scan, $kind) { return in_array($t, $scan[$kind]['types'], true); };
        $ctx = $this->context;
        $link = $ctx->link;
        $lang = (int) $ctx->language->id;
        $name = (string) Configuration::get('PS_SHOP_NAME');
        $base = $link->getBaseLink();
        $out = [];
        $og = ['og:site_name' => $name, 'og:type' => 'website'];
        $page = method_exists($ctx->controller, 'getTemplateVarPage') ? $ctx->controller->getTemplateVarPage() : [];
        $og['og:title'] = (string) ($page['meta']['title'] ?? '');
        $og['og:description'] = (string) ($page['meta']['description'] ?? '');
        $og['og:url'] = Tools::getShopProtocol() . ($_SERVER['HTTP_HOST'] ?? '') . strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $logo = Configuration::get('PS_LOGO') ? $link->getMediaLink(_PS_IMG_ . Configuration::get('PS_LOGO')) : null;
        $og['og:image'] = (string) $logo;

        if ($kind === 'home') {
            if (!$has('Organization')) {
                $out[] = StructuredData::script(StructuredData::organization($name, $base, $logo));
            }
            if (!$has('WebSite')) {
                $out[] = StructuredData::script(StructuredData::website($name, $base));
            }
            if (!empty($scan['_local_missing'])) {
                foreach ($this->storeData($lang) as $store) {
                    $out[] = StructuredData::script(StructuredData::localBusiness($store));
                }
            }
        } elseif ($kind === 'product') {
            $product = $this->productData((int) Tools::getValue('id_product'), $lang);
            if ($product) {
                $og['og:type'] = 'product';
                $og['og:image'] = $product['image'] ?: $og['og:image'];
                $og['product:price:amount'] = number_format($product['price'], 2, '.', '');
                $og['product:price:currency'] = $product['currency'];
                if (!$has('Product')) {
                    $out[] = StructuredData::script(StructuredData::product($product));
                }
                if (!$has('BreadcrumbList')) {
                    $out[] = StructuredData::script(StructuredData::breadcrumb($this->trail($product['id_category'], $lang, [$product['name'], $product['url']])));
                }
            }
        } elseif ($kind === 'category' && !$has('BreadcrumbList')) {
            $id = (int) Tools::getValue('id_category');
            if ($id) {
                $out[] = StructuredData::script(StructuredData::breadcrumb($this->trail($id, $lang, null)));
            }
        }
        $out[] = StructuredData::openGraph($og, $scan[$kind]['og']);
        return implode("\n", array_filter($out)) . "\n";
    }

    /** Home › parent categories › (current page), from real category data. */
    private function trail(int $idCategory, int $lang, ?array $last): array
    {
        $link = $this->context->link;
        $root = (int) Configuration::get('PS_ROOT_CATEGORY');
        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $items = [['Inicio', $link->getBaseLink()]];
        $cat = new Category($idCategory, $lang);
        $parents = array_reverse($cat->getParentsCategories($lang));
        foreach ($parents as $c) {
            if ((int) $c['id_category'] === $root || (int) $c['id_category'] === $home) {
                continue;
            }
            $items[] = [(string) $c['name'], $link->getCategoryLink((int) $c['id_category'], null, $lang)];
        }
        if ($last) {
            $items[] = $last;
        }
        return $items;
    }

    private function productData(int $id, int $lang): ?array
    {
        $prod = new Product($id, false, $lang);
        if (!Validate::isLoadedObject($prod) || !$prod->active) {
            return null;
        }
        $link = $this->context->link;
        $image = '';
        $cover = Product::getCover($id);
        if ($cover) {
            $type = method_exists('ImageType', 'getFormattedName') ? ImageType::getFormattedName('large') : 'large_default';
            $image = $link->getImageLink((string) $prod->link_rewrite, $id . '-' . $cover['id_image'], $type);
        }
        $inStock = StockAvailable::getQuantityAvailableByProduct($id) > 0 || StockAvailable::outOfStock($id) == 1
            || (StockAvailable::outOfStock($id) == 2 && (bool) Configuration::get('PS_ORDER_OUT_OF_STOCK'));
        return [
            'id_category' => (int) $prod->id_category_default,
            'name' => (string) $prod->name, 'url' => $link->getProductLink($prod, null, null, null, $lang),
            'image' => $image, 'description' => mb_substr(ContentRules::text((string) ($prod->description_short ?: $prod->description)), 0, 300),
            'sku' => (string) $prod->reference, 'ean13' => (string) $prod->ean13,
            'brand' => $prod->id_manufacturer ? (string) Manufacturer::getNameById((int) $prod->id_manufacturer) : '',
            'price' => (float) Product::getPriceStatic($id, true, null, 2), 'currency' => $this->context->currency->iso_code,
            'in_stock' => $inStock,
        ];
    }

    /** Active physical stores. Store name/address live in store_lang on recent versions and in store on old ones. */
    private function storeData(int $lang): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        // Recent versions keep name/address/hours in store_lang; older ones in store itself.
        $legacy = !$db->executeS("SHOW TABLES LIKE '{$p}store_lang'");
        $rows = $legacy
            ? $db->executeS("SELECT s.* FROM {$p}store s WHERE s.active = 1")
            : $db->executeS("SELECT s.*, sl.name, sl.address1, sl.hours FROM {$p}store s
                JOIN {$p}store_lang sl ON sl.id_store = s.id_store AND sl.id_lang = $lang WHERE s.active = 1");
        $url = $this->context->link->getPageLink('stores', true, $lang);
        $out = [];
        foreach ($rows ?: [] as $r) {
            $out[] = ['name' => (string) $r['name'], 'url' => $url, 'street' => (string) $r['address1'], 'city' => (string) $r['city'],
                'postcode' => (string) $r['postcode'], 'country' => (string) Country::getIsoById((int) $r['id_country']),
                'phone' => (string) $r['phone'], 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'],
                'hours' => StoreHours::specs($r['hours'] ?? '')];
        }
        return $out;
    }

    private function serviceAccountEmail(): string
    {
        $key = $this->serviceKey();
        return (string) ($key['client_email'] ?? '');
    }

    private function settingsForm(string $action): string
    {
        $email = $this->serviceAccountEmail();
        $has = $email !== '' ? 'Clave guardada (déjalo vacío para conservarla)' : 'Pega aquí el JSON de la cuenta de servicio';
        $sitemapDefault = Configuration::get('GSC_SITEMAP_URL') ?: $this->sitemapUrl();
        return '<div class="panel"><h3>Search Console Sync</h3>'
            . '<form method="post" action="' . $this->h($action) . '">'
            . '<p class="text-muted">1) Crea una cuenta de servicio en Google Cloud y activa la API «Google Search Console». '
            . '2) Añade su email como <b>propietario</b> de la propiedad en Search Console.'
            . ($email !== '' ? '<br>Email de la cuenta guardada: <b>' . $this->h($email) . '</b>' : '') . '</p>'
            . '<div class="form-group"><label>Propiedad de Search Console</label>'
            . '<input class="form-control" name="site_url" placeholder="sc-domain:ejemplo.es  o  https://www.ejemplo.es/" value="' . $this->h((string) Configuration::get('GSC_SITE_URL')) . '"></div>'
            . '<div class="form-group"><label>URL del sitemap</label>'
            . '<input class="form-control" name="sitemap_url" value="' . $this->h((string) $sitemapDefault) . '">'
            . '<p class="help-block">Por defecto, el sitemap de este módulo, con la fecha real de modificación de cada URL.</p></div>'
            . '<div class="form-group"><label>Cuenta de servicio (JSON)</label>'
            . '<textarea class="form-control" rows="4" name="sa_json" placeholder="' . $this->h($has) . '"></textarea></div>'
            . '<div class="form-group"><label>Mínimo entre envíos del sitemap (minutos)</label>'
            . '<input class="form-control" style="width:120px" type="number" min="1" name="min_interval" value="' . (int) Configuration::get('GSC_MIN_INTERVAL') . '"></div>'
            . '<button class="btn btn-primary" type="submit" name="save_gsc" value="1">Guardar</button> '
            . '<button class="btn btn-default" type="submit" name="test_gsc" value="1">Probar conexión</button> '
            . '<button class="btn btn-default" type="submit" name="send_now" value="1">Enviar sitemap ahora</button>'
            . '</form></div>';
    }

    private function logTable(): string
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'gsc_sync_log` ORDER BY id_log DESC LIMIT 30'
        ) ?: [];
        $html = '<div class="panel"><h3>Últimos envíos</h3><table class="table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Destino</th><th>Resultado</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . $this->h($r['date_add']) . '</td><td>' . $this->h($r['type']) . '</td><td>' . $this->h($r['target'])
                . '</td><td>' . ($r['ok'] ? 'OK' : '<span class="text-danger">' . $this->h($r['message']) . '</span>') . '</td></tr>';
        }
        return $html . ($rows ? '' : '<tr><td colspan="4" class="text-muted">Sin envíos todavía.</td></tr>') . '</tbody></table></div>';
    }

    private function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    // ---- Sitemap -------------------------------------------------------------

    public function sitemapUrl(): string
    {
        return $this->context->link->getModuleLink($this->name, 'sitemap');
    }

    /** Active, visible URLs of the current shop with their real modification date. */
    public function collectSitemapEntries(): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $link = $this->context->link;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        $entries = [['loc' => $link->getBaseLink($shop), 'lastmod' => null]];

        $products = $db->executeS(
            "SELECT p.id_product, ps.date_upd FROM {$p}product p
             JOIN {$p}product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = $shop
             WHERE ps.active = 1 AND ps.visibility IN ('both', 'catalog') ORDER BY p.id_product"
        ) ?: [];
        foreach ($products as $r) {
            $entries[] = ['loc' => $link->getProductLink((int) $r['id_product'], null, null, null, $lang, $shop), 'lastmod' => $r['date_upd']];
        }

        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $cats = $db->executeS(
            "SELECT c.id_category, cs.date_upd FROM {$p}category c
             JOIN {$p}category_shop cs ON cs.id_category = c.id_category AND cs.id_shop = $shop
             WHERE c.active = 1 AND c.id_category <> $home AND c.is_root_category = 0 ORDER BY c.id_category"
        ) ?: [];
        foreach ($cats as $r) {
            $entries[] = ['loc' => $link->getCategoryLink((int) $r['id_category'], null, $lang, null, $shop), 'lastmod' => $r['date_upd']];
        }

        // CMS pages have no modification date, so no lastmod is sent for them.
        $cms = $db->executeS(
            "SELECT c.id_cms FROM {$p}cms c JOIN {$p}cms_shop cs ON cs.id_cms = c.id_cms AND cs.id_shop = $shop
             WHERE c.active = 1 ORDER BY c.id_cms"
        ) ?: [];
        foreach ($cms as $r) {
            $entries[] = ['loc' => $link->getCMSLink((int) $r['id_cms'], null, null, $lang, $shop), 'lastmod' => null];
        }
        return $entries;
    }

    // ---- Hooks -------------------------------------------------------------

    // Every catalogue change means the sitemap is stale.
    public function hookActionObjectProductAddAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectProductUpdateAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectProductDeleteAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectCategoryAddAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectCategoryUpdateAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectCmsAddAfter($params)
    {
        $this->onChange();
    }

    public function hookActionObjectCmsUpdateAfter($params)
    {
        $this->onChange();
    }

    /** Never lets a Google failure break saving in the back office. */
    private function onChange(): void
    {
        try {
            if ($this->isConfigured()) {
                $this->submitSitemap(false);
            }
        } catch (Throwable $e) {
            error_log('Search Console Sync: ' . $e->getMessage());
        }
    }

    // ---- Sending -----------------------------------------------------------

    /** Shop secret used to encrypt the stored key: the cookie key (PrestaShop 1.7-9). */
    private function secretKey(): string
    {
        foreach (['_COOKIE_KEY_', '_NEW_COOKIE_KEY_'] as $const) {
            if (defined($const) && constant($const) !== '') {
                return (string) constant($const);
            }
        }
        throw new RuntimeException('No se encontró la clave de cookies de PrestaShop para cifrar la clave de Google.');
    }

    private function serviceKey(): array
    {
        try {
            $plain = GscSecret::decrypt((string) Configuration::get('GSC_SA_JSON'), $this->secretKey());
        } catch (RuntimeException $e) {
            return [];
        }
        $key = json_decode($plain, true);
        return is_array($key) ? $key : [];
    }

    private function isConfigured(): bool
    {
        return $this->serviceKey() && Configuration::get('GSC_SITE_URL') && Configuration::get('GSC_SITEMAP_URL');
    }

    private function client(): GscClient
    {
        $key = $this->serviceKey();
        if (!$key) {
            throw new RuntimeException('Falta la cuenta de servicio de Google (o no se puede descifrar: ¿cambió la clave de cookies?).');
        }
        return new GscClient($key);
    }

    /** Throttled unless forced, so a bulk import does not call Google once per product. */
    private function submitSitemap(bool $force): void
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Completa la configuración (propiedad, sitemap y cuenta de servicio).');
        }
        $last = (int) Configuration::get('GSC_LAST_SITEMAP');
        if (!$force && time() - $last < (int) Configuration::get('GSC_MIN_INTERVAL') * 60) {
            return;
        }
        $target = (string) Configuration::get('GSC_SITEMAP_URL');
        try {
            $this->client()->submitSitemap((string) Configuration::get('GSC_SITE_URL'), $target);
            Configuration::updateValue('GSC_LAST_SITEMAP', time());
            $this->log('sitemap', $target, true, '');
        } catch (Throwable $e) {
            $this->log('sitemap', $target, false, $e->getMessage());
            throw $e;
        }
    }

    private function log(string $type, string $target, bool $ok, string $message): void
    {
        Db::getInstance()->insert('gsc_sync_log', [
            'type' => pSQL($type), 'target' => pSQL(mb_substr($target, 0, 255)),
            'ok' => (int) $ok, 'message' => pSQL(mb_substr($message, 0, 255)), 'date_add' => date('Y-m-d H:i:s'),
        ]);
    }
}
