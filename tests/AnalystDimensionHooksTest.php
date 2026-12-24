<?php
/**
 * Run with: php tests/AnalystDimensionHooksTest.php
 * Loads Analyst Dimension with minimal PrestaShop stubs and checks that only Meta traffic is stored,
 * that hooks never throw when the database fails, and that orders link through the cart.
 */
define('_PS_VERSION_', '1.7.8.6');
define('_DB_PREFIX_', 'ps_');
define('_MYSQL_ENGINE_', 'InnoDB');

class Module
{
    public $name;
    public $context;
    public function __construct() {}
    public function trans($s) { return $s; }
    public function registerHook($h) { return true; }
    public function install() { return true; }
}
class Order
{
    public $id = 1;
    public $id_customer = 7;
    public $total_paid_tax_incl = 50.0;
    public $conversion_rate = 1.0;
    public $id_cart = 0;
}
class Tools
{
    public static function getValue($k, $d = null) { return $_GET[$k] ?? $d; }
    public static function isSubmit($k) { return isset($_POST[$k]); }
    public static function getShopDomainSsl($ssl = false) { return 'shop.test'; }
    public static function displayPrice($v) { return number_format($v, 2) . ' €'; }
}
function pSQL($s, $htmlOK = false) { return addslashes((string) $s); }
class Db
{
    const INSERT = 0; const REPLACE = 1; const INSERT_IGNORE = 2;
    public static $fail = false;
    public static $log = [];
    private static $instance;
    public static function getInstance() { return self::$instance ??= new self(); }
    private function hit($what = '')
    {
        self::$log[] = $what;
        if (self::$fail) {
            throw new RuntimeException('Database unavailable (simulated)');
        }
    }
    public static $inserted = [];
    public function insert($t, $d, $n = false, $c = true, $type = 0, $p = true) { self::$inserted[$t] = $d; $this->hit($t); return true; }
    public function update($t, $d, $w = '', $l = 0, $n = false, $c = false) { $this->hit($t); return true; }
    public function execute($q) { $this->hit($q); return true; }
    public function getValue($q) { $this->hit($q); return false; }
    public function getRow($q) { $this->hit($q); return []; }
    public function executeS($q) { $this->hit($q); return []; }
}
class FakeCookie
{
    public $vars = [];
    public function __get($k) { return $this->vars[$k] ?? null; }
    public function __set($k, $v) { $this->vars[$k] = $v; }
    public function __isset($k) { return isset($this->vars[$k]); }
    public function write() { return true; }
}
class Context
{
    public $cookie;
    public $cart = null;
    public $controller = 'index';
    public $link;
    private static $instance;
    public static function getContext() { return self::$instance ??= new self(); }
}

require __DIR__ . '/../analyst_dimension/analyst_dimension.php';

$failures = 0;
$check = function (string $name, bool $ok) use (&$failures) {
    echo ($ok ? 'ok:   ' : 'FAIL: ') . $name . "\n";
    if (!$ok) { $failures++; }
};
$run = function (callable $fn) {
    try { $fn(); return true; } catch (Throwable $e) { echo '      exception: ' . $e->getMessage() . "\n"; return false; }
};
$visit = function (array $get) {
    $_GET = $get;
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
    $_SERVER['REQUEST_URI'] = '/?' . http_build_query($get);
    Context::getContext()->cookie = new FakeCookie();
};
$written = function (string $needle): bool {
    foreach (Db::$log as $q) {
        if (is_string($q) && strpos($q, $needle) !== false) { return true; }
    }
    return false;
};

$module = new Analyst_Dimension();
$ctx = Context::getContext();

Db::$fail = false; Db::$log = [];
$visit(['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'verano', 'utm_content' => 'anuncio1']);
$check('Meta visit: no exception', $run(fn() => $module->hookDisplayHeader([])));
$check('Meta visit: visit stored', in_array('analyst_dimension_visit', Db::$log, true));

Db::$log = [];
$visit(['utm_source' => 'google', 'utm_medium' => 'cpc']);
$module->hookDisplayHeader([]);
$check('non-Meta visit: nothing stored', Db::$log === []);

Db::$fail = true; Db::$log = [];
$visit(['fbclid' => 'abc']);
$check('Meta visit, DB down: no exception', $run(fn() => $module->hookDisplayHeader([])));
Db::$fail = false;

Db::$log = [];
$visit(['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'verano']);
$module->hookDisplayHeader([]);
$ctx->cart = (object) ['id' => 55];
$module->hookDisplayHeader([]);
$check('cart linked to Meta visit', in_array('analyst_dimension_cart', Db::$log, true));
$ctx->cart = null;

Db::$log = [];
$ctx->cookie = new FakeCookie(); // no cookie at all: gateway callback
$order = new Order();
$order->id_cart = 55;
$check('order without cookie: no exception', $run(fn() => $module->hookActionValidateOrder(['order' => $order, 'cart' => (object) ['id' => 55]])));
$check('order without cookie: cart lookup performed', $written('analyst_dimension_cart'));

Db::$log = [];
$visit(['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'verano']);
$module->hookDisplayHeader([]);
Db::$log = [];
$module->hookActionValidateOrder(['order' => new Order()]);
$check('Meta order: recorded', in_array('analyst_dimension_order', Db::$log, true));

Db::$log = [];
$visit(['utm_source' => 'google']);
$module->hookDisplayHeader([]);
Db::$log = [];
$module->hookActionValidateOrder(['order' => new Order()]);
$check('non-Meta order: not recorded', !in_array('analyst_dimension_order', Db::$log, true));

Db::$fail = true;
$check('order, DB down: no exception reaches checkout', $run(fn() => $module->hookActionValidateOrder(['order' => new Order()])));

// 12. Journey: Google Ads click, then a Meta click, then the order.
Db::$fail = false; Db::$log = []; Db::$inserted = [];
$ctx->cookie = new FakeCookie();
$visit(['gclid' => 'abc']);
$module->hookDisplayHeader([]);
$_GET = ['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'retargeting'];
$module->hookDisplayHeader([]);
$module->hookActionValidateOrder(['order' => new Order()]);
$row = Db::$inserted['analyst_dimension_order'] ?? [];
$check('journey stored as google_ads > meta_ads', ($row['journey'] ?? '') === 'google_ads > meta_ads');

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
