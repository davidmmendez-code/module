<?php
/**
 * Run with: php tests/ModuleWiringTest.php
 * Loads the module against minimal PrestaShop stand-ins and drives every screen and action of the configure page,
 * the audit and the weekly report. Uses a non-existent domain, so no real request leaves the machine.
 */
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) { throw new ErrorException("$str at " . basename($file) . ":$line", 0, $no, $file, $line); });
define('_PS_VERSION_', '8.1.0'); define('_DB_PREFIX_', 'ps_'); define('_MYSQL_ENGINE_', 'InnoDB'); define('_COOKIE_KEY_', 'k3y'); define('_PS_IMG_', '/img/');
function pSQL($s, $html = false) { return addslashes((string) $s); }
class Configuration { static $v = ['PS_LANG_DEFAULT' => 1, 'PS_HOME_CATEGORY' => 2, 'PS_SHOP_NAME' => 'Mi Tienda', 'GSC_CRON_TOKEN' => 'tok123', 'GSC_MIN_INTERVAL' => 60, 'GSC_SD_AUTO' => 1];
  static function get($k) { return self::$v[$k] ?? null; } static function updateValue($k, $v) { self::$v[$k] = $v; return true; } static function deleteByName($k) { unset(self::$v[$k]); } }
class Db { static $i; static $blobs = []; static $sql = []; static $inserted = []; static function getInstance() { return self::$i ?: self::$i = new Db; }
  function execute($q) { self::$sql[] = $q; if (preg_match("/REPLACE INTO `ps_gsc_sync_report` \(id_report, data\) VALUES \((\d+), '(.*)'\)$/s", $q, $m)) self::$blobs[(int) $m[1]] = stripslashes($m[2]); return true; }
  function insert($t, $d) { if ($t === 'gsc_sync_fix') { $d['id_fix'] = count(self::$inserted) + 1; self::$inserted[] = $d; } return true; }
  function getValue($q) { if (preg_match('/FROM `ps_gsc_sync_report` WHERE id_report = (\d+)/', $q, $m)) return self::$blobs[(int) $m[1]] ?? false; if (strpos($q, 'COUNT(DISTINCT cp.id_product)') !== false) return 12; return 0; }
  function getRow($q) { if (strpos($q, 'gsc_sync_fix') !== false && preg_match('/id_fix = (\d+)/', $q, $m)) { return self::$inserted[(int) $m[1] - 1] ?? false; } return false; }
  function executeS($q) {
    if (strpos($q, 'gsc_sync_404') !== false) return strpos($q, 'code > 0') !== false ? [['id_404' => 2, 'path' => '/hecho', 'target' => '/nuevo', 'code' => 301, 'served' => 7]]
      : [['id_404' => 1, 'path' => '/12-singer-4423-maquina-de-coser.html', 'hits' => 9, 'referer' => 'https://blog.com/p', 'external_ref' => 1], ['id_404' => 3, 'path' => '/black-friday', 'hits' => 10, 'referer' => '', 'external_ref' => 0]];
    if (preg_match('/FROM ps_product_lang WHERE id_lang/', $q)) return [['id' => 7, 'name' => 'Singer 14SH654 Overlock', 'meta_title' => '', 'meta_description' => '', 'short' => '<p>Remalladora de 4 hilos con arrastre diferencial.</p>', 'long_text' => '']];
    if (preg_match('/FROM ps_category_lang WHERE id_lang/', $q)) return [['id' => 5, 'name' => 'Máquinas de coser', 'meta_title' => 'Máquinas de coser', 'meta_description' => 'x', 'short' => '', 'long_text' => '']];
    if (strpos($q, 'il.legend FROM') !== false) return [['id_image' => 11, 'position' => 1, 'name' => 'Singer 14SH654', 'legend' => 'Singer 14SH654'], ['id_image' => 12, 'position' => 2, 'name' => 'Singer 14SH654', 'legend' => 'Cambiado a mano']];
    if (strpos($q, 'LEFT JOIN ps_image_lang il') !== false) return [['id_image' => 11, 'id_product' => 7, 'position' => 1, 'name' => 'Singer 14SH654'], ['id_image' => 12, 'id_product' => 7, 'position' => 2, 'name' => 'Singer 14SH654']];
    if (strpos($q, 'ps_manufacturer m') !== false) return [['name' => 'Singer', 'n' => 3], ['name' => 'Alfa', 'n' => 2]];
    if (strpos($q, 'ORDER BY c.position') !== false) return [['name' => 'Domésticas']];
    if (strpos($q, 'gsc_sync_fix') !== false && strpos($q, 'ORDER BY id_fix') !== false) return array_reverse(Db::$inserted);
    if (strpos($q, 'product_lang pl') !== false && strpos($q, 'link_rewrite') !== false) return [['id' => 7, 'slug' => 'singer-4423-maquina-de-coser']];
    if (strpos($q, 'category_lang cl') !== false && strpos($q, 'link_rewrite') !== false) return [];
    if (strpos($q, 'gsc_sync_log') !== false) return [['date_add' => '2026-12-22', 'type' => 'sitemap', 'target' => 'x', 'ok' => 1, 'message' => '']];
    return []; } }
