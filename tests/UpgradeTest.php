<?php
/** Updating by uploading the new zip must keep what the shop already has: settings, Google key, logs, redirections, reports. */
define('_PS_VERSION_', '8.1.0'); define('_DB_PREFIX_', 'ps_'); define('_MYSQL_ENGINE_', 'InnoDB');
class Configuration { static $v = []; static $writes = [];
    static function get($k) { return self::$v[$k] ?? null; } static function updateValue($k, $v) { self::$writes[] = $k; self::$v[$k] = $v; return true; } static function deleteByName($k) { unset(self::$v[$k]); } }
class Db { static $i; static $sql = []; static function getInstance() { return self::$i ?: self::$i = new Db; } function executeS($q) { return []; } function execute($q) { self::$sql[] = $q; return true; } }
class Gsc_Sync { const HOOKS = ['actionObjectProductAddAfter', 'actionObjectProductUpdateAfter']; public $hooks = []; function registerHook($h) { $this->hooks[] = $h; return true; } }

$fails = 0;
$t = function ($name, $cond) use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . "\n"; $fails += $cond ? 0 : 1; };

// A shop that already uses the module
Configuration::$v = ['GSC_SA_JSON' => 'enc1:AAAA', 'GSC_SITE_URL' => 'sc-domain:tienda.es', 'GSC_SITEMAP_URL' => 'https://tienda.es/s.xml', 'GSC_MIN_INTERVAL' => 30,
    'GSC_SD_AUTO' => 0, 'GSC_PSI_KEY' => 'enc1:BBBB', 'GSC_CRON_TOKEN' => 'mi-token-actual', 'GSC_REPORT_EMAIL' => 'yo@tienda.es', 'GSC_SCAN' => '{"home":1}'];
$before = Configuration::$v;
$module = new Gsc_Sync;
foreach (['1.1.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.6.1', '1.7.0', '1.7.1', '1.7.2', '1.8.0', '1.9.0', '1.10.0', '1.11.0', '1.12.0', '1.13.0', '1.14.0', '1.14.1', '1.14.2', '1.14.3', '1.14.4'] as $v) {
    require_once __DIR__ . '/../gsc_sync/upgrade/upgrade-' . $v . '.php';
    $t("upgrade $v runs", call_user_func('upgrade_module_' . str_replace('.', '_', $v), $module) === true);
}
$changed = array_diff_assoc(Configuration::$v, $before);
$t('already connected shops are marked as tested (new setting, so their wizard does not appear)', isset($changed['GSC_CONN_OK']) && !array_key_exists('GSC_CONN_OK', $before));
unset($changed['GSC_CONN_OK']);
$t('no existing setting changed (key, site, sitemap, interval, auto-add switch, token, email, scan)', $changed === []);
$t('cron token kept', Configuration::$v['GSC_CRON_TOKEN'] === 'mi-token-actual');
$t('Google key kept', Configuration::$v['GSC_SA_JSON'] === 'enc1:AAAA');

$sql = implode("\n", Db::$sql);
$t('SQL never drops, truncates, deletes or alters', !preg_match('/\b(DROP|TRUNCATE|DELETE|ALTER|UPDATE|REPLACE)\b/i', $sql));
$t('every statement is CREATE TABLE IF NOT EXISTS', count(array_filter(Db::$sql, function ($q) { return stripos($q, 'CREATE TABLE IF NOT EXISTS') === false; })) === 0);
$t('new fix-history table is created', strpos($sql, 'gsc_sync_fix') !== false);
$t('existing tables are only (re)declared, so rows stay', strpos($sql, 'gsc_sync_404') !== false && strpos($sql, 'gsc_sync_log') !== false);
$t('1.11.0 registers the hook that redirects deleted products', in_array('actionObjectProductDeleteBefore', $module->hooks, true));
$t('hooks registered again without error', in_array('displayHeader', $module->hooks, true) && in_array('actionObjectProductAddAfter', $module->hooks, true));

// The install script itself is also non destructive (used by the self-repair when a table is missing)
Db::$sql = [];
foreach (require __DIR__ . '/../gsc_sync/sql/install.php' as $q) { Db::$sql[] = $q; }
$t('install.sql: only CREATE TABLE IF NOT EXISTS', !preg_grep('/DROP|TRUNCATE|DELETE/i', Db::$sql) && count(preg_grep('/^\s*CREATE TABLE IF NOT EXISTS/', Db::$sql)) === count(Db::$sql));
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
