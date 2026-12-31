<?php
/**
 * Search Console Sync – keeps Google Search Console informed: serves a sitemap with a reliable
 * lastmod and resubmits it whenever products, categories or pages change. It also audits the shop's SEO
 * (content, technical, structured data, Search Console data) with prioritised recommendations, adds missing structured data
 * monitors 404 errors with redirects, measures speed (PageSpeed), checks index status and emails a weekly report.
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
require_once __DIR__ . '/classes/Monitor404.php';
require_once __DIR__ . '/classes/RedirectSuggester.php';
require_once __DIR__ . '/classes/PsiClient.php';
require_once __DIR__ . '/classes/PsiRules.php';
require_once __DIR__ . '/classes/PsiView.php';
require_once __DIR__ . '/classes/IndexRules.php';
require_once __DIR__ . '/classes/DigestBuilder.php';
require_once __DIR__ . '/classes/DashboardView.php';
require_once __DIR__ . '/classes/Diagnostics.php';
require_once __DIR__ . '/classes/CategoryText.php';
require_once __DIR__ . '/classes/PageAliases.php';
require_once __DIR__ . '/classes/AltText.php';
require_once __DIR__ . '/classes/FixAdvisor.php';
require_once __DIR__ . '/classes/ActionPlan.php';
require_once __DIR__ . '/classes/FixEditor.php';
require_once __DIR__ . '/classes/SchemaView.php';
require_once __DIR__ . '/classes/GscSetup.php';
require_once __DIR__ . '/classes/SchemaAdvisor.php';
require_once __DIR__ . '/classes/SchemaCleaner.php';
require_once __DIR__ . '/classes/FindingState.php';
require_once __DIR__ . '/classes/AuditHistory.php';
require_once __DIR__ . '/classes/ClickAlert.php';
require_once __DIR__ . '/classes/PositionTracker.php';
require_once __DIR__ . '/classes/ChangeImpact.php';

class Gsc_Sync extends Module
{
    const HOOKS = [
        'actionObjectProductAddAfter', 'actionObjectProductUpdateAfter', 'actionObjectProductDeleteAfter', 'actionObjectProductDeleteBefore',
        'actionObjectCategoryAddAfter', 'actionObjectCategoryUpdateAfter',
        'actionObjectCmsAddAfter', 'actionObjectCmsUpdateAfter',
    ];
    const CONFIG = ['GSC_SITE_URL', 'GSC_SITEMAP_URL', 'GSC_SA_JSON', 'GSC_MIN_INTERVAL', 'GSC_LAST_SITEMAP', 'GSC_SD_AUTO', 'GSC_SCAN', 'GSC_PSI_KEY', 'GSC_CRON_TOKEN', 'GSC_REPORT_EMAIL', 'GSC_LAST_CRON', 'GSC_SD_TYPES', 'GSC_ORG', 'GSC_CONN_OK', 'GSC_SD_REPLACE', 'GSC_STATES', 'GSC_HISTORY', 'GSC_ALERT_DROP', 'GSC_ALERT', 'GSC_POS', 'GSC_IMPACT', 'GSC_AUTO_REDIR'];

    public function __construct()
    {
        $this->name = 'gsc_sync';
        $this->tab = 'seo';
        $this->version = '1.14.3';
        $this->author = 'Dynamic';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.8', 'max' => '9.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'SEOrganic';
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
            && Configuration::updateValue('GSC_SD_AUTO', 1)
            && Configuration::updateValue('GSC_CRON_TOKEN', bin2hex(random_bytes(16)));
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
        $this->ensureTables();
        $notice = '';
        $tab = 'summary';
        if (Tools::isSubmit('save_gsc')) {
            $notice = $this->saveSettings();
            $tab = 'settings';
        } elseif (Tools::isSubmit('send_now')) {
            $notice = $this->sendNow();
            $tab = 'settings';
        } elseif (Tools::isSubmit('test_gsc')) {
            $notice = $this->testConnection();
            $tab = 'settings';
        } elseif (Tools::isSubmit('run_audit')) {
            $notice = $this->runAudit();
            $tab = Tools::getValue('gsd_back') === 'gsc' ? 'gsc' : 'audit';
        } elseif (Tools::isSubmit('r404_auto_save')) {
            Configuration::updateValue('GSC_AUTO_REDIR', Tools::getValue('r404_auto') ? 1 : 0);
            $notice = '<div class="alert alert-success">Guardado.</div>';
            $tab = '404';
        } elseif (Tools::isSubmit('r404_action')) {
            $notice = $this->handle404Action();
            $tab = Tools::getValue('gsd_back') === 'audit' ? 'audit' : '404';
        } elseif (Tools::isSubmit('save_psi_key')) {
            $notice = $this->savePsiKey();
            $tab = 'speed';
        } elseif (Tools::isSubmit('psi_run')) {
            $notice = $this->runPsi();
            $tab = 'speed';
        } elseif (Tools::isSubmit('idx_run')) {
            $notice = $this->runIndexCheck();
            $tab = 'gsc';
        } elseif (Tools::isSubmit('digest_save')) {
            $notice = $this->saveDigest();
            $tab = 'digest';
        } elseif (Tools::isSubmit('digest_send')) {
            $notice = $this->sendDigestNow();
            $tab = 'digest';
        } elseif (Tools::isSubmit('sd_types_save')) {
            $notice = $this->saveSdTypes();
            $tab = 'schema';
        } elseif (Tools::isSubmit('sd_org_save')) {
            $notice = $this->saveOrg();
            $tab = 'schema';
        } elseif (Tools::isSubmit('fix_save')) {
            $notice = $this->saveFix();
            $tab = Tools::getValue('gsd_back') === 'gsc' ? 'gsc' : 'audit';
        } elseif (Tools::isSubmit('alt_fill')) {
            $notice = $this->fillAlt();
            $tab = 'audit';
        } elseif (Tools::isSubmit('text_save')) {
            $notice = $this->saveCategoryText();
            $tab = 'audit';
        } elseif (Tools::isSubmit('impact_run')) {
            $notice = $this->measureImpact();
            $tab = 'audit';
        } elseif (Tools::isSubmit('finding_state')) {
            $this->saveFindingState((string) Tools::getValue('finding_code'), (string) Tools::getValue('finding_state'));
            $tab = 'audit';
        } elseif (Tools::isSubmit('fix_undo')) {
            $notice = $this->undoFix();
            $tab = 'audit';
        }
        $this->refresh404Finding();
        $baseUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        return $notice . $this->dashboard($baseUrl, $tab);
    }

    /** Which kinds of markup the module may add (all on by default). */
    private function sdTypes(): array
    {
        $saved = json_decode((string) Configuration::get('GSC_SD_TYPES'), true);
        $out = [];
        foreach (array_keys(SchemaView::TYPES) as $k) {
            $out[$k] = is_array($saved) ? !empty($saved[$k]) : true;
        }
        return $out;
    }

    private function orgData(): array
    {
        $d = json_decode((string) Configuration::get('GSC_ORG'), true);
        return is_array($d) ? $d : [];
    }

    private function saveSdTypes(): string
    {
        $chosen = (array) Tools::getValue('sd_type');
        $saved = [];
        foreach (array_keys(SchemaView::TYPES) as $k) {
            $saved[$k] = in_array($k, $chosen, true) ? 1 : 0;
        }
        Configuration::updateValue('GSC_SD_TYPES', json_encode($saved));
        Configuration::updateValue('GSC_SD_REPLACE', Tools::getValue('sd_replace') ? 1 : 0);
        return '<div class="alert alert-success">Guardado. Los cambios se ven en la tienda en cuanto se actualice su caché.</div>';
    }

    private function saveOrg(): string
    {
        $logo = trim((string) Tools::getValue('org_logo'));
        $email = trim((string) Tools::getValue('org_email'));
        $phone = trim((string) Tools::getValue('org_phone'));
        if ($logo !== '' && !preg_match('~^https?://\S+$~i', $logo)) {
            return '<div class="alert alert-danger">El logotipo debe ser una dirección que empiece por http:// o https://.</div>';
        }
        if ($email !== '' && !Validate::isEmail($email)) {
            return '<div class="alert alert-danger">El email no es válido.</div>';
        }
        if ($phone !== '' && !preg_match('/^[0-9+()\-.\s]{5,25}$/', $phone)) {
            return '<div class="alert alert-danger">El teléfono solo puede llevar números, espacios y + ( ) - .</div>';
        }
        $same = [];
        foreach (preg_split('/\R/', (string) Tools::getValue('org_sameas')) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match('~^https?://\S+$~i', $line)) {
                return '<div class="alert alert-danger">«' . $this->h($line) . '» no es una dirección válida (debe empezar por http:// o https://).</div>';
            }
            $same[] = $line;
        }
        Configuration::updateValue('GSC_ORG', json_encode(['logo' => $logo, 'sameas' => array_slice(array_values(array_unique($same)), 0, 10), 'phone' => $phone, 'email' => $email]));
        return '<div class="alert alert-success">Datos de la empresa guardados.</div>';
    }

    private function schemaTab(string $action, ?array $report): string
    {
        $logo = Configuration::get('PS_LOGO') ? $this->context->link->getMediaLink(_PS_IMG_ . Configuration::get('PS_LOGO')) : '';
        $found = $this->pick($report, ['sd_'], true);
        $org = $this->orgData();
        $ctx = ['on' => $this->sdTypes(), 'auto' => (bool) Configuration::get('GSC_SD_AUTO'), 'replace' => (bool) Configuration::get('GSC_SD_REPLACE'), 'org' => $org];
        return SchemaView::pages($report['schema'] ?? null, $ctx)
            . SchemaView::settings($this->sdTypes(), $org, $action, ['auto' => (bool) Configuration::get('GSC_SD_AUTO')], ['logo' => (string) $logo], (bool) Configuration::get('GSC_SD_REPLACE'))
            . ($found ? '<h4 style="margin:18px 0 8px">Qué mejorar</h4>' . SeoReportView::findings($found, $action, 'schema') : ($report ? '<div class="alert alert-success">Los datos estructurados leídos no tienen problemas.</div>' : ''));
    }

    private function fixEditor(): FixEditor
    {
        return new FixEditor($this->context);
    }

    private function saveFix(): string
    {
        try {
            [$ok, $msg] = $this->fixEditor()->save((string) Tools::getValue('fix_type'), (int) Tools::getValue('fix_id'),
                (string) Tools::getValue('fix_title'), (string) Tools::getValue('fix_desc'), (string) Tools::getValue('fix_code'));
        } catch (Throwable $e) {
            [$ok, $msg] = [false, $e->getMessage()];
        }
        return '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . $this->h($msg) . '</div>';
    }

    private function saveCategoryText(): string
    {
        try {
            [$ok, $msg] = $this->fixEditor()->saveText((int) Tools::getValue('text_id'), (string) Tools::getValue('text_html'));
        } catch (Throwable $e) {
            [$ok, $msg] = [false, $e->getMessage()];
        }
        return '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . $this->h($msg) . '</div>';
    }

    /** Images of active products with no alternative text in the default language: id_image, id_product, position, name. */
    private function imagesWithoutAlt(int $limit): array
    {
        $p = _DB_PREFIX_;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        return Db::getInstance()->executeS("SELECT i.id_image, i.id_product, i.position, pl.name FROM {$p}image i
            JOIN {$p}product_shop ps ON ps.id_product = i.id_product AND ps.id_shop = $shop AND ps.active = 1
            JOIN {$p}product_lang pl ON pl.id_product = i.id_product AND pl.id_lang = $lang AND pl.id_shop = $shop
            LEFT JOIN {$p}image_lang il ON il.id_image = i.id_image AND il.id_lang = $lang
            WHERE il.legend IS NULL OR il.legend = '' ORDER BY i.id_image LIMIT " . (int) $limit) ?: [];
    }

    /** Fills only the empty alternative texts with the product name; the ids are stored so the batch can be undone. */
    private function fillAlt(): string
    {
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $ids = [];
        foreach ($this->imagesWithoutAlt(3000) as $r) {
            $legend = AltText::legend((string) $r['name'], (int) $r['position']);
            if ($legend === '') {
                continue;
            }
            Db::getInstance()->execute('INSERT INTO `' . _DB_PREFIX_ . 'image_lang` (id_image, id_lang, legend) VALUES (' . (int) $r['id_image'] . ', ' . $lang . ", '" . pSQL($legend) . "')
                ON DUPLICATE KEY UPDATE legend = IF(legend IS NULL OR legend = '', VALUES(legend), legend)");
            $ids[] = (int) $r['id_image'];
        }
        if (!$ids) {
            return '<div class="alert alert-info">No había imágenes sin texto alternativo.</div>';
        }
        Db::getInstance()->insert('gsc_sync_fix', ['type' => 'image', 'id_object' => 0, 'id_lang' => $lang, 'field' => 'alt', 'old_value' => '', 'new_value' => pSQL(implode(',', $ids)),
            'code' => 'images_no_alt', 'undone' => 0, 'date_add' => date('Y-m-d H:i:s')]);
        return '<div class="alert alert-success">Rellenados ' . count($ids) . ' textos alternativos. Se puede deshacer en «Cambios aplicados». Vuelve a analizar para actualizar la lista.</div>';
    }

    /** Clears the alternative texts of a batch, only where they still are what the module wrote. */
    private function undoAlt(array $row): string
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $row['new_value'])));
        $lang = (int) $row['id_lang'];
        $p = _DB_PREFIX_;
        $cleared = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Db::getInstance()->executeS("SELECT i.id_image, i.position, pl.name, il.legend FROM {$p}image i
                JOIN {$p}product_lang pl ON pl.id_product = i.id_product AND pl.id_lang = $lang
                JOIN {$p}image_lang il ON il.id_image = i.id_image AND il.id_lang = $lang WHERE i.id_image IN (" . implode(',', $chunk) . ')') ?: [] as $r) {
                if ((string) $r['legend'] === AltText::legend((string) $r['name'], (int) $r['position'])) {
                    Db::getInstance()->execute("UPDATE {$p}image_lang SET legend = '' WHERE id_image = " . (int) $r['id_image'] . ' AND id_lang = ' . $lang);
                    $cleared++;
                }
            }
        }
        Db::getInstance()->execute('UPDATE `' . $p . 'gsc_sync_fix` SET undone = 1 WHERE id_fix = ' . (int) $row['id_fix']);
        return '<div class="alert alert-success">Deshecho: ' . $cleared . ' textos alternativos vaciados (los que cambiaste después a mano se respetan).</div>';
    }

    private function altPanel(array $findings): string
    {
        foreach ($findings as $f) {
            if ($f['code'] === 'images_no_alt') {
                $sample = array_slice($this->imagesWithoutAlt(3), 0, 3);
                $ex = '';
                foreach ($sample as $r) {
                    $ex .= '<li><code>' . $this->h(AltText::legend((string) $r['name'], (int) $r['position'])) . '</code></li>';
                }
                return '<div class="panel"><h3>Texto alternativo de las imágenes</h3><p>' . (int) $f['count'] . ' imágenes de productos activos no tienen texto alternativo. SEOrganic puede rellenarlas con el nombre del producto '
                    . '(y «vista 2», «vista 3»… en las siguientes fotos). Nunca pisa un texto que ya exista.</p>'
                    . ($ex !== '' ? '<p class="text-muted" style="margin-bottom:4px">Ejemplos de lo que pondría:</p><ul>' . $ex . '</ul>' : '')
                    . '<form method="post" action="' . $this->h($this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name])) . '" style="margin:0"><input type="hidden" name="alt_fill" value="1">'
                    . '<button class="btn btn-primary" type="submit" onclick="return confirm(\'Se rellenarán hasta 3000 textos alternativos vacíos. ¿Continuar?\')">Rellenar los textos alternativos</button> '
                    . '<span class="text-muted" style="font-size:12px">Hasta 3000 por pulsación.</span></form></div>';
            }
        }
        return '';
    }

    private function undoFix(): string
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'gsc_sync_fix` WHERE id_fix = ' . (int) Tools::getValue('fix_undo'));
        if ($row && $row['type'] === 'image' && !(int) $row['undone']) {
            return $this->undoAlt($row);
        }
        try {
            [$ok, $msg] = $this->fixEditor()->undo((int) Tools::getValue('fix_undo'));
        } catch (Throwable $e) {
            [$ok, $msg] = [false, $e->getMessage()];
        }
        return '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . $this->h($msg) . '</div>';
    }

    /** Last changes made from the audit, each with an undo button. */
    private function historyPanel(string $action): string
    {
        $rows = $this->fixEditor()->history(15);
        if (!$rows) {
            return '';
        }
        $names = ['product' => 'Producto', 'category' => 'Categoría', 'cms' => 'Página'];
        $short = function (string $s) { return $this->h(mb_strlen($s) > 70 ? mb_substr($s, 0, 70) . '…' : $s); };
        $impact = json_decode((string) Configuration::get('GSC_IMPACT'), true) ?: [];
        $verdictChip = ['better' => ['Mejora', '#dcfce7', '#15803d'], 'worse' => ['Empeora', '#fee2e2', '#b91c1c'], 'same' => ['Sin cambio', '#f3f4f6', '#4b5563'], 'little' => ['Pocos datos', '#fef3c7', '#b45309']];
        $html = '<div class="panel"><h3>Cambios aplicados desde el análisis</h3>'
            . ($this->isConfigured() ? '<form method="post" action="' . $this->h($action) . '" style="margin:0 0 10px"><button class="btn btn-default btn-sm" name="impact_run" value="1">Medir el resultado de los cambios</button> '
                . '<span class="text-muted" style="font-size:12px">Compara los clics de cada página antes y después del cambio (hace falta que hayan pasado al menos 2 semanas).</span></form>' : '')
            . '<table class="table"><thead><tr><th>Fecha</th><th>Página</th><th>Campo</th><th>Antes</th><th>Ahora</th><th>Resultado en Google</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            if ($r['type'] === 'image') {
                $html .= '<tr><td>' . $this->h((string) $r['date_add']) . '</td><td>Imágenes</td><td>Texto alternativo</td><td>–</td><td>' . count(array_filter(explode(',', (string) $r['new_value']))) . ' imágenes rellenadas</td><td></td><td>'
                    . ((int) $r['undone'] ? '<span class="text-muted">Deshecho</span>' : '<form method="post" action="' . $this->h($action) . '" style="margin:0"><button class="btn btn-default btn-sm" name="fix_undo" value="' . (int) $r['id_fix'] . '">Deshacer</button></form>') . '</td></tr>';
                continue;
            }
            $html .= '<tr><td>' . $this->h((string) $r['date_add']) . '</td><td>' . ($names[$r['type']] ?? '') . ' #' . (int) $r['id_object'] . '</td>'
                . '<td>' . ($r['field'] === 'meta_title' ? 'Título SEO' : ($r['field'] === 'description' ? 'Texto de la categoría' : 'Meta descripción')) . '</td><td>' . $short(trim(strip_tags((string) $r['old_value']))) . '</td><td>' . $short(trim(strip_tags((string) $r['new_value']))) . '</td><td>'
                . (isset($impact[$r['id_fix']]) ? '<span class="gsd-chip" style="background:' . $verdictChip[$impact[$r['id_fix']]['v']][1] . ';color:' . $verdictChip[$impact[$r['id_fix']]['v']][2] . '">' . $verdictChip[$impact[$r['id_fix']]['v']][0] . '</span> <span class="text-muted" style="font-size:11px">' . $this->h((string) $impact[$r['id_fix']]['text']) . '</span>' : '<span class="text-muted">–</span>')
                . '</td><td>'
                . ((int) $r['undone'] ? '<span class="text-muted">Deshecho</span>'
                    : '<form method="post" action="' . $this->h($action) . '" style="margin:0"><button class="btn btn-default btn-sm" name="fix_undo" value="' . (int) $r['id_fix'] . '">Deshacer</button></form>')
                . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** Findings whose code starts with one of the prefixes ($in = true) or with none of them ($in = false). */
    private function pick(?array $report, array $prefixes, bool $in): array
    {
        $out = [];
        foreach ($report['findings'] ?? [] as $f) {
            $match = false;
            foreach ($prefixes as $p) {
                $match = $match || strpos($f['code'], $p) === 0;
            }
            if ($match === $in) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /** Header, blocks and horizontal tabs. */
    private function dashboard(string $action, string $active): string
    {
        $report = $this->lastReport();
        if ($report && !empty($report['findings'])) { // edit links and drafts of title/description, only for display
            try {
                $report['findings'] = $this->fixEditor()->annotate($report['findings'], (string) $report['generated']);
            } catch (Throwable $e) {
                // the report is still shown without the edit buttons
            }
        }
        $psi = $this->loadBlob(3);
        $idxBlob = $this->loadBlob(4);
        $pending = 0;
        $redirects = 0;
        try {
            $pending = count(Monitor404::pending(500));
            $redirects = count(Monitor404::redirects());
        } catch (Throwable $e) {
            // table not created yet: the 404 tab explains it
        }
        $auditFindings = $this->pick($report, ['gsc_', 'psi_', 'idx_', 'sd_'], false);
        $checks = Diagnostics::run($this->diagnosticFacts($report));
        $net = ['pending404' => $pending, 'redirects' => $redirects, 'idx' => $idxBlob['results'] ?? null];

        $headerForm = '<form method="post" action="' . $this->h($action) . '" style="margin:0"><input type="hidden" name="sd_auto" value="' . (Configuration::get('GSC_SD_AUTO') ? 1 : 0) . '">'
            . '<button class="btn btn-primary" name="run_audit" value="1">Analizar ahora</button></form>';
        $tabs = [
            'summary' => ['Resumen', $this->alertBanner() . $this->staleBanner($report) . DashboardView::overview($this->withoutClosed($report), $psi, $net), null],
            'audit' => ['Auditoría', $this->alertBanner() . $this->staleBanner($report) . $this->auditPanel($action, $report, $auditFindings) . $this->historyPanel($action), $report ? count(FindingState::split($auditFindings, $this->states(), (int) strtotime((string) $report['generated']))['open']) : null],
            'gsc' => ['Search Console', $this->gscTab($action, $report), null],
            'schema' => ['Datos estructurados', $this->schemaTab($action, $report), count($this->pick($report, ['sd_'], true)) ?: null],
            'speed' => ['Velocidad', $this->speedPanel($action) . SeoReportView::findings($this->pick($report, ['psi_'], true)), null],
            '404' => ['Errores 404', $this->panel404($action), $pending ?: null],
            'digest' => ['Informe semanal', $this->digestPanel($action), null],
            'diag' => ['Diagnóstico', Diagnostics::render($checks), Diagnostics::problems($checks) ?: null],
            'settings' => ['Ajustes', $this->connectionWizard() . $this->settingsForm($action) . $this->logTable(), $this->connected() ? null : '!'],
        ];
        return DashboardView::layout('SEOrganic', $this->shopHost(), $report ? 'Último análisis: ' . $report['generated'] : 'Sin análisis todavía',
            $headerForm, $tabs, $active);
    }

    /** Creates any missing table of the module. Only CREATE TABLE IF NOT EXISTS: safe if the upgrade script did not run. */
    private function ensureTables(): void
    {
        try {
            foreach (['gsc_sync_log', 'gsc_sync_report', 'gsc_sync_404', 'gsc_sync_fix'] as $t) {
                Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . $t . '` LIMIT 1');
            }
        } catch (Throwable $e) {
            try {
                $this->runSql(__DIR__ . '/sql/install.php');
            } catch (Throwable $e2) {
                // the Diagnostics tab reports what is still missing
            }
        }
    }

    /** Facts about the server and the shop for the Diagnostics tab. */
    private function diagnosticFacts(?array $report): array
    {
        $db = Db::getInstance();
        $missing = [];
        foreach (['gsc_sync_log', 'gsc_sync_report', 'gsc_sync_404', 'gsc_sync_fix'] as $t) {
            try {
                $db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . $t . '` LIMIT 1');
            } catch (Throwable $e) {
                $missing[] = $t;
            }
        }
        $secret = '';
        try {
            $secret = (string) Configuration::get('GSC_SA_JSON');
        } catch (Throwable $e) {
            $secret = '';
        }
        $keyState = $secret === '' ? 'none' : ($this->serviceKey() ? 'ok' : 'unreadable');
        $lastSend = null;
        try {
            $lastSend = $db->getRow('SELECT ok, message, date_add FROM `' . _DB_PREFIX_ . "gsc_sync_log` WHERE type = 'sitemap' ORDER BY id_log DESC");
        } catch (Throwable $e) {
            $lastSend = null;
        }
        return [
            'php' => PHP_VERSION, 'now' => time(),
            'ext' => ['curl' => function_exists('curl_init'), 'openssl' => function_exists('openssl_sign'), 'mbstring' => function_exists('mb_strlen'), 'json' => function_exists('json_encode')],
            'shop_online' => (bool) Configuration::get('PS_SHOP_ENABLE'), 'ssl' => (bool) Configuration::get('PS_SSL_ENABLED'),
            'rewriting' => (bool) Configuration::get('PS_REWRITING_SETTINGS'),
            'configured' => (bool) $this->isConfigured(), 'key_state' => $keyState, 'site_url' => (string) Configuration::get('GSC_SITE_URL'),
            'last_send_ok' => $lastSend ? (bool) $lastSend['ok'] : null, 'last_send_date' => $lastSend['date_add'] ?? '', 'last_send_message' => $lastSend['message'] ?? '',
            'last_audit' => $report['generated'] ?? '', 'digest_email' => (string) Configuration::get('GSC_REPORT_EMAIL') !== '',
            'mail_disabled' => (int) Configuration::get('PS_MAIL_METHOD') === 3, 'last_cron' => (int) Configuration::get('GSC_LAST_CRON'),
            'tables_missing' => $missing, 'multishop' => class_exists('Shop') && method_exists('Shop', 'isFeatureActive') && Shop::isFeatureActive(),
        ];
    }

    private function gscTab(string $action, ?array $report): string
    {
        $connected = $this->isConfigured();
        $form = '<form method="post" action="' . $this->h($action) . '" class="form-inline" style="margin-bottom:14px">'
            . '<input type="hidden" name="sd_auto" value="' . (Configuration::get('GSC_SD_AUTO') ? 1 : 0) . '"><input type="hidden" name="gsd_back" value="gsc">'
            . '<button class="btn btn-primary" name="run_audit" value="1">Actualizar datos</button> '
            . '<button class="btn btn-default" name="idx_run" value="1" title="Pregunta a Google si sus páginas clave están indexadas">Comprobar indexación</button> '
            . '<span class="text-muted" style="font-size:12px">' . ($connected ? 'Conectado a ' . $this->h((string) Configuration::get('GSC_SITE_URL')) : 'Sin conexión: configúrala en «Ajustes».') . '</span></form>';
        $findings = $this->pick($report, ['gsc_', 'idx_'], true);
        return $form . $this->staleBanner($report) . $this->positionsPanel() . SeoReportView::renderGsc($report['gsc'] ?? null, (string) ($report['gsc_error'] ?? ''))
            . ($findings ? '<h4 style="margin:18px 0 8px">Recomendaciones de contenido e indexación</h4>' . SeoReportView::findings($findings, $action, 'gsc')
                : ($report && $connected ? '<div class="alert alert-success">Sin recomendaciones nuevas con los datos actuales.</div>' : ''));
    }

    /** Position of the queries that bring most clicks, compared with the previous audit. */
    private function positionsPanel(): string
    {
        $rows = PositionTracker::compare(PositionTracker::parse((string) Configuration::get('GSC_POS')));
        if (!$rows) {
            return '';
        }
        $icon = ['up' => '<b style="color:#16a34a">▲ sube</b>', 'down' => '<b style="color:#dc2626">▼ baja</b>', 'same' => '<span class="text-muted">= igual</span>', 'new' => '<span class="gsd-chip" style="background:#dbeafe;color:#1d4ed8">nueva</span>'];
        $html = '<div class="panel"><h3>Posiciones de tus búsquedas principales</h3><p class="text-muted" style="font-size:12px">Posición media en Google (1 = primer resultado) comparada con el análisis anterior. Se guarda una foto en cada análisis.</p>'
            . '<table class="table gsd-hist"><thead><tr><th>Búsqueda</th><th>Posición</th><th>Antes</th><th></th><th>Clics</th></tr></thead><tbody>';
        foreach (array_slice($rows, 0, 15) as $r) {
            $html .= '<tr><td>' . $this->h($r['query']) . '</td><td><b>' . number_format($r['pos'], 1, ',', '') . '</b></td><td>' . ($r['prev'] === null ? '–' : number_format($r['prev'], 1, ',', ''))
                . '</td><td>' . $icon[$r['state']] . ($r['state'] === 'up' || $r['state'] === 'down' ? ' ' . number_format(abs($r['change']), 1, ',', '') : '') . '</td><td>' . (int) $r['clicks'] . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private function saveSettings(): string
    {
        $json = trim((string) Tools::getValue('sa_json'));
        [$site, $siteError] = GscSetup::normalizeProperty((string) Tools::getValue('site_url'));
        $sitemap = trim((string) Tools::getValue('sitemap_url'));
        $keyCheck = $json !== '' ? GscSetup::validateKey($json) : null;
        $error = $keyCheck && !$keyCheck['ok'] ? $keyCheck['error'] : ($siteError !== '' ? $siteError : GscSetup::checkSitemap($sitemap, $site));
        if ($error !== '') {
            return '<div class="alert alert-danger">' . $this->h($error) . ' No se ha guardado nada.</div>';
        }
        if ($json !== '') {
            Configuration::updateValue('GSC_SA_JSON', GscSecret::encrypt($json, $this->secretKey()));
        }
        Configuration::updateValue('GSC_CONN_OK', 0); // the connection has to be tested again with the new data
        Configuration::updateValue('GSC_SITE_URL', $site);
        Configuration::updateValue('GSC_SITEMAP_URL', $sitemap);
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
        Configuration::updateValue('GSC_CONN_OK', time());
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
            $this->performAudit();
            return '<div class="alert alert-success">Análisis completado.</div>';
        } catch (Throwable $e) {
            return '<div class="alert alert-danger">No se pudo completar el análisis: ' . $this->h($e->getMessage()) . '</div>';
        }
    }

    /** Runs the audit (with Search Console data if connected) and stores it as the last report. */
    private function performAudit(): array
    {
        $insights = $this->isConfigured() ? new GscInsights($this->client(), (string) Configuration::get('GSC_SITE_URL')) : null;
        $report = (new SeoAuditor($this->context, null, $insights))->run();
        $report['module'] = $this->version;
        $this->saveBlob(1, $report);
        try {
            $this->recordProgress($report);
        } catch (Throwable $e) {
            error_log('SEOrganic history: ' . $e->getMessage()); // the audit itself is already saved
        }
        return $report;
    }

    /** The report without the problems the user marked as arreglados or ignored: the summary and «Qué hacer primero» only show what is left. */
    private function withoutClosed(?array $report): ?array
    {
        if ($report && !empty($report['findings'])) {
            $report['findings'] = FindingState::split($report['findings'], $this->states(), (int) strtotime((string) $report['generated']))['open'];
        }
        return $report;
    }

    /** Search Console totals of one page between two dates. */
    private function pageTotals(string $site, string $url, string $from, string $to): array
    {
        $r = $this->client()->searchAnalytics($site, ['startDate' => $from, 'endDate' => $to,
            'dimensionFilterGroups' => [['filters' => [['dimension' => 'page', 'operator' => 'equals', 'expression' => $url]]]]])[0] ?? null;
        return $r ? ['clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'position' => (float) $r['position']] : ['clicks' => 0, 'impressions' => 0, 'position' => 0.0];
    }

    private function objectUrl(string $type, int $id): string
    {
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $link = $this->context->link;
        if ($type === 'product') {
            return (string) $link->getProductLink($id, null, null, null, $lang);
        }
        return (string) ($type === 'category' ? $link->getCategoryLink($id, null, $lang) : $link->getCMSLink($id, null, null, $lang));
    }

    /** Compares, for each applied change, the clicks of its page before and after (max 10 pages per click, to keep within Google's quota). */
    private function measureImpact(): string
    {
        if (!$this->isConfigured()) {
            return '<div class="alert alert-warning">Conecta Search Console primero (pestaña Ajustes).</div>';
        }
        $site = (string) Configuration::get('GSC_SITE_URL');
        $store = json_decode((string) Configuration::get('GSC_IMPACT'), true) ?: [];
        $done = $waiting = 0;
        try {
            foreach ($this->fixEditor()->history(30) as $r) {
                $id = (int) $r['id_fix'];
                if ((int) $r['undone'] || (isset($store[$id]) && ($store[$id]['len'] ?? 0) >= ChangeImpact::MAX_WINDOW)) {
                    continue;
                }
                $w = ChangeImpact::windows((int) strtotime((string) $r['date_add']), time());
                if (!$w) {
                    $waiting++;
                    continue;
                }
                if ($done >= 10) {
                    break;
                }
                $url = $this->objectUrl((string) $r['type'], (int) $r['id_object']);
                if ($url === '') {
                    continue;
                }
                [$v, $text] = ChangeImpact::verdict($this->pageTotals($site, $url, $w[0], $w[1]), $this->pageTotals($site, $url, $w[2], $w[3]));
                $store[$id] = ['v' => $v, 'text' => $text, 'len' => $w[4]];
                $done++;
            }
        } catch (Throwable $e) {
            Configuration::updateValue('GSC_IMPACT', json_encode($store, JSON_UNESCAPED_UNICODE));
            return '<div class="alert alert-danger">Google no respondió: ' . $this->h($e->getMessage()) . '</div>';
        }
        Configuration::updateValue('GSC_IMPACT', json_encode($store, JSON_UNESCAPED_UNICODE));
        return '<div class="alert alert-info">Medidos ' . $done . ' cambio(s).' . ($waiting ? ' ' . $waiting . ' son demasiado recientes (hacen falta 14 días).' : '') . '</div>';
    }

    private function states(): array
    {
        return FindingState::parse((string) Configuration::get('GSC_STATES'));
    }

    private function saveFindingState(string $code, string $status): void
    {
        Configuration::updateValue('GSC_STATES', json_encode(FindingState::set($this->states(), $code, $status, time())));
    }

    /** After every audit: clears the «resolved» marks that really got solved and stores the score for the history. */
    private function recordProgress(array $report): void
    {
        $time = (int) strtotime((string) $report['generated']);
        [$states, $solved] = FindingState::reconcile($this->states(), $report['findings'], $time);
        Configuration::updateValue('GSC_STATES', json_encode($states));
        $hist = AuditHistory::append(AuditHistory::parse((string) Configuration::get('GSC_HISTORY')), AuditHistory::entry($report, $solved));
        Configuration::updateValue('GSC_HISTORY', json_encode($hist));
        if (!empty($report['gsc']['tracked'])) {
            Configuration::updateValue('GSC_POS', json_encode(PositionTracker::append(PositionTracker::parse((string) Configuration::get('GSC_POS')), $report['gsc']['tracked'], $time), JSON_UNESCAPED_UNICODE));
        }
        $alert = ClickAlert::check($hist, ClickAlert::threshold(Configuration::get('GSC_ALERT_DROP')));
        Configuration::updateValue('GSC_ALERT', $alert ? json_encode(['t' => time(), 'msg' => $alert[0]], JSON_UNESCAPED_UNICODE) : '');
    }

    /** Warns when the stored analysis was made by an older version of the module: it lacks the newer buttons and recommendations until it is run again. */
    private function staleBanner(?array $report): string
    {
        if (!$report || ($report['module'] ?? '') === $this->version) {
            return '';
        }
        return '<div class="alert alert-warning" style="margin-bottom:14px"><b>Este análisis es de una versión anterior del módulo</b> (' . $this->h((string) ($report['module'] ?? 'antigua')) . '). '
            . 'Para ver los botones de editar, las propuestas de texto y las recomendaciones nuevas, vuelve a analizar: '
            . '<form method="post" action="' . $this->h($this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name])) . '" style="display:inline"><input type="hidden" name="sd_auto" value="' . (Configuration::get('GSC_SD_AUTO') ? 1 : 0) . '">'
            . '<button class="btn btn-primary btn-sm" name="run_audit" value="1">Analizar ahora</button></form></div>';
    }

    /** Red notice shown on top of the summary and the audit while the last audit detected a sharp drop of clicks. */
    private function alertBanner(): string
    {
        $a = json_decode((string) Configuration::get('GSC_ALERT'), true);
        return is_array($a) && !empty($a['msg'])
            ? '<div class="alert alert-danger" style="margin-bottom:14px"><b>⚠ Alerta de tráfico</b> · ' . $this->h(date('d/m/Y', (int) $a['t'])) . '<br>' . $this->h((string) $a['msg']) . '</div>' : '';
    }

    /** Evolution of the score and clicks over the last audits. */
    private function progressPanel(): string
    {
        $hist = AuditHistory::parse((string) Configuration::get('GSC_HISTORY'));
        if (!$hist) {
            return '';
        }
        $rows = '';
        foreach (array_reverse(array_slice($hist, -8)) as $e) {
            $rows .= '<tr><td>' . date('d/m/Y H:i', $e['t']) . '</td><td><b>' . (int) $e['score'] . '</b></td><td style="color:#dc2626">' . (int) $e['high'] . '</td><td style="color:#d97706">' . (int) $e['medium'] . '</td><td>' . (int) $e['low'] . '</td>'
                . '<td>' . ($e['clicks'] === null ? '–' : (int) $e['clicks']) . '</td><td>' . (empty($e['solved']) ? '–' : (int) $e['solved']) . '</td></tr>';
        }
        return '<div class="panel"><h3>Evolución</h3><p>' . $this->h(AuditHistory::summary($hist)) . '</p><table class="table gsd-hist"><thead><tr><th>Análisis</th><th>Puntuación</th><th>Alta</th><th>Media</th><th>Baja</th><th>Clics 28 días</th><th>Resueltos</th></tr></thead><tbody>'
            . $rows . '</tbody></table></div>';
    }

    /** The stored analysis is a snapshot: keep its 404 list in step with the monitor so solved URLs disappear at once. */
    private function refresh404Finding(): void
    {
        try {
            $report = $this->loadBlob(1);
            if (!$report || !isset($report['findings']) || !is_array($report['findings'])) {
                return;
            }
            $fresh = Rules404::finding(Monitor404::pending(50), $this->context->link->getBaseLink());
            $out = [];
            $changed = false;
            foreach ($report['findings'] as $f) {
                if (($f['code'] ?? '') === '404_pending') {
                    $changed = true;
                    if ($fresh) {
                        $fresh['reopened'] = $f['reopened'] ?? null;
                        $out[] = $fresh;
                        $fresh = null;
                    }
                    continue;
                }
                $out[] = $f;
            }
            if ($fresh) {
                $out[] = $fresh;
                $changed = true;
            }
            if ($changed) {
                $report['findings'] = $out;
                $this->saveBlob(1, $report);
            }
        } catch (Throwable $e) {
            error_log('SEOrganic refresh 404: ' . $e->getMessage());
        }
    }

    private function saveBlob(int $id, array $data): void
    {
        Db::getInstance()->execute('REPLACE INTO `' . _DB_PREFIX_ . 'gsc_sync_report` (id_report, data) VALUES (' . $id . ", '"
            . pSQL(json_encode($data, JSON_UNESCAPED_UNICODE), true) . "')");
    }

    private function loadBlob(int $id): ?array
    {
        $raw = Db::getInstance()->getValue('SELECT data FROM `' . _DB_PREFIX_ . 'gsc_sync_report` WHERE id_report = ' . $id);
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    private function lastReport(): ?array
    {
        return $this->loadBlob(1);
    }

    private function auditPanel(string $action, ?array $report, array $findings): string
    {
        $head = '';
        if ($report) {
            $n = ['high' => 0, 'medium' => 0, 'low' => 0];
            $view = FindingState::split($findings, $this->states(), (int) strtotime((string) $report['generated']));
            $findings = $view['open'];
            foreach ($findings as $f) {
                $n[$f['severity']]++;
            }
            $head = '<p style="margin:14px 0 10px"><b style="color:#dc2626">' . $n['high'] . ' prioridad alta</b> · <b style="color:#d97706">' . $n['medium'] . ' media</b> · '
                . '<span style="color:#6b7280">' . $n['low'] . ' baja</span> · ' . (int) $report['pages_ok'] . ' páginas de muestra y ' . (int) $report['entities'] . ' fichas revisadas</p>';
        }
        return $this->altPanel($findings) . '<div class="panel"><h3>Auditoría SEO</h3>'
            . '<form method="post" action="' . $this->h($action) . '">'
            . '<div class="checkbox"><label><input type="checkbox" name="sd_auto" value="1"' . (Configuration::get('GSC_SD_AUTO') ? ' checked' : '') . '> '
            . 'Añadir automáticamente los datos estructurados y etiquetas Open Graph que falten '
            . '<span class="text-muted">(solo los que el análisis no encuentre ya en el tema, para no duplicarlos)</span></label></div>'
            . '<button class="btn btn-primary" type="submit" name="run_audit" value="1">Analizar ahora</button> '
            . '<span class="text-muted">Revisa el catálogo y abre unas pocas páginas de la tienda. Vuelve a analizar si cambias de tema.</span>'
            . '</form></div>'
            . ($report ? $head . ($findings ? SeoReportView::findings($findings, $action, 'audit', 'open') : '<div class="alert alert-success">No quedan problemas pendientes.</div>')
                . $this->stateLists($view, $action) . $this->progressPanel()
                : '<p class="text-muted">Todavía no hay ningún análisis. Pulsa «Analizar ahora».</p>');
    }

    private function stateLists(array $view, string $action): string
    {
        $out = '';
        foreach (['resolved' => 'Marcados como arreglados (se vuelven a comprobar en el próximo análisis)', 'ignored' => 'Ignorados'] as $k => $title) {
            if ($view[$k]) {
                $out .= '<details style="margin:14px 0"><summary style="cursor:pointer"><b>' . $title . '</b> · ' . count($view[$k]) . '</summary>'
                    . SeoReportView::findings($view[$k], $action, 'audit', $k) . '</details>';
            }
        }
        return $out;
    }

    // ---- Speed (PageSpeed Insights) ----------------------------------------

    private function psiKey(): string
    {
        try {
            return GscSecret::decrypt((string) Configuration::get('GSC_PSI_KEY'), $this->secretKey());
        } catch (RuntimeException $e) {
            return '';
        }
    }

    private function savePsiKey(): string
    {
        $key = trim((string) Tools::getValue('psi_key'));
        if ($key === '') {
            return '<div class="alert alert-info">No has escrito ninguna clave: se conserva la actual.</div>';
        }
        if (!preg_match('/^[A-Za-z0-9_\-]{20,100}$/', $key)) {
            return '<div class="alert alert-danger">La clave de API no tiene un formato válido. No se ha guardado.</div>';
        }
        Configuration::updateValue('GSC_PSI_KEY', GscSecret::encrypt($key, $this->secretKey()));
        return '<div class="alert alert-success">Clave de PageSpeed guardada.</div>';
    }

    /** Measures home, a product and a category on mobile. Google opens the public page, so the shop must be reachable. */
    private function runPsi(): string
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        $urls = array_intersect_key((new SeoAuditor($this->context))->sampleUrls(), ['home' => 1, 'product' => 1, 'category' => 1]);
        $client = new PsiClient($this->psiKey());
        $pages = [];
        foreach ($urls as $kind => $url) {
            try {
                $pages[$kind] = $client->run($url, 'mobile');
            } catch (Throwable $e) {
                $pages[$kind] = ['error' => $e->getMessage()];
            }
        }
        $this->saveBlob(3, ['measured' => date('Y-m-d H:i'), 'urls' => $urls, 'pages' => $pages]);
        $failed = count(array_filter($pages, function ($p) { return isset($p['error']); }));
        return $failed === count($pages)
            ? '<div class="alert alert-danger">No se pudo medir ninguna página: ' . $this->h((string) reset($pages)['error']) . '</div>'
            : '<div class="alert alert-success">Velocidad medida. Vuelve a pulsar «Analizar ahora» para incluirla en las recomendaciones.</div>';
    }

    private function speedPanel(string $action): string
    {
        $has = $this->psiKey() !== '';
        return '<div class="panel"><h3>Velocidad (Core Web Vitals)</h3>'
            . '<form method="post" action="' . $this->h($action) . '" class="form-inline" style="margin-bottom:12px">'
            . '<input class="form-control" type="password" autocomplete="off" name="psi_key" style="width:280px" placeholder="'
            . ($has ? 'Clave de API guardada (vacío = conservar)' : 'Clave de API de PageSpeed (opcional)') . '"> '
            . '<button class="btn btn-default" name="save_psi_key" value="1">Guardar clave</button> '
            . '<button class="btn btn-primary" name="psi_run" value="1">Medir velocidad ahora</button></form>'
            . '<p class="text-muted" style="font-size:12px">Funciona sin clave, pero Google limita mucho las peticiones; una clave gratuita (Google Cloud → API «PageSpeed Insights») evita los errores de cuota. '
            . 'Google abre las páginas desde internet: no funciona en tiendas en mantenimiento o con contraseña.</p>'
            . PsiView::render($this->loadBlob(3)) . '</div>';
    }

    // ---- Index status (URL Inspection) ---------------------------------------

    private function runIndexCheck(): string
    {
        if (!$this->isConfigured()) {
            return '<div class="alert alert-warning">Primero configura la conexión con Search Console (más abajo).</div>';
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        $urls = (new SeoAuditor($this->context))->sampleUrls();
        unset($urls['contact']);
        $labels = [];
        foreach ($urls as $kind => $url) {
            $labels[$url] = TechRules::KIND_NAMES[$kind] ?? $kind;
        }
        $db = Db::getInstance();
        $shop = (int) $this->context->shop->id;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        foreach ($db->executeS('SELECT id_product FROM `' . _DB_PREFIX_ . "product_shop` WHERE id_shop = $shop AND active = 1
            AND visibility IN ('both','catalog') ORDER BY date_upd DESC LIMIT 6") ?: [] as $r) {
            $u = $this->context->link->getProductLink((int) $r['id_product'], null, null, null, $lang, $shop);
            $labels[$u] = $labels[$u] ?? 'Producto reciente #' . (int) $r['id_product'];
        }
        $important = ['Inicio', 'Categoría', 'Producto'];
        $client = $this->client();
        $site = (string) Configuration::get('GSC_SITE_URL');
        $results = [];
        foreach ($labels as $url => $label) {
            try {
                $results[$label] = $client->inspectUrl($site, $url) + ['url' => $url, 'important' => in_array($label, $important, true)];
            } catch (Throwable $e) {
                $results[$label] = ['error' => $e->getMessage(), 'url' => $url];
                if (strpos($e->getMessage(), '403') !== false || strpos($e->getMessage(), '401') !== false) {
                    break; // permission problem: no point asking for the rest
                }
            }
        }
        $this->saveBlob(4, ['measured' => date('Y-m-d H:i'), 'results' => $results]);
        $errors = array_filter($results, function ($r) { return isset($r['error']); });
        if (count($errors) === count($results)) {
            return '<div class="alert alert-danger">No se pudo comprobar la indexación: ' . $this->h((string) reset($errors)['error']) . '</div>';
        }
        return '<div class="alert alert-success">Indexación comprobada (' . (count($results) - count($errors)) . ' páginas). Pulsa «Analizar ahora» para ver las recomendaciones.</div>';
    }

    // ---- Weekly report -------------------------------------------------------

    private function cronUrl(): string
    {
        if (!Configuration::get('GSC_CRON_TOKEN')) { // the upgrade script normally creates it
            Configuration::updateValue('GSC_CRON_TOKEN', bin2hex(random_bytes(16)));
        }
        return $this->context->link->getModuleLink($this->name, 'cron', ['token' => (string) Configuration::get('GSC_CRON_TOKEN')]);
    }

    private function saveDigest(): string
    {
        $email = trim((string) Tools::getValue('report_email'));
        if ($email !== '' && !Validate::isEmail($email)) {
            return '<div class="alert alert-danger">El email no es válido.</div>';
        }
        Configuration::updateValue('GSC_REPORT_EMAIL', $email);
        Configuration::updateValue('GSC_ALERT_DROP', ClickAlert::threshold(Tools::getValue('alert_drop')));
        return '<div class="alert alert-success">' . ($email === '' ? 'Sin destinatario: no se enviarán emails (el análisis automático sigue funcionando si tienes el cron).' : 'Guardado.') . '</div>';
    }

    private function sendDigestNow(): string
    {
        try {
            return '<div class="alert alert-info">' . $this->h($this->runScheduledReport()) . '</div>';
        } catch (Throwable $e) {
            return '<div class="alert alert-danger">' . $this->h($e->getMessage()) . '</div>';
        }
    }

    /**
     * Called by the hosting cron and by the «Enviar ahora» button. Always audits (so the history and the alert on drops of clicks work);
     * emails the weekly summary only if there is a recipient.
     */
    public function runScheduledReport(): string
    {
        $to = (string) Configuration::get('GSC_REPORT_EMAIL');
        $prev = $this->loadBlob(1);
        $report = $this->performAudit();
        $msg = 'Análisis hecho (puntuación ' . $report['score'] . '/100).';
        $alert = json_decode((string) Configuration::get('GSC_ALERT'), true);
        $alerted = is_array($alert) && (int) ($alert['t'] ?? 0) >= time() - 60;
        if ($to === '') {
            return $msg . ($alerted ? ' ¡Alerta de tráfico!' : '') . ' No se envía email: indica un destinatario en «Informe semanal».';
        }
        $shop = (string) Configuration::get('PS_SHOP_NAME');
        $where = 'Módulos → SEOrganic en el panel de administración';
        if ($alerted) {
            $this->sendMail('⚠ ' . $shop . ': bajada de clics en Google', '<p><b>' . $this->h((string) $alert['msg']) . '</b></p><p>' . $this->h($where) . '</p>', (string) $alert['msg'] . "\n" . $where, $to);
        }
        $d = DigestBuilder::build($report, $prev, $shop, $where);
        $this->sendMail($d['subject'], $d['html'], $d['text'], $to);
        return 'Informe enviado a ' . $to . ' (puntuación ' . $report['score'] . '/100)' . ($alerted ? ', con alerta de tráfico' : '') . '.';
    }

    private function sendMail(string $subject, string $html, string $text, string $to): void
    {
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $dir = __DIR__ . '/mails/';
        $iso = (string) Language::getIsoById($lang);
        if ($iso !== '' && !is_dir($dir . $iso)) { // PrestaShop wants a template per language: reuse the English one
            @mkdir($dir . $iso, 0755, true);
            foreach (['html', 'txt'] as $ext) {
                @copy($dir . 'en/gsc_digest.' . $ext, $dir . $iso . '/gsc_digest.' . $ext);
            }
        }
        $sent = Mail::Send($lang, 'gsc_digest', $subject, ['{report}' => $html, '{report_txt}' => $text], $to,
            null, null, null, null, null, $dir, false, (int) $this->context->shop->id);
        if (!$sent) {
            throw new RuntimeException('PrestaShop no pudo enviar el email: revisa la configuración de correo (Parámetros avanzados → E-mail).');
        }
    }

    private function cronStatus(): string
    {
        $last = (int) Configuration::get('GSC_LAST_CRON');
        if ($last <= 0) {
            return '<div class="alert alert-warning" style="margin-top:12px">El análisis automático todavía no se ha ejecutado nunca: programa la tarea (cron) de abajo en tu hosting.</div>';
        }
        $late = time() - $last > 9 * 86400;
        return '<div class="alert alert-' . ($late ? 'warning' : 'success') . '" style="margin-top:12px">Último análisis automático: ' . $this->h(date('d/m/Y H:i', $last))
            . ($late ? ' · hace más de 9 días: revisa que la tarea (cron) siga activa.' : '.') . '</div>';
    }

    private function digestPanel(string $action): string
    {
        $url = $this->cronUrl();
        return '<div class="panel"><h3>Informe semanal por email</h3>'
            . '<form method="post" action="' . $this->h($action) . '" class="form-inline">'
            . '<input class="form-control" style="width:280px" type="email" name="report_email" placeholder="tu@email.com" value="' . $this->h((string) Configuration::get('GSC_REPORT_EMAIL')) . '"> '
            . '<span style="margin:0 6px">Avisarme si los clics bajan más de</span><input class="form-control" style="width:70px" type="number" min="0" max="90" name="alert_drop" value="' . ClickAlert::threshold(Configuration::get('GSC_ALERT_DROP')) . '"> % '
            . '<button class="btn btn-default" name="digest_save" value="1">Guardar</button> '
            . '<button class="btn btn-default" name="digest_send" value="1">Enviar ahora</button></form>'
            . $this->cronStatus()
            . '<p class="text-muted" style="font-size:12px;margin-top:10px">Cada ejecución hace un análisis completo (queda en el historial) y, si hay destinatario, envía el resumen; si los clics de Google caen más del porcentaje indicado (0 = nunca) envía además un aviso. Resume la puntuación, los problemas nuevos y resueltos y los clics de Search Console. Para que se envíe solo, programa una tarea (cron) en tu hosting, '
            . 'por ejemplo cada lunes a las 8:00:</p>'
            . '<pre style="font-size:11px;white-space:pre-wrap">0 8 * * 1 curl -s "' . $this->h($url) . '" &gt; /dev/null</pre>'
            . '<p class="text-muted" style="font-size:12px">La dirección lleva un código secreto: no la compartas.</p></div>';
    }

    // ---- 404 monitor ---------------------------------------------------------

    private function shopHost(): string
    {
        return (string) parse_url($this->context->link->getBaseLink(), PHP_URL_HOST);
    }

    /** On a 404 page: apply the redirect chosen for this URL, or count the visit. */
    private function handle404(): void
    {
        if (http_response_code() !== 404 || Tools::getValue('gsc_scan') || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }
        $path = Rules404::normalizePath((string) ($_SERVER['REQUEST_URI'] ?? ''));
        if ($path === null || Rules404::isNoise($path)) {
            return;
        }
        $row = Monitor404::find($path);
        if ($row && (int) $row['code'] > 0) {
            Monitor404::served((int) $row['id_404']);
            if ((int) $row['code'] === 410) {
                header('HTTP/1.1 410 Gone'); // the page is rendered, but Google learns it is gone for good
                return;
            }
            $target = $this->absoluteUrl((string) $row['target']);
            if ($target !== '' && Rules404::normalizePath($target) !== $path) {
                header('Location: ' . $target, true, (int) $row['code']);
                exit;
            }
            return;
        }
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        Monitor404::log($path, $referer, $referer !== '' && Rules404::isExternalReferer($referer, $this->shopHost()));
    }

    private function absoluteUrl(string $target): string
    {
        if ($target === '' || $target[0] !== '/') {
            return $target;
        }
        return rtrim($this->context->link->getBaseLink(), '/') . $target;
    }

    private function handle404Action(): string
    {
        $id = (int) Tools::getValue('r404_id');
        $do = (string) Tools::getValue('r404_action');
        if ($do === 'ignore') {
            Monitor404::ignore($id);
            return '<div class="alert alert-success">URL ignorada.</div>';
        }
        if ($do === 'clear') {
            Monitor404::clearRedirect($id);
            return '<div class="alert alert-success">Redirección eliminada: la URL vuelve a la lista de pendientes.</div>';
        }
        if ($do === 'gone') {
            Monitor404::save($id, '', 410);
            return '<div class="alert alert-success">Marcada como eliminada (410).</div>';
        }
        if ($do === 'redirect') {
            $target = Rules404::validateTarget((string) Tools::getValue('r404_target'), $this->shopHost());
            if ($target === null) {
                return '<div class="alert alert-danger">Destino no válido. Usa una ruta de esta tienda (/categoria) o una URL de este mismo dominio.</div>';
            }
            $code = (int) Tools::getValue('r404_code', 301);
            Monitor404::save($id, $target, in_array($code, [301, 302], true) ? $code : 301);
            return '<div class="alert alert-success">Redirección guardada.</div>';
        }
        return '';
    }

    /** Live products and categories with their slugs, to suggest redirect targets. */
    private function suggestionCandidates(): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $shop = (int) $this->context->shop->id;
        $out = [];
        foreach ($db->executeS("SELECT pl.id_product AS id, pl.link_rewrite AS slug FROM {$p}product_lang pl
            JOIN {$p}product_shop ps ON ps.id_product = pl.id_product AND ps.id_shop = $shop
            WHERE pl.id_lang = $lang AND pl.id_shop = $shop AND ps.active = 1 LIMIT 20000") ?: [] as $r) {
            $out[] = ['type' => 'product', 'id' => (int) $r['id'], 'slug' => (string) $r['slug']];
        }
        foreach ($db->executeS("SELECT cl.id_category AS id, cl.link_rewrite AS slug FROM {$p}category_lang cl
            JOIN {$p}category c ON c.id_category = cl.id_category
            WHERE cl.id_lang = $lang AND cl.id_shop = $shop AND c.active = 1 AND c.id_parent > 0 LIMIT 20000") ?: [] as $r) {
            $out[] = ['type' => 'category', 'id' => (int) $r['id'], 'slug' => (string) $r['slug']];
        }
        return $out;
    }

    private function suggestedPath(array $match): string
    {
        $link = $this->context->link;
        $lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $url = $match['type'] === 'product'
            ? $link->getProductLink((int) $match['id'], null, null, null, $lang)
            : $link->getCategoryLink((int) $match['id'], null, $lang);
        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function panel404(string $action): string
    {
        try {
            return $this->renderPanel404($action);
        } catch (Throwable $e) {
            return '<div class="panel"><h3>Monitor de 404</h3><div class="alert alert-warning">No se pudo cargar: ' . $this->h($e->getMessage())
                . '. Si acabas de subir una versión nueva, actualiza el módulo desde el gestor de módulos.</div></div>';
        }
    }

    private function renderPanel404(string $action): string
    {
        Monitor404::purge();
        Monitor404::ignoreNoise();
        $base = rtrim((string) $this->context->link->getBaseLink(), '/');
        $pending = Monitor404::pending(25);
        $active = Monitor404::redirects();
        $h = '<div class="panel"><h3>Monitor de 404</h3>'
            . '<form method="post" action="' . $this->h($action) . '" class="checkbox" style="margin:0 0 12px"><label><input type="checkbox" name="r404_auto" value="1"' . (Configuration::get('GSC_AUTO_REDIR') ? ' checked' : '') . '> '
            . '<b>Al borrar un producto, redirigir su dirección a su categoría principal (301)</b> <span class="text-muted">Así no se pierde el posicionamiento ni las visitas. Los productos desactivados (no borrados) siguen apareciendo en esta lista.</span></label> '
            . '<button class="btn btn-default btn-sm" name="r404_auto_save" value="1">Guardar</button></form>'
            . '<p class="text-muted">Registra las URLs que no existen y reciben visitas (clientes y Google). Redirige cada una a su página equivalente con un 301, '
            . 'o márcala como eliminada (410) si ya no hay sustituto. Se ordenan primero las que tienen enlaces desde otras webs.</p>';
        if (!$pending) {
            $h .= '<p class="text-muted">No hay 404 pendientes en los últimos 30 días.</p>';
        } else {
            $cands = $this->suggestionCandidates();
            $h .= '<table class="table"><thead><tr><th>URL</th><th>Visitas</th><th>Enlace desde</th><th>Redirigir a</th></tr></thead><tbody>';
            foreach ($pending as $r) {
                $match = RedirectSuggester::suggest($r['path'], $cands);
                $suggest = $match ? $this->suggestedPath($match) : '';
                $reason = $match ? 'Sugerido por parecido con ' . ($match['type'] === 'product' ? 'producto' : 'categoría') . ' «' . $match['slug'] . '»' : '';
                if (!$match && ($alias = PageAliases::find((string) $r['path'])) !== null) {
                    $suggest = (string) parse_url((string) $this->context->link->getPageLink($alias, true), PHP_URL_PATH);
                    $reason = 'Dirección habitual de ' . PageAliases::LABELS[$alias] . ': sugerido su destino actual';
                } elseif (!$match && ($loose = RedirectSuggester::suggestLoose((string) $r['path'], $cands)) !== null) {
                    $suggest = $this->suggestedPath($loose);
                    $reason = 'Posible: empieza como la categoría «' . $loose['slug'] . '». Compruébalo con «Ver destino» antes de redirigir';
                }
                $refUrl = preg_match('~^https?://~i', (string) $r['referer']) ? (string) $r['referer'] : '';
                $h .= '<tr><td><a href="' . $this->h($base . $r['path']) . '" target="_blank" rel="noopener" title="Abrir para comprobar qué ve el visitante">' . $this->h($r['path']) . ' ↗</a></td><td>' . (int) $r['hits'] . '</td><td>'
                    . ($r['external_ref'] ? ($refUrl !== '' ? '<a href="' . $this->h($refUrl) . '" target="_blank" rel="noopener" title="Ver la página que enlaza aquí">' : '') . $this->h((string) (parse_url($r['referer'], PHP_URL_HOST) ?: $r['referer'])) . ($refUrl !== '' ? ' ↗</a>' : '') : '<span class="text-muted">–</span>') . '</td><td>'
                    . '<form method="post" action="' . $this->h($action) . '" class="form-inline">'
                    . '<input type="hidden" name="r404_id" value="' . (int) $r['id_404'] . '">'
                    . '<input class="form-control input-sm" style="width:230px" name="r404_target" placeholder="/ruta-destino" value="' . $this->h($suggest) . '"> '
                    . '<a class="btn btn-default btn-sm" target="_blank" rel="noopener" title="Abrir el destino para comprobar que existe" href="' . $this->h($base . ($suggest !== '' ? $suggest : '/')) . '" '
                    . 'onclick="var i=this.form.r404_target.value.trim();if(i===\'\'){return false}this.href=/^https?:/i.test(i)?i:\'' . $this->h(addslashes($base)) . '\'+(i.charAt(0)===\'/\'?\'\':\'/\')+i">Ver destino ↗</a> '
                    . '<select class="form-control input-sm" name="r404_code"><option value="301">301 permanente</option><option value="302">302 temporal</option></select> '
                    . '<button class="btn btn-primary btn-sm" name="r404_action" value="redirect">Redirigir</button> '
                    . '<button class="btn btn-default btn-sm" name="r404_action" value="gone" title="El producto ya no existe y no hay sustituto">Eliminada (410)</button> '
                    . '<button class="btn btn-default btn-sm" name="r404_action" value="ignore">Ignorar</button>'
                    . ($reason !== '' ? '<div class="text-muted" style="font-size:11px">' . $this->h($reason) . '</div>' : '')
                    . '</form></td></tr>';
            }
            $h .= '</tbody></table>';
        }
        if ($active) {
            $h .= '<details><summary style="cursor:pointer">Redirecciones activas (' . count($active) . ')</summary><table class="table" style="margin-top:8px"><thead><tr><th>URL</th><th>Destino</th><th>Código</th><th>Aplicadas</th><th></th></tr></thead><tbody>';
            foreach ($active as $r) {
                $h .= '<tr><td>' . $this->h($r['path']) . '</td><td>' . $this->h($r['code'] == 410 ? '—' : $r['target']) . '</td><td>' . (int) $r['code'] . '</td><td>' . (int) $r['served'] . '</td><td>'
                    . '<form method="post" action="' . $this->h($action) . '"><input type="hidden" name="r404_id" value="' . (int) $r['id_404'] . '">'
                    . '<button class="btn btn-default btn-sm" name="r404_action" value="clear">Quitar</button></form></td></tr>';
            }
            $h .= '</tbody></table></details>';
        }
        return $h . '</div>';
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
            $this->handle404();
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
        $on = $this->sdTypes();
        $org = $this->orgData();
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
        if (!empty($org['logo'])) {
            $logo = $org['logo'];
        }
        $og['og:image'] = (string) $logo;

        if ($kind === 'home') {
            $replace = $on['organization'] && Configuration::get('GSC_SD_REPLACE');
            if ($replace) {
                // the theme's own company / website blocks are dropped from the final page; ours (data-seorganic) stay
                ob_start(function ($html) { return SchemaCleaner::strip((string) $html, ['Organization', 'WebSite']); });
            }
            if ($on['organization'] && ($replace || !$has('Organization'))) {
                $out[] = StructuredData::script(StructuredData::organization($name, $base, $logo, $org));
            }
            if ($on['organization'] && ($replace || !$has('WebSite'))) {
                $out[] = StructuredData::script(StructuredData::website($name, $base));
            }
            if ($on['local'] && !empty($scan['_local_missing'])) {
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
                if ($on['product'] && !$has('Product')) {
                    $out[] = StructuredData::script(StructuredData::product($product));
                }
                if ($on['breadcrumb'] && !$has('BreadcrumbList')) {
                    $out[] = StructuredData::script(StructuredData::breadcrumb($this->trail($product['id_category'], $lang, [$product['name'], $product['url']])));
                }
            }
        } elseif ($kind === 'category' && $on['breadcrumb'] && !$has('BreadcrumbList')) {
            $id = (int) Tools::getValue('id_category');
            if ($id) {
                $out[] = StructuredData::script(StructuredData::breadcrumb($this->trail($id, $lang, null)));
            }
        }
        if ($on['og']) {
            $out[] = StructuredData::openGraph($og, $scan[$kind]['og']);
        }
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

    private function connected(): bool
    {
        return (int) Configuration::get('GSC_CONN_OK') > 0 && $this->isConfigured();
    }

    private function connectionWizard(): string
    {
        if ($this->connected()) {
            return '';
        }
        return GscSetup::wizard(['has_key' => (bool) $this->serviceKey(), 'email' => $this->serviceAccountEmail(), 'has_site' => (string) Configuration::get('GSC_SITE_URL') !== '',
            'has_sitemap' => (string) Configuration::get('GSC_SITEMAP_URL') !== '', 'connected' => false,
            'suggestions' => GscSetup::suggestProperties((string) $this->context->link->getBaseLink())]);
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
            "SELECT c.id_category, c.date_upd FROM {$p}category c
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

    /**
     * A product that is about to be deleted: its address will be a 404 forever, so (if the option is on) it is redirected with a 301
     * to its default category before it disappears. Never breaks the deletion.
     */
    public function hookActionObjectProductDeleteBefore($params)
    {
        try {
            $p = $params['object'] ?? null;
            if (!Configuration::get('GSC_AUTO_REDIR') || !$p || empty($p->id) || empty($p->id_category_default)) {
                return;
            }
            if ((int) $p->id_category_default === (int) Configuration::get('PS_HOME_CATEGORY') || (int) $p->id_category_default <= 1) {
                return; // the home category says nothing about the product: it stays a 404 for the monitor to suggest something
            }
            $langs = method_exists('Language', 'getIDs') ? Language::getIDs(true) : [(int) Configuration::get('PS_LANG_DEFAULT')];
            foreach ($langs as $lang) {
                $to = Rules404::validateTarget((string) parse_url((string) $this->context->link->getCategoryLink((int) $p->id_category_default, null, (int) $lang), PHP_URL_PATH), $this->shopHost());
                if ($to === null) {
                    continue;
                }
                // The address Google knows includes the category rewrite; also keep the form without it.
                $cat = (string) Category::getLinkRewrite((int) $p->id_category_default, (int) $lang);
                $links = [$this->context->link->getProductLink($p, null, $cat !== '' ? $cat : null, null, (int) $lang)];
                $links[] = $this->context->link->getProductLink($p, null, null, null, (int) $lang);
                foreach (array_unique($links) as $link) {
                    $from = Rules404::normalizePath((string) parse_url((string) $link, PHP_URL_PATH));
                    if ($from !== null && $from !== '/' && rtrim($to, '/') !== $from) {
                        Monitor404::upsertRedirect($from, $to, 301);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('SEOrganic redirect on delete: ' . $e->getMessage());
        }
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
            // Only once the connection has been tested successfully: never knock on Google's door with unverified data.
            if ($this->connected()) {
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
            [$site] = GscSetup::normalizeProperty((string) Configuration::get('GSC_SITE_URL'));
            $this->client()->submitSitemap($site, $target);
            Configuration::updateValue('GSC_LAST_SITEMAP', time());
            $this->log('sitemap', $target, true, '');
        } catch (Throwable $e) {
            $this->log('sitemap', $target, false, $e->getMessage());
            if (!$force && strpos($e->getMessage(), 'Google API 4') !== false) {
                Configuration::updateValue('GSC_CONN_OK', 0); // a rejected request will be rejected again: stop until the connection is tested
            }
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