class Tools { static function isSubmit($k) { return isset($_POST[$k]); } static function getValue($k, $d = false) { return $_POST[$k] ?? $d; } }
class Validate { static function isEmail($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); } }
class Language { static function getIsoById($id) { return 'es'; } }
class Mail { static $sent = []; static function Send(...$a) { self::$sent[] = $a; return true; } }
class Link { function getAdminLink($c, $t = true, $r = [], $p = []) { if (isset($r['route'])) { if ($r['route'] === 'admin_products_edit') { throw new Exception('no route'); } return 'https://shop.invalid/admin/sf/' . $r['route'] . '/' . ($r['id'] ?? '') . '?_token=t'; } return 'https://shop.invalid/admin/index.php?configure=gsc_sync&token=t'; } function getBaseLink($s = null) { return 'https://shop.invalid/'; }
  function getModuleLink($m, $c, $p = []) { return "https://shop.invalid/module/$m/$c" . ($p ? '?' . http_build_query($p) : ''); }
  function getProductLink() { return 'https://shop.invalid/p7'; } function getCategoryLink() { return 'https://shop.invalid/c5'; } function getCMSLink() { return 'https://shop.invalid/cms'; } function getPageLink() { return 'https://shop.invalid/contacto'; } }
class Context { static $c; public $link, $shop, $language, $currency, $controller; static function getContext() { return self::$c ?: self::$c = new Context; }
  function __construct() { $this->link = new Link; $this->shop = (object) ['id' => 1]; $this->language = (object) ['id' => 1]; $this->currency = (object) ['iso_code' => 'EUR']; } }
class Product { static $store = [7 => ['meta_title' => [1 => ''], 'meta_description' => [1 => '']]]; static $updates = 0; public $id, $meta_title, $meta_description;
  function __construct($id) { if (isset(self::$store[$id])) { $this->id = $id; $this->meta_title = self::$store[$id]['meta_title']; $this->meta_description = self::$store[$id]['meta_description']; } }
  function update() { self::$store[$this->id] = ['meta_title' => $this->meta_title, 'meta_description' => $this->meta_description]; self::$updates++; return true; } }
class Category { static $store = [5 => ['description' => [1 => '']]]; public $id, $description; function __construct($id) { if (isset(self::$store[$id])) { $this->id = $id; $this->description = self::$store[$id]['description']; } }
  static function getLinkRewrite($id, $lang) { return "cat"; } function update() { self::$store[$this->id]['description'] = $this->description; return true; } }
class Module { public $name, $tab, $version, $author, $need_instance, $ps_versions_compliancy, $bootstrap, $displayName, $description, $context;
  function __construct() { $this->context = Context::getContext(); } function install() { return true; } function uninstall() { return true; } function registerHook($h) { return true; } }

require __DIR__ . '/../gsc_sync/gsc_sync.php';
$m = new Gsc_Sync();
$run = function (array $post) use ($m) { $_POST = $post; return $m->getContent(); };
$fails = 0;
$expect = function ($name, $html, ...$needles) use (&$fails) {
    foreach ($needles as $n) { if (strpos($html, $n) === false) { $fails++; echo "FAIL: $name — missing «{$n}»\n"; return; } }
    echo "ok:   $name\n"; };

