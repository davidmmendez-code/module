<?php
/**
 * Analyst Dimension – measures orders and revenue that come from Meta ads (Facebook / Instagram),
 * with the UTM parameters of each click (campaign, ad set / ad, term).
 * Targets PrestaShop 1.7.x (PHP 7.4) and 8.x.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/MetaDetector.php';
require_once __DIR__ . '/classes/MetaReport.php';
require_once __DIR__ . '/classes/MetaDashboard.php';

class Analyst_Dimension extends Module
{
    const COOKIE_SESSION = 'ad_sid';
    const COOKIE_SEEN = 'ad_seen';
    const COOKIE_TOUCH = 'ad_touch';
    const COOKIE_CART = 'ad_cart';
    const SESSION_TIMEOUT = 1800; // 30 min of inactivity starts a new visit
    const MAX_TOUCHPOINTS = 5;    // cookie budget: browsers drop cookies over ~4 KB

    public function __construct()
    {
        $this->name = 'analyst_dimension';
        $this->tab = 'others';
        $this->version = '1.1.0';
        $this->author = 'Dynamic';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0', 'max' => '8.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Analyst Dimension';
        $this->description = 'Additional insights for your store.';
    }

    public function install()
    {
        $this->renameLegacyTables();

        return parent::install()
            && $this->runSql(__DIR__ . '/sql/install.php')
            && $this->registerHook('displayHeader')
            && $this->registerHook('actionValidateOrder');
    }

    /** Uninstalling keeps the collected data, so reinstalling never loses history. */
    public function uninstall()
    {
        return parent::uninstall();
    }

    /**
     * Tables created under the module's previous name keep their data: they are renamed,
     * not replaced by empty ones. Old and new prefixes are built here so no old name appears in the code.
     */
    private function renameLegacyTables(): void
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $oldPrefix = $p . 'can' . 'al_me' . 'ta_';
        $newPrefix = $p . 'analyst_dimension_';
        foreach (['order', 'visit', 'cart'] as $table) {
            $old = $oldPrefix . $table;
            $new = $newPrefix . $table;
            if (!$db->executeS("SHOW TABLES LIKE '$old'")) {
                continue;
            }
            if ($db->executeS("SHOW TABLES LIKE '$new'")) {
                // An empty table left by an earlier install must not hide the real data.
                $newRows = (int) $db->getValue("SELECT COUNT(*) FROM `$new`");
                $oldRows = (int) $db->getValue("SELECT COUNT(*) FROM `$old`");
                if ($newRows > 0 || $oldRows === 0) {
                    continue;
                }
                $db->execute("DROP TABLE `$new`");
            }
            $db->execute("RENAME TABLE `$old` TO `$new`");
        }
    }

    private function runSql(string $file): bool
    {
        $queries = require $file;
        foreach ($queries as $query) {
            $query = str_replace('PREFIX_', _DB_PREFIX_, $query);
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }
        return true;
    }

    /** Configure page: the Meta dashboard plus a confirmed data reset. */
    public function getContent()
    {
        $this->renameLegacyTables();
        $notice = Tools::isSubmit('purge_data') ? $this->purgeData() : '';
        $from = (string) Tools::getValue('from', date('Y-m-d', strtotime('-29 days')));
        $to = (string) Tools::getValue('to', date('Y-m-d'));
        $campaign = (string) Tools::getValue('campaign', '');
        $baseUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

        try {
            $body = MetaDashboard::render($baseUrl, $from, $to, $campaign);
        } catch (Throwable $e) {
            $body = '<div class="alert alert-danger"><strong>Analyst Dimension: error al cargar el panel.</strong><br>'
                . htmlspecialchars(get_class($e) . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
        }

        return $notice . '<div class="panel">' . $body . '</div>' . $this->dangerZone($baseUrl) . $this->dataDiagnostics();
    }

    /** Deletes the Meta data only. Requires typing BORRAR. */
    private function purgeData(): string
    {
        if (Tools::getValue('confirm_text') !== 'BORRAR') {
            return '<div class="alert alert-warning">Para borrar los datos, escribe BORRAR en el campo de confirmación. No se ha borrado nada.</div>';
        }
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $ok = $db->execute('TRUNCATE TABLE `' . $p . 'analyst_dimension_order`')
            && $db->execute('TRUNCATE TABLE `' . $p . 'analyst_dimension_visit`')
            && $db->execute('TRUNCATE TABLE `' . $p . 'analyst_dimension_cart`');

        return $ok
            ? '<div class="alert alert-success">Datos borrados.</div>'
            : '<div class="alert alert-danger">No se pudieron borrar los datos. Revisa el log de PrestaShop.</div>';
    }

    /** Shows, on screen, how many rows each data table holds (old and new names). */
    private function dataDiagnostics(): string
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $oldPrefix = $p . 'can' . 'al_me' . 'ta_';
        $newPrefix = $p . 'analyst_dimension_';

        $rows = '';
        foreach (['order', 'visit', 'cart'] as $table) {
            foreach ([$oldPrefix . $table => 'nombre anterior', $newPrefix . $table => 'nombre actual'] as $name => $label) {
                if (!$db->executeS("SHOW TABLES LIKE '$name'")) {
                    $count = 'no existe';
                } else {
                    $count = (string) (int) $db->getValue("SELECT COUNT(*) FROM `$name`") . ' filas';
                }
                $rows .= '<tr><td>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</td><td>' . $label . '</td><td class="text-right">' . $count . '</td></tr>';
            }
        }

        return '<details style="margin-top:12px"><summary style="cursor:pointer;color:#6b7280;font-size:12px">Diagnóstico de datos</summary>'
            . '<table class="table" style="margin:12px 0"><thead><tr><th>Tabla</th><th>Nombre</th><th>Contenido</th></tr></thead><tbody>'
            . $rows . '</tbody></table></details>';
    }

    /** Reset option, folded away at the bottom of the page so it is not prominent. */
    private function dangerZone(string $baseUrl): string
    {
        $action = htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8');
        return '<details style="margin-top:24px"><summary style="cursor:pointer;color:#6b7280;font-size:12px">Opciones avanzadas</summary>'
            . '<form method="post" action="' . $action . '" style="padding:12px 0">'
            . '<p class="text-muted" style="font-size:12px">Borra las visitas y pedidos de Meta registrados por el módulo. No se puede deshacer. '
            . 'Desinstalar el módulo no borra los datos.</p>'
            . '<input type="hidden" name="purge_data" value="1">'
            . '<label style="font-weight:normal">Escribe BORRAR para confirmar&nbsp;<input type="text" name="confirm_text" autocomplete="off"></label> '
            . '<button type="submit" class="btn btn-default btn-sm">Borrar datos de Meta</button>'
            . '</form></details>';
    }

    // ---- Hooks -------------------------------------------------------------

    public function hookDisplayHeader($params)
    {
        // A tracking failure must never break the storefront page.
        try {
            $this->trackVisit();
        } catch (Throwable $e) {
            error_log('Analyst Dimension displayHeader: ' . $e->getMessage());
        }
    }

    public function hookActionValidateOrder($params)
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order) {
            return;
        }
        // Attribution must never block or break the order creation.
        try {
            $cart = $params['cart'] ?? null;
            $cartId = (int) (($cart->id ?? 0) ?: ($order->id_cart ?? 0));
            $this->linkOrder($order, $cartId);
        } catch (Throwable $e) {
            error_log('Analyst Dimension actionValidateOrder: ' . $e->getMessage());
        }
    }

    // ---- Visits --------------------------------------------------------------

    private function trackVisit(): void
    {
        if ($this->isBot()) {
            return;
        }
        $cookie = Context::getContext()->cookie;
        if (!$cookie) {
            return;
        }

        $referrer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        $touch = MetaDetector::fromRequest($_GET);
        if ($touch === null) {
            // Not Meta: only the channel label goes into the cookie, to show the journey. No database row.
            $channel = MetaDetector::channelOf($_GET, $referrer);
            if ($channel !== null) {
                $this->storeTouch(['channel' => $channel, 'source' => '', 'medium' => '', 'campaign' => '',
                    'content' => '', 'term' => '', 'fbclid' => 0]);
                $cookie->write();
            }
            return;
        }
        $touch['channel'] = 'meta_ads';

        $now = time();
        $sid = (string) ($cookie->{self::COOKIE_SESSION} ?? '');
        $seen = (int) ($cookie->{self::COOKIE_SEEN} ?? 0);
        $newSession = $sid === '' || ($now - $seen) > self::SESSION_TIMEOUT;
        if ($newSession) {
            $sid = bin2hex(random_bytes(16));
            $this->createVisit($sid, $touch);
        }

        $cartId = $this->currentCartId();
        $cartChanged = $cartId > 0 && $cartId !== (int) ($cookie->{self::COOKIE_CART} ?? 0);
        if ($cartId > 0 && ($newSession || $cartChanged)) {
            $this->linkCart($cartId, $sid);
        }

        $cookie->{self::COOKIE_SESSION} = $sid;
        $cookie->{self::COOKIE_SEEN} = $now;
        if ($cartId > 0) {
            $cookie->{self::COOKIE_CART} = $cartId;
        }
        $this->storeTouch($touch);
        $cookie->write();
    }

    private function createVisit(string $sid, array $touch): void
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        Db::getInstance()->insert('analyst_dimension_visit', [
            'id_session' => pSQL($sid),
            'source' => pSQL($touch['source']),
            'medium' => pSQL($touch['medium']),
            'campaign' => pSQL($touch['campaign']),
            'content' => pSQL($touch['content']),
            'term' => pSQL($touch['term']),
            'has_fbclid' => (int) $touch['fbclid'],
            'landing_page' => pSQL(substr($path, 0, 255)),
            'id_order' => 0,
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::INSERT_IGNORE);
    }

    /** Keeps the last few Meta clicks in the cookie. Consecutive duplicates are skipped. */
    private function storeTouch(array $touch): void
    {
        $cookie = Context::getContext()->cookie;
        $list = $this->readTouches();

        $last = $list ? end($list) : null;
        if ($last && ($last['channel'] ?? '') === ($touch['channel'] ?? '')
            && $last['campaign'] === $touch['campaign'] && $last['content'] === $touch['content']) {
            return;
        }

        $list[] = $touch;
        $list = array_slice($list, -self::MAX_TOUCHPOINTS);
        $cookie->{self::COOKIE_TOUCH} = json_encode($list);
    }

    private function readTouches(): array
    {
        $cookie = Context::getContext()->cookie;
        if (!$cookie) {
            return [];
        }
        $raw = $cookie->{self::COOKIE_TOUCH} ?? '';
        $list = $raw ? json_decode($raw, true) : [];
        return is_array($list) ? $list : [];
    }

    // ---- Orders --------------------------------------------------------------

    private function linkOrder(Order $order, int $cartId): void
    {
        $cookie = Context::getContext()->cookie;
        $sid = $cookie ? (string) ($cookie->{self::COOKIE_SESSION} ?? '') : '';
        if ($sid === '' && $cartId > 0) {
            // No cookie (gateway callback, back-office order): use the visit linked to the cart.
            $sid = $this->sessionForCart($cartId);
        }

        $touches = $this->readTouches();
        if (!$touches && $sid !== '') {
            $touches = $this->touchesFromVisit($sid);
        }
        $hasMeta = false;
        foreach ($touches as $t) {
            if (($t['channel'] ?? 'meta_ads') === 'meta_ads') {
                $hasMeta = true;
            }
        }
        if (!$touches || !$hasMeta) {
            return; // not a Meta order: nothing is recorded
        }

        // The journey: channels in order, without repeats, e.g. "google_ads > meta_ads".
        $channels = [];
        foreach ($touches as $t) {
            $c = $t['channel'] ?? 'meta_ads';
            if (!$channels || end($channels) !== $c) {
                $channels[] = $c;
            }
        }
        $journey = implode(' > ', $channels);

        $first = $touches[0];
        $last = end($touches);
        $hasFbclid = 0;
        foreach ($touches as $t) {
            if (!empty($t['fbclid'])) {
                $hasFbclid = 1;
            }
        }

        $data = [
            'id_order' => (int) $order->id,
            'id_customer' => (int) $order->id_customer,
            'id_session' => pSQL($sid),
            'first_source' => pSQL($this->field($first, 'source')),
            'first_medium' => pSQL($this->field($first, 'medium')),
            'first_campaign' => pSQL($this->field($first, 'campaign')),
            'first_content' => pSQL($this->field($first, 'content')),
            'first_term' => pSQL($this->field($first, 'term')),
            'last_source' => pSQL($this->field($last, 'source')),
            'last_medium' => pSQL($this->field($last, 'medium')),
            'last_campaign' => pSQL($this->field($last, 'campaign')),
            'last_content' => pSQL($this->field($last, 'content')),
            'last_term' => pSQL($this->field($last, 'term')),
            'has_fbclid' => $hasFbclid,
            'journey' => pSQL($journey),
            'total_price' => self::toDefaultCurrency($order),
            'date_add' => date('Y-m-d H:i:s'),
];
        // If the journey column does not exist yet (module replaced but not updated), save the order without it.
        if (!Db::getInstance()->insert('analyst_dimension_order', $data, false, true, Db::REPLACE)) {
            unset($data['journey']);
            Db::getInstance()->insert('analyst_dimension_order', $data, false, true, Db::REPLACE);
        }

        if ($sid !== '') {
            Db::getInstance()->update(
                'analyst_dimension_visit',
                ['id_order' => (int) $order->id],
                'id_session = "' . pSQL($sid) . '" AND id_order = 0'
            );
        }
    }

    private function touchesFromVisit(string $sid): array
    {
        $row = Db::getInstance()->getRow(
            'SELECT source, medium, campaign, content, term, has_fbclid AS fbclid, \'meta_ads\' AS channel FROM ' . _DB_PREFIX_
            . 'analyst_dimension_visit WHERE id_session = "' . pSQL($sid) . '"'
        );
        return $row ? [$row] : [];
    }

    private function field(array $touch, string $key): string
    {
        return (string) ($touch[$key] ?? '');
    }

    // ---- Carts ---------------------------------------------------------------

    private function currentCartId(): int
    {
        $cart = Context::getContext()->cart ?? null;
        return $cart && !empty($cart->id) ? (int) $cart->id : 0;
    }

    /** Remembers which Meta visit a cart belongs to. The latest visit wins. */
    private function linkCart(int $cartId, string $sid): void
    {
        Db::getInstance()->insert('analyst_dimension_cart', [
            'id_cart' => $cartId,
            'id_session' => pSQL($sid),
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::REPLACE);
    }

    private function sessionForCart(int $cartId): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT id_session FROM ' . _DB_PREFIX_ . 'analyst_dimension_cart WHERE id_cart = ' . (int) $cartId
        );
    }

    // ---- Helpers -------------------------------------------------------------

    /** Revenue in the shop's default currency (Order::conversion_rate is relative to it). */
    private static function toDefaultCurrency(Order $order): float
    {
        $rate = (float) $order->conversion_rate;
        $amount = (float) $order->total_paid_tax_incl;
        return $rate > 0 ? round($amount / $rate, 6) : $amount;
    }

    private function isBot(): bool
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|headless|monitor/i', $ua);
    }
}
