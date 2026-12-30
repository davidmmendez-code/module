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
class Db { static $i; static $blobs = []; static $sql = []; static function getInstance() { return self::$i ?: self::$i = new Db; }
  function execute($q) { self::$sql[] = $q; if (preg_match("/REPLACE INTO `ps_gsc_sync_report` \(id_report, data\) VALUES \((\d+), '(.*)'\)$/s", $q, $m)) self::$blobs[(int) $m[1]] = stripslashes($m[2]); return true; }
  function insert($t, $d) { return true; }
  function getValue($q) { if (preg_match('/FROM `ps_gsc_sync_report` WHERE id_report = (\d+)/', $q, $m)) return self::$blobs[(int) $m[1]] ?? false; return 0; }
  function getRow($q) { return false; }
  function executeS($q) {
    if (strpos($q, 'gsc_sync_404') !== false) return strpos($q, 'code > 0') !== false ? [['id_404' => 2, 'path' => '/hecho', 'target' => '/nuevo', 'code' => 301, 'served' => 7]]
      : [['id_404' => 1, 'path' => '/12-singer-4423-maquina-de-coser.html', 'hits' => 9, 'referer' => 'https://blog.com/p', 'external_ref' => 1]];
    if (strpos($q, 'product_lang pl') !== false && strpos($q, 'link_rewrite') !== false) return [['id' => 7, 'slug' => 'singer-4423-maquina-de-coser']];
    if (strpos($q, 'category_lang cl') !== false && strpos($q, 'link_rewrite') !== false) return [];
    if (strpos($q, 'gsc_sync_log') !== false) return [['date_add' => '2026-12-22', 'type' => 'sitemap', 'target' => 'x', 'ok' => 1, 'message' => '']];
    return []; } }
class Tools { static function isSubmit($k) { return isset($_POST[$k]); } static function getValue($k, $d = false) { return $_POST[$k] ?? $d; } }
class Validate { static function isEmail($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); } }
class Language { static function getIsoById($id) { return 'es'; } }
class Mail { static $sent = []; static function Send(...$a) { self::$sent[] = $a; return true; } }
class Link { function getAdminLink($c, $t = true, $r = [], $p = []) { return 'https://shop.invalid/admin/index.php?configure=gsc_sync&token=t'; } function getBaseLink($s = null) { return 'https://shop.invalid/'; }
  function getModuleLink($m, $c, $p = []) { return "https://shop.invalid/module/$m/$c" . ($p ? '?' . http_build_query($p) : ''); }
  function getProductLink() { return 'https://shop.invalid/p7'; } function getCategoryLink() { return 'https://shop.invalid/c5'; } function getCMSLink() { return 'https://shop.invalid/cms'; } function getPageLink() { return 'https://shop.invalid/contacto'; } }
class Context { static $c; public $link, $shop, $language, $currency, $controller; static function getContext() { return self::$c ?: self::$c = new Context; }
  function __construct() { $this->link = new Link; $this->shop = (object) ['id' => 1]; $this->language = (object) ['id' => 1]; $this->currency = (object) ['iso_code' => 'EUR']; } }
class Module { public $name, $tab, $version, $author, $need_instance, $ps_versions_compliancy, $bootstrap, $displayName, $description, $context;
  function __construct() { $this->context = Context::getContext(); } function install() { return true; } function uninstall() { return true; } function registerHook($h) { return true; } }

require __DIR__ . '/../gsc_sync/gsc_sync.php';
$m = new Gsc_Sync();
$run = function (array $post) use ($m) { $_POST = $post; return $m->getContent(); };
$fails = 0;
$expect = function ($name, $html, ...$needles) use (&$fails) {
    foreach ($needles as $n) { if (strpos($html, $n) === false) { $fails++; echo "FAIL: $name — missing «$n»\n"; return; } }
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
$expect('digest: save', $run(['digest_save' => 1, 'report_email' => 'a@b.es']), 'Destinatario guardado');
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
$expect('no recipient => explained', $m->runScheduledReport(), 'Sin destinatario');
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