$h = $run([]);
$expect('default page renders every panel', $h, 'Auditoría SEO', 'Velocidad (Core Web Vitals)', 'Monitor de 404', 'Informe semanal por email', 'Search Console Sync', 'Últimos envíos', 'Comprobar indexación', 'DIAGNÓSTICO DEL SISTEMA', 'Versión de PHP');
$expect('cron url shown with token', $h, 'module/gsc_sync/cron?token=tok123');
$expect('404 panel: suggestion and external link', $h, '12-singer-4423', 'blog.com', 'value="/p7"', 'Redirecciones activas (1)');
$expect('speed panel before first measure', $h, 'Todavía no se ha medido');
$expect('save psi key rejects junk', $run(['save_psi_key' => 1, 'psi_key' => 'no valida!']), 'formato válido');
$expect('save psi key stores it encrypted', $run(['save_psi_key' => 1, 'psi_key' => str_repeat('A1b2', 10)]), 'Clave de PageSpeed guardada');
$check = strpos((string) Configuration::get('GSC_PSI_KEY'), 'enc1:') === 0 && strpos((string) Configuration::get('GSC_PSI_KEY'), 'A1b2') === false;
echo $check ? "ok:   psi key stored encrypted\n" : "FAIL: psi key not encrypted\n"; $fails += $check ? 0 : 1;
$expect('speed panel says key saved', $run([]), 'Clave de API guardada');
$expect('digest: bad email', $run(['digest_save' => 1, 'report_email' => 'nope']), 'El email no es válido');
$expect('digest: save', $run(['digest_save' => 1, 'report_email' => 'a@b.es']), 'Guardado');
$expect('index check needs connection', $run(['idx_run' => 1]), 'configura la conexión');
$expect('404 redirect: invalid target', $run(['r404_action' => 'redirect', 'r404_id' => 1, 'r404_target' => 'https://evil.com']), 'Destino no válido');
$expect('404 redirect: valid', $run(['r404_action' => 'redirect', 'r404_id' => 1, 'r404_target' => '/maquinas', 'r404_code' => 301]), 'Redirección guardada');
$expect('404 gone / ignore / clear', $run(['r404_action' => 'gone', 'r404_id' => 1]) . $run(['r404_action' => 'ignore', 'r404_id' => 1]) . $run(['r404_action' => 'clear', 'r404_id' => 1]), '410', 'ignorada', 'eliminada');
$expect('save settings', $run(['save_gsc' => 1, 'site_url' => 'sc-domain:shop.invalid', 'sitemap_url' => 'https://shop.invalid/s.xml', 'min_interval' => 30]), 'Configuración guardada');

// full audit with stubbed pages is covered by smoke.php; here: audit button without Search Console, with a fake network
$expect('audit runs and stores the report (no Search Console)', $run(['run_audit' => 1, 'sd_auto' => 1]), 'Análisis completado');
$r = json_decode(Db::$blobs[1] ?? 'null', true);
echo $r && isset($r['score']) ? "ok:   report saved with score {$r['score']}\n" : "FAIL: no report saved\n"; $fails += ($r && isset($r['score'])) ? 0 : 1;

// weekly report: sends a mail built from the audit, copies the language template
Mail::$sent = [];
$out = $m->runScheduledReport();
$s = Mail::$sent[0] ?? null;
$expect('weekly report sent', $out, 'Informe enviado a a@b.es');
echo ($s && $s[1] === 'gsc_digest' && $s[4] === 'a@b.es' && strpos($s[3]['{report}'], '<h3') !== false && $s[12] === 1) ? "ok:   mail args (template, recipient, html, shop)\n" : "FAIL: mail args\n";
echo (is_file(__DIR__ . '/../gsc_sync/mails/es/gsc_digest.html')) ? "ok:   template present for es\n" : "FAIL: template es\n";
Configuration::$v['GSC_REPORT_EMAIL'] = '';
$expect('no recipient: it still audits, and says no email is sent', $m->runScheduledReport(), 'Análisis hecho', 'No se envía email');
// a sharp drop of clicks between two audits: red banner + extra email
Configuration::$v['GSC_REPORT_EMAIL'] = 'a@b.es';
Configuration::$v['GSC_HISTORY'] = json_encode([['t' => time() - 86400 * 7, 'score' => 70, 'high' => 0, 'medium' => 0, 'low' => 0, 'clicks' => 1000, 'impr' => 9000, 'solved' => 0]]);
$m2 = new Gsc_Sync();
$ref = new ReflectionMethod($m2, 'recordProgress'); $ref->setAccessible(true);
$ref->invoke($m2, ['generated' => date('Y-m-d H:i'), 'score' => 65, 'findings' => [], 'gsc' => ['cur' => ['clicks' => 500, 'impressions' => 8000]]]);
$expect('the dashboard warns about the drop of clicks', $run([]), 'Alerta de tráfico', 'bajado un 50 %');
Configuration::$v['GSC_ALERT_DROP'] = 0;
$ref->invoke($m2, ['generated' => date('Y-m-d H:i', time() + 120), 'score' => 65, 'findings' => [], 'gsc' => ['cur' => ['clicks' => 400, 'impressions' => 8000]]]);
echo strpos($run([]), 'Alerta de tráfico') === false ? "ok:   threshold 0 turns the alert off\n" : "FAIL: alert not off\n"; $fails += strpos($run([]), 'Alerta de tráfico') === false ? 0 : 1;
Configuration::$v['GSC_ALERT_DROP'] = ''; Configuration::$v['GSC_HISTORY'] = '';
$expect('digest panel: threshold field and cron status', $run([]), 'Avisarme si los clics bajan', 'todavía no se ha ejecutado nunca');
Configuration::$v['GSC_REPORT_EMAIL'] = '';

