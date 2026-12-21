<?php
/**
 * Search Console Sync – keeps Google Search Console informed: serves a sitemap with a reliable
 * lastmod and resubmits it whenever products, categories or pages change.
 * Targets PrestaShop 1.7.x (PHP 7.4) and 8.x.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/GscClient.php';
require_once __DIR__ . '/classes/GscSecret.php';
require_once __DIR__ . '/classes/SitemapBuilder.php';

class Gsc_Sync extends Module
{
    const HOOKS = [
        'actionObjectProductAddAfter', 'actionObjectProductUpdateAfter', 'actionObjectProductDeleteAfter',
        'actionObjectCategoryAddAfter', 'actionObjectCategoryUpdateAfter',
        'actionObjectCmsAddAfter', 'actionObjectCmsUpdateAfter',
    ];
    const CONFIG = ['GSC_SITE_URL', 'GSC_SITEMAP_URL', 'GSC_SA_JSON', 'GSC_MIN_INTERVAL', 'GSC_LAST_SITEMAP'];

    public function __construct()
    {
        $this->name = 'gsc_sync';
        $this->tab = 'seo';
        $this->version = '1.0.0';
        $this->author = 'TBD';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0', 'max' => '8.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Search Console Sync';
        $this->description = 'Keeps Google Search Console informed when products, categories or pages change.';
    }

    public function install()
    {
        $ok = parent::install();
        foreach (self::HOOKS as $hook) {
            $ok = $ok && $this->registerHook($hook);
        }
        return $ok && $this->runSql(__DIR__ . '/sql/install.php')
            && Configuration::updateValue('GSC_MIN_INTERVAL', 60);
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
        }
        $baseUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        return $notice . $this->settingsForm($baseUrl) . $this->logTable();
    }

    private function saveSettings(): string
    {
        $json = trim((string) Tools::getValue('sa_json'));
        if ($json !== '') {
            $key = json_decode($json, true);
            if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
                return '<div class="alert alert-danger">El JSON de la cuenta de servicio no es válido (falta client_email o private_key). No se ha guardado nada.</div>';
            }
            Configuration::updateValue('GSC_SA_JSON', GscSecret::encrypt($json, _COOKIE_KEY_));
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

    private function serviceKey(): array
    {
        $plain = GscSecret::decrypt((string) Configuration::get('GSC_SA_JSON'), _COOKIE_KEY_);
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