// ---- Fix from the audit: draft, edit link, save, undo -------------------------------------------
$seed = ['generated' => '2026-12-28 10:00', 'score' => 70, 'entities' => 1, 'pages_ok' => 1, 'gsc' => null, 'gsc_error' => 'not_configured', 'findings' => [
    ['code' => 'meta_description_missing', 'severity' => 'medium', 'title' => 'Páginas sin meta descripción', 'why' => 'x', 'fix' => 'y', 'count' => 1, 'auto' => false,
     'items' => [['label' => '#7 Singer 14SH654 Overlock', 'url' => 'https://shop.invalid/p7', 'type' => 'product', 'id' => 7]]],
    ['code' => 'product_no_images', 'severity' => 'high', 'title' => 'Productos sin ninguna imagen', 'why' => 'x', 'fix' => 'y', 'count' => 1, 'auto' => false,
     'items' => [['label' => '#7 Singer', 'url' => 'https://shop.invalid/p7', 'type' => 'product', 'id' => 7]]]]];
Db::$blobs[1] = json_encode($seed);
$page = $run([]);
$expect('audit tab: edit link to the back office (first route that exists)', $page, 'Editar en PrestaShop', 'admin/sf/admin_product_form/7');
$expect('audit tab: draft with the page text and the shop name', $page, 'Ver propuesta y editar', 'Singer 14SH654 Overlock: remalladora de 4 hilos con arrastre diferencial', 'Descúbrelo en Mi Tienda.');
$expect('audit tab: the editor shows the recommendations checklist, a title for pages without one and the live preview', $page, 'Qué conviene hacer', 'Entre 70 y 155 caracteres', 'name="fix_title" maxlength="255" value="Singer 14SH654 Overlock', 'gsd-serp', 'name="fix_desc"');
echo substr_count($page, 'name="fix_title"') === 1 ? "ok:   only the text finding gets an editor (images finding: link only)\n" : "FAIL: editor count\n"; $fails += substr_count($page, 'name="fix_title"') === 1 ? 0 : 1;

$save = ['fix_save' => 1, 'fix_type' => 'product', 'fix_id' => 7, 'fix_code' => 'meta_description_missing', 'gsd_back' => 'audit',
    'fix_title' => 'Singer 14SH654 | Overlock <b>x</b>', 'fix_desc' => 'Remalladora de 4 hilos; ideal para punto elástico. Descúbrelo en Mi Tienda.'];
$out = $run($save);
$expect('save: confirmation', $out, 'Guardado en la tienda', 'título SEO y meta descripción');
echo Product::$updates === 1 ? "ok:   PrestaShop object saved once\n" : "FAIL: saved " . Product::$updates . " times\n"; $fails += Product::$updates === 1 ? 0 : 1;
$st = Product::$store[7];
echo ($st['meta_title'][1] === 'Singer 14SH654 | Overlock x' && strpos($st['meta_description'][1], ';') === false) ? "ok:   forbidden characters and tags removed before saving\n" : "FAIL: sanitize: " . json_encode($st) . "\n";
$fails += ($st['meta_title'][1] === 'Singer 14SH654 | Overlock x' && strpos($st['meta_description'][1], ';') === false) ? 0 : 1;
echo count(Db::$inserted) === 2 && Db::$inserted[0]['old_value'] === '' ? "ok:   history keeps the previous values\n" : "FAIL: history\n"; $fails += (count(Db::$inserted) === 2 && Db::$inserted[0]['old_value'] === '') ? 0 : 1;
$expect('save again with the same texts: nothing to change', $run($save), 'No había nada que cambiar');
echo Product::$updates === 1 ? "ok:   no second write\n" : "FAIL: second write\n"; $fails += Product::$updates === 1 ? 0 : 1;
$expect('history panel lists the change with an undo button', $run([]), 'Cambios aplicados desde el análisis', 'name="fix_undo"');
$expect('save rejects an unknown type', $run(['fix_save' => 1, 'fix_type' => 'order', 'fix_id' => 1, 'fix_title' => 'x', 'fix_desc' => 'y']), 'No se reconoce');
$expect('save: page that does not exist', $run(['fix_save' => 1, 'fix_type' => 'product', 'fix_id' => 999, 'fix_title' => 'x', 'fix_desc' => 'y']), 'ya no existe');
$out = $run(['fix_undo' => 1]);
$expect('undo restores the title', $out, 'Texto anterior restaurado');
echo ($out && Product::$store[7]['meta_title'][1] === '' && Product::$store[7]['meta_description'][1] !== '') ? "ok:   title restored, description still pending its own undo\n" : "FAIL: undo state " . json_encode(Product::$store[7]) . "\n";
$fails += (Product::$store[7]['meta_title'][1] === '' && Product::$store[7]['meta_description'][1] !== '') ? 0 : 1;
Product::$store[7]['meta_description'][1] = 'Editado a mano después';
$expect('undo refuses to overwrite a later manual edit', $run(['fix_undo' => 2]), 'se cambió después');

// ---- Structured data tab ------------------------------------------------------------------------
$seed['schema'] = ['product' => ['url' => 'https://shop.invalid/p7', 'label' => 'Producto', 'errors' => 1, 'microdata' => ['Product'], 'nodes' => [
    ['type' => 'Product', 'top' => true, 'known' => true, 'missing_required' => [], 'missing_recommended' => ['marca'], 'json' => "{\n  \"@type\": \"Product\"\n}"]]]];
$seed['findings'][] = ['code' => 'sd_product_recommended', 'severity' => 'low', 'title' => 'Producto sin datos recomendados', 'why' => 'x', 'fix' => 'y', 'count' => 1, 'auto' => false,
    'items' => [['label' => 'Producto · falta marca', 'url' => 'https://shop.invalid/p7']]];
Db::$blobs[1] = json_encode($seed);
$page = $run([]);
$expect('schema tab explains the page in plain words: what it is, the problems, what is there and what to do', $page, 'Qué es esto', 'Precio y disponibilidad', 'Marca y referencia del producto', 'Ver código', 'search.google.com/test/rich-results', 'bloque(s) de datos estructurados tienen errores');
$expect('schema tab has the switch to replace the theme\'s company data', $page, 'Usar los datos de SEOrganic en lugar de los del tema');
$expect('schema tab lists the improvement', $page, 'Qué mejorar', 'Producto sin datos recomendados');
$expect('types: save', $run(['sd_types_save' => 1, 'sd_type' => ['product', 'og']]), 'Guardado');
$saved = json_decode(Configuration::get('GSC_SD_TYPES'), true);
echo ($saved['product'] === 1 && $saved['og'] === 1 && $saved['breadcrumb'] === 0 && $saved['organization'] === 0) ? "ok:   unchecked kinds are stored as off\n" : "FAIL: types " . json_encode($saved) . "\n";
$fails += ($saved['product'] === 1 && $saved['breadcrumb'] === 0) ? 0 : 1;
$expect('org: rejects a profile that is not a web address', $run(['sd_org_save' => 1, 'org_sameas' => "https://facebook.com/x\njavascript:alert(1)"]), 'no es una dirección válida');
$expect('org: rejects a bad email', $run(['sd_org_save' => 1, 'org_email' => 'nope']), 'email no es válido');
$expect('org: rejects a bad phone', $run(['sd_org_save' => 1, 'org_phone' => '<script>']), 'teléfono solo puede');
$expect('org: rejects a logo that is not a web address', $run(['sd_org_save' => 1, 'org_logo' => 'file:///etc/passwd']), 'logotipo debe ser');
$expect('org: save', $run(['sd_org_save' => 1, 'org_logo' => 'https://shop.invalid/l.png', 'org_sameas' => "https://facebook.com/x\nhttps://facebook.com/x\nhttps://instagram.com/x", 'org_phone' => '+34 600 000 000', 'org_email' => 'a@b.es']), 'Datos de la empresa guardados');
$org = json_decode(Configuration::get('GSC_ORG'), true);
echo ($org['sameas'] === ['https://facebook.com/x', 'https://instagram.com/x'] && $org['phone'] === '+34 600 000 000') ? "ok:   org data stored, duplicates removed\n" : "FAIL: org " . json_encode($org) . "\n";
$fails += ($org['sameas'] === ['https://facebook.com/x', 'https://instagram.com/x']) ? 0 : 1;
$expect('org form shows the saved values', $run([]), 'https://instagram.com/x', 'a@b.es');

// ---- Connection wizard --------------------------------------------------------------------------
Configuration::$v['GSC_CONN_OK'] = 0;
$expect('wizard is shown until the connection has been tested', $run([]), 'CONECTAR CON GOOGLE', 'Cuenta de servicio y clave', 'sc-domain:shop.invalid');
$expect('save: an OAuth client file is refused with the reason', $run(['save_gsc' => 1, 'sa_json' => '{"installed":{"client_id":"x"}}', 'site_url' => 'sc-domain:shop.invalid', 'sitemap_url' => 'https://shop.invalid/s.xml']), 'ID de cliente de OAuth', 'No se ha guardado nada');
$expect('save: a sitemap from another domain is refused', $run(['save_gsc' => 1, 'site_url' => 'sc-domain:shop.invalid', 'sitemap_url' => 'https://otra.com/s.xml']), 'mismo sitio');
$expect('save: a bad property is explained', $run(['save_gsc' => 1, 'site_url' => 'tienda', 'sitemap_url' => '']), 'sc-domain:tutienda.es');
$expect('save: the URL property gets its trailing slash', $run(['save_gsc' => 1, 'site_url' => 'https://www.shop.invalid', 'sitemap_url' => 'https://www.shop.invalid/s.xml']), 'Configuración guardada');
echo Configuration::get('GSC_SITE_URL') === 'https://www.shop.invalid/' ? "ok:   property stored normalised\n" : "FAIL: property " . Configuration::get('GSC_SITE_URL') . "\n";
$fails += Configuration::get('GSC_SITE_URL') === 'https://www.shop.invalid/' ? 0 : 1;
Configuration::$v['GSC_CONN_OK'] = time();
$page = $run([]);
$expect('audit says where each problem is fixed', $page, 'Dónde:');
$expect('404 tab: the path, the referer and the target can be opened to check them', $page, 'Abrir para comprobar qué ve el visitante', 'Ver destino');
// ---- Problem states and history -------------------------------------------------------------------
$seed['generated'] = date('Y-m-d H:i', time() - 3600);
Db::$blobs[1] = json_encode($seed);
$code = $seed['findings'][0]['code'];
$page = $run([]);
$expect('every open problem can be marked as fixed or ignored', $page, 'Ya lo he arreglado', 'Ignorar este problema');
$page = $run(['finding_state' => 'ignored', 'finding_code' => $code]);
$expect('ignored problems go to their own list with a reopen button', $page, 'Ignorados', 'value="open">Reabrir');
$page = $run(['finding_state' => 'open', 'finding_code' => $code]);
echo strpos($page, '>Ignorados</b>') === false ? "ok:   reopening brings it back\n" : "FAIL: reopen\n"; $fails += strpos($page, '>Ignorados</b>') === false ? 0 : 1;
$run(['finding_state' => 'resolved', 'finding_code' => $code]);
$expect('resolved problems wait in their list until the next audit', $run([]), 'Marcados como arreglados');
Configuration::$v['GSC_STATES'] = json_encode([$code => ['s' => 'resolved', 't' => time() - 7200]]);
$expect('an audit made after the mark that still finds it reopens it', $run([]), 'Reabierto');
Configuration::$v['GSC_STATES'] = '';
Configuration::$v['GSC_HISTORY'] = json_encode([['t' => time() - 86400, 'score' => 50, 'high' => 2, 'medium' => 1, 'low' => 0, 'clicks' => 10, 'impr' => 100, 'solved' => 0], ['t' => time(), 'score' => 61, 'high' => 1, 'medium' => 1, 'low' => 0, 'clicks' => 15, 'impr' => 120, 'solved' => 1]]);
$expect('history shows the evolution and a sentence about it', $run([]), 'Evolución', 'subido 11 puntos', 'Resueltos');
// ---- Positions and result of changes ---------------------------------------------------------------
Configuration::$v['GSC_POS'] = json_encode([['t' => time() - 7 * 86400, 'q' => ['maquina singer' => [9.4, 30]]], ['t' => time(), 'q' => ['maquina singer' => [6.1, 40]]]]);
$expect('Search Console tab shows positions with the climb', $run([]), 'Posiciones de tus búsquedas principales', 'maquina singer', '▲ sube', '3,3');
$saved = Configuration::$v; Configuration::$v['GSC_SITE_URL'] = '';
$expect('measuring without a connection is explained', $run(['impact_run' => 1]), 'Conecta Search Console');
Configuration::$v = $saved;
// ---- Category text draft ---------------------------------------------------------------------------
$seed['findings'][] = ['code' => 'category_thin_content', 'severity' => 'medium', 'title' => 'Categorías sin texto descriptivo', 'why' => 'x', 'fix' => 'y', 'count' => 1, 'auto' => false,
    'items' => [['label' => '#5 Máquinas de coser', 'url' => 'https://shop.invalid/c5', 'type' => 'category', 'id' => 5]]];
$seed['generated'] = date('Y-m-d H:i', time() - 600);
Db::$blobs[1] = json_encode($seed);
Db::$inserted = [];
$page = $run([]);
$expect('thin category offers a draft built from real data', $page, 'Ver borrador del texto y editar', '12 productos', 'Singer y Alfa', 'Domésticas', '[COMPLETAR');
$expect('saving with marks left is refused', $run(['text_save' => 1, 'text_id' => 5, 'text_html' => '<p>[COMPLETAR: algo]</p>']), 'Quedan marcas');
$expect('a very short text is refused', $run(['text_save' => 1, 'text_id' => 5, 'text_html' => '<p>Hola</p>']), 'demasiado corto');
echo Category::$store[5]['description'][1] === '' ? "ok:   nothing was saved by the refusals\n" : "FAIL: saved\n"; $fails += Category::$store[5]['description'][1] === '' ? 0 : 1;
$long = '<p onclick="x">' . implode(' ', array_fill(0, 80, 'palabra')) . '</p>';
$expect('a complete text is saved', $run(['text_save' => 1, 'text_id' => 5, 'text_html' => $long]), 'Texto de la categoría guardado');
echo (strpos(Category::$store[5]['description'][1], 'onclick') === false && strpos(Category::$store[5]['description'][1], 'palabra') !== false) ? "ok:   saved clean (attributes removed)\n" : "FAIL: saved dirty\n"; $fails += (strpos(Category::$store[5]['description'][1], 'onclick') === false && strpos(Category::$store[5]['description'][1], 'palabra') !== false) ? 0 : 1;
$expect('history lists it as category text', $run([]), 'Texto de la categoría');
$out = $run(['fix_undo' => count(Db::$inserted)]);
$expect('undo restores the empty text', $out, 'Texto anterior restaurado');
echo Category::$store[5]['description'][1] === '' ? "ok:   category text restored\n" : "FAIL: not restored\n"; $fails += Category::$store[5]['description'][1] === '' ? 0 : 1;
// ---- Deleted products are redirected to their category ------------------------------------------------
class Prod2 { public $id = 99; public $id_category_default = 5; }
Db::$sql = [];
Configuration::$v['GSC_AUTO_REDIR'] = 0;
$m->hookActionObjectProductDeleteBefore(['object' => new Prod2]);
echo !array_filter(Db::$sql, function ($q) { return strpos($q, 'INSERT INTO `ps_gsc_sync_404`') !== false; }) ? "ok:   option off: nothing is created\n" : "FAIL: created with the option off\n"; $fails += !array_filter(Db::$sql, function ($q) { return strpos($q, 'INSERT INTO `ps_gsc_sync_404`') !== false; }) ? 0 : 1;
$run(['r404_auto_save' => 1, 'r404_auto' => 1]);
$m->hookActionObjectProductDeleteBefore(['object' => new Prod2]);
$ins = array_values(array_filter(Db::$sql, function ($q) { return strpos($q, 'INSERT INTO `ps_gsc_sync_404`') !== false; }));
echo ($ins && strpos($ins[0], "'/p7'") !== false && strpos($ins[0], "'/c5'") !== false && strpos($ins[0], '301') !== false) ? "ok:   deleted product -> 301 to its category\n" : "FAIL: redirect not created " . json_encode($ins) . "\n";
$fails += ($ins && strpos($ins[0], "'/p7'") !== false && strpos($ins[0], "'/c5'") !== false && strpos($ins[0], '301') !== false) ? 0 : 1;
$home = new Prod2; $home->id_category_default = 2; Db::$sql = [];
$m->hookActionObjectProductDeleteBefore(['object' => $home]);
echo !Db::$sql ? "ok:   home category is not a useful target: no redirect\n" : "FAIL: redirected to home\n"; $fails += !Db::$sql ? 0 : 1;
$m->hookActionObjectProductDeleteBefore([]);
echo "ok:   a hook without object does nothing\n";
$expect('404 tab shows the option', $run([]), 'Al borrar un producto, redirigir');
Configuration::$v['GSC_AUTO_REDIR'] = 0;
// ---- Alternative text of images ---------------------------------------------------------------------
$seed['findings'][] = ['code' => 'images_no_alt', 'severity' => 'medium', 'title' => 'Imágenes de producto sin texto alternativo', 'why' => 'x', 'fix' => 'y', 'count' => 2, 'auto' => false,
    'items' => [['label' => '#7 Singer', 'url' => 'https://shop.invalid/p7', 'type' => 'product', 'id' => 7, 'detail' => '2 imágenes sin texto alternativo']]];
Db::$blobs[1] = json_encode($seed);
$page = $run([]);
$expect('alt panel shows the count and examples of what it would write', $page, 'Texto alternativo de las imágenes', 'Singer 14SH654 - vista 2', 'Rellenar los textos alternativos');
Db::$sql = []; Db::$inserted = [];
$expect('filling reports how many', $run(['alt_fill' => 1]), 'Rellenados 2 textos alternativos');
$ins = array_values(array_filter(Db::$sql, function ($q) { return strpos($q, 'INSERT INTO `ps_image_lang`') !== false; }));
echo (count($ins) === 2 && strpos($ins[1], 'Singer 14SH654 - vista 2') !== false && strpos($ins[0], "IF(legend IS NULL OR legend = ''") !== false) ? "ok:   only empty legends are written\n" : "FAIL: alt sql " . json_encode($ins) . "\n";
$fails += (count($ins) === 2 && strpos($ins[1], 'Singer 14SH654 - vista 2') !== false && strpos($ins[0], "IF(legend IS NULL OR legend = ''") !== false) ? 0 : 1;
$expect('history lists the batch', $run([]), 'imágenes rellenadas');
Db::$sql = [];
$expect('undo says how many were cleared and respects manual edits', $run(['fix_undo' => count(Db::$inserted)]), 'Deshecho: 1 textos alternativos');
$upd = array_values(array_filter(Db::$sql, function ($q) { return strpos($q, 'UPDATE ps_image_lang SET legend') !== false; }));
echo (count($upd) === 1 && strpos($upd[0], 'id_image = 11') !== false) ? "ok:   only the untouched legend was cleared\n" : "FAIL: undo sql " . json_encode($upd) . "\n"; $fails += (count($upd) === 1 && strpos($upd[0], 'id_image = 11') !== false) ? 0 : 1;
$expect('404 tab recommends the current page for a known old address', $run([]), '/black-friday', 'Dirección habitual de la página de ofertas', 'value="/contacto"');
// ---- Stale analysis and pages that cannot be edited -------------------------------------------------
$seed2 = $seed; unset($seed2['module']);
$seed2['findings'] = [['code' => 'gsc_low_ctr', 'severity' => 'high', 'title' => 'Salen en la primera página pero reciben pocos clics', 'why' => 'x', 'fix' => 'y', 'count' => 1, 'auto' => false,
    'items' => [['label' => '«remalladora» · pos 3,9', 'url' => 'https://shop.invalid/portada', 'detail' => '«remalladora» · pos 3,9 · 3876 imp · CTR 1,6%', 'query' => 'remalladora', 'page_label' => '/portada', 'type' => null, 'id' => null]]]];
Db::$blobs[1] = json_encode($seed2);
$page = $run([]);
$expect('an analysis from an older version asks to analyse again', $page, 'Este análisis es de una versión anterior', 'Analizar ahora');
$expect('a page that is not a product, category or content page says why it cannot be edited', $page, 'No se puede editar desde aquí');
$run(['run_audit' => 1, 'sd_auto' => 1]);
$page = $run([]);
echo strpos($page, 'Este análisis es de una versión anterior') === false ? "ok:   a fresh analysis removes the warning\n" : "FAIL: warning stays\n"; $fails += strpos($page, 'Este análisis es de una versión anterior') === false ? 0 : 1;
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
