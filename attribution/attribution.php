<?php
/**
 * Attribution – tracks visits (sessions), their acquisition channel and the orders they produce.
 * Target: PrestaShop 8.x (PS 1.7 adaptation to follow).
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/AttributionChannelClassifier.php';
require_once __DIR__ . '/classes/AttributionReport.php';
require_once __DIR__ . '/classes/AttributionDashboardData.php';
require_once __DIR__ . '/classes/AttributionDashboard.php';
require_once __DIR__ . '/classes/AttributionOrderRules.php';

class Attribution extends Module
{
    const COOKIE_TOUCH = 'attr_touch';
    const COOKIE_SESSION = 'attr_sid';
    const COOKIE_SESSION_SEEN = 'attr_sid_seen';
    const COOKIE_CART = 'attr_cart';
    const SESSION_TIMEOUT = 1800; // 30 min of inactivity starts a new visit
    const MAX_TOUCHPOINTS = 5; // cookie budget: browsers drop cookies over ~4 KB
    const TAB_CLASS = 'AdminAttribution';

    public function __construct()
    {
        $this->name = 'attribution';
        $this->tab = 'analytics_stats';
        $this->version = '0.3.1';
        $this->author = 'TBD';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0', 'max' => '8.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('Attribution', [], 'Modules.Attribution.Admin');
        $this->description = $this->trans('Tracks traffic sources, visits and conversions.', [], 'Modules.Attribution.Admin');
    }

    public function install()
    {
        return parent::install()
            && $this->runSql(__DIR__ . '/sql/install.php')
            && $this->registerHook('displayHeader')
            && $this->registerHook('actionValidateOrder')
            && $this->registerHook('actionOrderStatusPostUpdate');
    }

    /**
     * Uninstalling keeps the collected data, so reinstalling or upgrading never loses history.
     * Tables are not dropped here.
     */
    public function uninstall()
    {
        return $this->uninstallTab() && parent::uninstall();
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

    /**
     * Module configuration page (Módulos → Configurar). Shows the attribution panel.
     */
    public function getContent()
    {
        // Make sure the schema is up to date even if the module was replaced but not updated.
        $this->ensureValidColumn();

        $notice = Tools::isSubmit('purge_data') ? $this->purgeData() : '';
        if (Tools::isSubmit('recover_sources')) {
            $notice = $this->recoverSources();
        }

        return $notice . $this->renderConfigure() . $this->dangerZone();
    }

    private function renderConfigure()
    {
        $title = '<div class="panel-heading">Attribution</div>';
        try {
            $from = (string) Tools::getValue('from', date('Y-m-d', strtotime('-30 days')));
            $to = (string) Tools::getValue('to', date('Y-m-d'));
            $formAction = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

            return '<div class="panel">' . $title . AttributionDashboard::render($formAction, $from, $to, (string) Tools::getValue('model', 'last'), (string) Tools::getValue('ch', ''), (string) Tools::getValue('money', 'iva')) . '</div>';
        } catch (Throwable $e) {
            // Show the real reason instead of a generic 500 page.
            return '<div class="alert alert-danger"><strong>Attribution: error al cargar el panel.</strong><br>'
                . htmlspecialchars(get_class($e) . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8')
                . '<br><small>' . htmlspecialchars(basename($e->getFile()) . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8')
                . '</small></div>';
        }
    }

    /** Adds the "valid" column (version 0.3.0) when it is missing. Idempotent: no data is removed. */
    private function ensureValidColumn(): void
    {
        $db = Db::getInstance();
        if (!$db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'attribution_order` LIKE \'valid\'')) {
            require_once __DIR__ . '/upgrade/upgrade-0.3.0.php';
            upgrade_module_0_3_0($this);
        }
        require_once __DIR__ . '/upgrade/upgrade-0.3.1.php';
        upgrade_module_0_3_1($this);
        $this->syncValidMarks();
    }

    /**
     * Recalculates the "valid" mark of every recorded order from the shop's current order state,
     * so an order whose state changed without the status hook is still counted correctly.
     */
    private function syncValidMarks(): void
    {
        $p = _DB_PREFIX_;
        $states = implode(',', self::countableStates());
        if ($states === '') {
            return;
        }
        Db::getInstance()->execute(
            "UPDATE `{$p}attribution_order` a
             INNER JOIN `{$p}orders` o ON o.id_order = a.id_order
             LEFT JOIN `{$p}customer` c ON c.id_customer = o.id_customer
             SET a.valid = CASE
                 WHEN o.current_state IN ($states)
                  AND NOT (CONCAT(c.firstname, ' ', c.lastname) REGEXP '(^|[^[:alpha:]])test([^[:alpha:]]|$)')
                 THEN 1 ELSE 0 END"
        );

        // Countable shop orders the module never recorded: add them so the totals match the shop.
        // Their origin is unknown, so they show as "no visit" (channel sin_sesion).
        Db::getInstance()->execute(
            "INSERT IGNORE INTO `{$p}attribution_order`
                (id_order, id_customer, id_session, first_channel, last_channel, touchpoints, total_price, total_excl, products_excl, valid, date_add)
             SELECT o.id_order, o.id_customer, '', 'direct', 'direct', '[]',
                    ROUND(o.total_paid_tax_incl / CASE WHEN o.conversion_rate > 0 THEN o.conversion_rate ELSE 1 END, 6),
                    ROUND(o.total_paid_tax_excl / CASE WHEN o.conversion_rate > 0 THEN o.conversion_rate ELSE 1 END, 6),
                    ROUND((o.total_paid_tax_excl - o.total_shipping_tax_excl) / CASE WHEN o.conversion_rate > 0 THEN o.conversion_rate ELSE 1 END, 6),
                    CASE WHEN o.current_state IN ($states)
                          AND NOT (CONCAT(c.firstname, ' ', c.lastname) REGEXP '(^|[^[:alpha:]])test([^[:alpha:]]|$)')
                         THEN 1 ELSE 0 END,
                    o.date_add
             FROM `{$p}orders` o
             LEFT JOIN `{$p}attribution_order` a ON a.id_order = o.id_order
             LEFT JOIN `{$p}customer` c ON c.id_customer = o.id_customer
             WHERE a.id_order IS NULL AND o.current_state IN ($states)"
        );
    }

    /** Deletes every recorded visit and order. Only runs when the user typed BORRAR. */
    private function purgeData(): string
    {
        if (Tools::getValue('confirm_text') !== 'BORRAR') {
            return '<div class="alert alert-warning">Para borrar los datos, escribe BORRAR en el campo de confirmación. No se ha borrado nada.</div>';
        }

        $db = Db::getInstance();
        $ok = $db->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'attribution_order`')
            && $db->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'attribution_session`');

        return $ok
            ? '<div class="alert alert-success">Datos borrados. El historial empieza de cero.</div>'
            : '<div class="alert alert-danger">No se pudieron borrar los datos. Revisa el log de PrestaShop.</div>';
    }

    /**
     * Fills the origin of orders that have no visit, from PrestaShop's own connection log
     * (Fuentes). Only orders still without an origin are touched, so it can be run again.
     */
    private function recoverSources(): string
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        $shopDomain = (string) Tools::getShopDomainSsl(false);
        $ownHost = (string) (parse_url($shopDomain, PHP_URL_HOST) ?: $shopDomain);

        $orders = $db->executeS(
            "SELECT a.id_order, a.date_add, o.id_customer FROM `{$p}attribution_order` a
             INNER JOIN `{$p}orders` o ON o.id_order = a.id_order
             WHERE a.id_session = '' AND a.touchpoints = '[]'"
        ) ?: [];

        $recovered = 0;
        foreach ($orders as $o) {
            $when = pSQL($o['date_add']);
            $sources = $db->executeS(
                "SELECT cs.http_referer, cs.request_uri
                 FROM `{$p}connections_source` cs
                 INNER JOIN `{$p}connections` c ON c.id_connections = cs.id_connections
                 INNER JOIN `{$p}guest` g ON g.id_guest = c.id_guest
                 WHERE g.id_customer = " . (int) $o['id_customer'] . "
                   AND cs.date_add <= '$when'
                   AND cs.date_add >= DATE_SUB('$when', INTERVAL 30 DAY)
                 ORDER BY cs.date_add ASC"
            ) ?: [];

            $touches = [];
            foreach ($sources as $src) {
                $query = [];
                parse_str((string) parse_url((string) $src['request_uri'], PHP_URL_QUERY), $query);
                $touch = AttributionChannelClassifier::fromRequest($query, (string) $src['http_referer'], $ownHost);
                if ($touch === null) {
                    continue;
                }
                $last = $touches ? end($touches) : null;
                if ($last && $last['channel'] === $touch['channel'] && $last['campaign'] === $touch['campaign']) {
                    continue;
                }
                $touches[] = $touch;
            }
            if (!$touches) {
                continue;
            }

            $first = $touches[0];
            $lastTouch = end($touches);
            $db->execute(
                "UPDATE `{$p}attribution_order` SET
                    first_channel = '" . pSQL($first['channel']) . "',
                    first_source = '" . pSQL($first['source']) . "',
                    first_medium = '" . pSQL($first['medium']) . "',
                    first_campaign = '" . pSQL($first['campaign']) . "',
                    last_channel = '" . pSQL($lastTouch['channel']) . "',
                    last_source = '" . pSQL($lastTouch['source']) . "',
                    last_medium = '" . pSQL($lastTouch['medium']) . "',
                    last_campaign = '" . pSQL($lastTouch['campaign']) . "',
                    touchpoints = '" . pSQL(json_encode($touches)) . "'
                 WHERE id_order = " . (int) $o['id_order']
            );
            $recovered++;
        }

        return '<div class="alert alert-success">Orígenes recuperados: ' . (int) $recovered
            . ' de ' . count($orders) . ' pedidos sin origen.</div>';
    }

    /** Reset option, folded away at the bottom of the page so it is not prominent. */
    private function dangerZone(): string
    {
        $action = htmlspecialchars($this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]), ENT_QUOTES, 'UTF-8');

        return '<details style="margin-top:24px"><summary style="cursor:pointer;color:#6b7280;font-size:12px">Opciones avanzadas</summary>'
            . '<form method="post" action="' . $action . '" style="padding:12px 0">'
            . '<p style="font-size:12px;color:#6b7280">Borra todas las visitas y pedidos registrados por el módulo. No se puede deshacer. '
            . 'Desinstalar el módulo no borra los datos.</p>'
            . '<input type="hidden" name="purge_data" value="1">'
            . '<label style="font-weight:normal">Escribe BORRAR para confirmar&nbsp;<input type="text" name="confirm_text" autocomplete="off"></label> '
            . '<button type="submit" class="btn btn-default btn-sm">Borrar todos los datos</button>'
            . '</form>'
            . '<form method="post" action="' . $action . '" style="padding:0 0 12px">'
            . '<p style="font-size:12px;color:#6b7280">Busca el origen de los pedidos sin visita en las conexiones registradas por PrestaShop (pestaña Fuentes), de los 30 días anteriores a cada compra.</p>'
            . '<input type="hidden" name="recover_sources" value="1">'
            . '<button type="submit" class="btn btn-default btn-sm">Recuperar orígenes</button>'
            . '</form></details>';
    }

    /** Removes the Stats menu entry created by v0.2.0 (kept so uninstall cleans it up). */
    private function uninstallTab(): bool
    {
        $id = (int) Tab::getIdFromClassName(self::TAB_CLASS);
        if (!$id) {
            return true;
        }
        return (bool) (new Tab($id))->delete();
    }

    /**
     * Runs on every front-office page. Starts a new visit when there is none
     * (or the last one timed out) and records campaign touchpoints.
     */
    public function hookDisplayHeader($params)
    {
        // A tracking failure must never break the storefront page.
        try {
            $this->trackVisit();
        } catch (Throwable $e) {
            error_log('Attribution displayHeader: ' . $e->getMessage());
        }
    }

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
        // getShopDomainSsl(false) returns a bare host (no scheme), so parse_url() alone would return null.
        $shopDomain = (string) Tools::getShopDomainSsl(false);
        $ownHost = (string) (parse_url($shopDomain, PHP_URL_HOST) ?: $shopDomain);
        $now = time();

        $touch = AttributionChannelClassifier::fromRequest($_GET, $referrer, $ownHost);

        $sid = (string) ($cookie->{self::COOKIE_SESSION} ?? '');
        $seen = (int) ($cookie->{self::COOKIE_SESSION_SEEN} ?? 0);
        $newSession = $sid === '' || ($now - $seen) > self::SESSION_TIMEOUT;
        if ($newSession) {
            $sid = bin2hex(random_bytes(16));
            $this->createSession($sid, $touch, $referrer);
        }

        // Link the current cart to this visit, so the order can be matched even without the cookie.
        $cartId = $this->currentCartId();
        $cartChanged = $cartId > 0 && $cartId !== (int) ($cookie->{self::COOKIE_CART} ?? 0);
        if ($cartId > 0 && ($newSession || $cartChanged)) {
            $this->linkCart($cartId, $sid);
        }

        // Write the cookie only when something changed, refreshing the activity time at most once a minute.
        if ($newSession || $touch !== null || $cartChanged || ($now - $seen) >= 60) {
            $cookie->{self::COOKIE_SESSION} = $sid;
            $cookie->{self::COOKIE_SESSION_SEEN} = $now;
            if ($cartId > 0) {
                $cookie->{self::COOKIE_CART} = $cartId;
            }

            if ($touch !== null) {
                $this->storeTouchpoint($touch);
            }

            $cookie->write();
        }
    }

    /**
     * Links the visit and its attribution to the new order.
     */
    public function hookActionValidateOrder($params)
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order) {
            return;
        }

        // Attribution must never block or break the order creation.
        try {
            // PrestaShop passes the cart; payment callbacks and back-office orders carry no cookie.
            $cartId = (int) (($params['cart']->id ?? null) ?: ($order->id_cart ?? 0));
            $this->linkOrder($order, $cartId);
        } catch (Throwable $e) {
            error_log('Attribution actionValidateOrder: ' . $e->getMessage());
        }
    }

    private function linkOrder(Order $order, int $cartId): void
    {
        $cookie = Context::getContext()->cookie;
        $sid = $cookie ? (string) ($cookie->{self::COOKIE_SESSION} ?? '') : '';
        if ($sid === '' && $cartId > 0) {
            // No cookie (gateway callback, back-office order): use the visit that was linked to the cart.
            $sid = $this->sessionForCart($cartId);
        }
        $touchpoints = $this->readTouchpoints();
        if (!$touchpoints && $sid !== '') {
            $touchpoints = $this->touchpointFromSession($sid);
        }
        $first = $touchpoints[0] ?? null;
        $last = $touchpoints ? end($touchpoints) : null;

        $data = [
            'id_order' => (int) $order->id,
            'id_customer' => (int) $order->id_customer,
            'id_session' => pSQL($sid),
            'first_channel' => pSQL($first['channel'] ?? 'direct'),
            'first_source' => pSQL($first['source'] ?? ''),
            'first_medium' => pSQL($first['medium'] ?? ''),
            'first_campaign' => pSQL($first['campaign'] ?? ''),
            'last_channel' => pSQL($last['channel'] ?? 'direct'),
            'last_source' => pSQL($last['source'] ?? ''),
            'last_medium' => pSQL($last['medium'] ?? ''),
            'last_campaign' => pSQL($last['campaign'] ?? ''),
            'touchpoints' => pSQL(json_encode($touchpoints), true),
            'total_price' => self::toDefaultCurrency($order),
            'total_excl' => self::amountInDefault($order, (float) $order->total_paid_tax_excl),
            'products_excl' => self::amountInDefault($order, (float) $order->total_paid_tax_excl - (float) $order->total_shipping_tax_excl),
            'valid' => self::isOrderCountable($order) ? 1 : 0,
            'date_add' => date('Y-m-d H:i:s'),
];
        // If the valid column does not exist yet (module replaced but not updated), save without it.
        if (!Db::getInstance()->insert('attribution_order', $data, false, true, Db::REPLACE)) {
            foreach (['valid', 'total_excl', 'products_excl'] as $newColumn) {
                unset($data[$newColumn]);
            }
            Db::getInstance()->insert('attribution_order', $data, false, true, Db::REPLACE);
        }

        if ($sid !== '') {
            // Only the first order of a visit is linked to that visit.
            Db::getInstance()->update(
                'attribution_session',
                ['id_order' => (int) $order->id],
                'id_session = "' . pSQL($sid) . '" AND id_order = 0'
            );
        }
    }

    private function currentCartId(): int
    {
        $cart = Context::getContext()->cart ?? null;
        return $cart && !empty($cart->id) ? (int) $cart->id : 0;
    }

    /** Remembers which visit a cart belongs to. The latest visit wins. */
    private function linkCart(int $cartId, string $sid): void
    {
        Db::getInstance()->insert('attribution_cart', [
            'id_cart' => $cartId,
            'id_session' => pSQL($sid),
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::REPLACE);
    }

    private function sessionForCart(int $cartId): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT id_session FROM ' . _DB_PREFIX_ . 'attribution_cart WHERE id_cart = ' . (int) $cartId
        );
    }

    /** One touchpoint built from the visit row, used when the cookie history is missing. */
    private function touchpointFromSession(string $sid): array
    {
        $row = Db::getInstance()->getRow(
            'SELECT channel, source, medium, campaign FROM ' . _DB_PREFIX_ . 'attribution_session WHERE id_session = "' . pSQL($sid) . '"'
        );
        return $row ? [$row] : [];
    }

    /** Revenue in the shop's default currency (Order::conversion_rate is relative to it). */
    private static function toDefaultCurrency(Order $order): float
    {
        return self::amountInDefault($order, (float) $order->total_paid_tax_incl);
    }

    private static function amountInDefault(Order $order, float $amount): float
    {
        $rate = (float) $order->conversion_rate;
        return $rate > 0 ? round($amount / $rate, 6) : $amount;
    }

    /** Order states that count as sales (paid, preparing, shipped, delivered). */
    private static function countableStates(): array
    {
        return array_map('intval', [
            Configuration::get('PS_OS_PAYMENT'),
            Configuration::get('PS_OS_PREPARATION'),
            Configuration::get('PS_OS_SHIPPING'),
            Configuration::get('PS_OS_DELIVERED'),
        ]);
    }

    private static function isOrderCountable(Order $order): bool
    {
        $customer = new Customer((int) $order->id_customer);
        return AttributionOrderRules::isCountable(
            (int) $order->current_state,
            self::countableStates(),
            (string) $customer->firstname,
            (string) $customer->lastname
        );
    }

    /** Keeps the "countable" mark in sync when the order changes state (paid, shipped, cancelled, refunded). */
    public function hookActionOrderStatusPostUpdate($params)
    {
        try {
            $idOrder = (int) ($params['id_order'] ?? 0);
            $newState = $params['newOrderStatus'] ?? null;
            if ($idOrder <= 0 || !$newState) {
                return;
            }
            $order = new Order($idOrder);
            $customer = new Customer((int) $order->id_customer);
            $valid = AttributionOrderRules::isCountable(
                (int) $newState->id,
                self::countableStates(),
                (string) $customer->firstname,
                (string) $customer->lastname
            ) ? 1 : 0;
            Db::getInstance()->update('attribution_order', ['valid' => $valid], 'id_order = ' . $idOrder);
        } catch (Throwable $e) {
            error_log('Attribution actionOrderStatusPostUpdate: ' . $e->getMessage());
        }
    }

    private function createSession(string $sid, ?array $touch, string $referrer): void
    {
        Db::getInstance()->insert('attribution_session', [
            'id_session' => pSQL($sid),
            'channel' => pSQL($touch['channel'] ?? 'direct'),
            'source' => pSQL($touch['source'] ?? ''),
            'medium' => pSQL($touch['medium'] ?? ''),
            'campaign' => pSQL($touch['campaign'] ?? ''),
            'referrer' => pSQL($touch['referrer'] ?? ''),
            'landing_page' => pSQL(substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500)),
            'id_order' => 0,
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::INSERT_IGNORE);
    }

    private function storeTouchpoint(array $touch): void
    {
        $cookie = Context::getContext()->cookie;
        $list = $this->readTouchpoints();

        // Avoid duplicating the same channel consecutively (page reloads, etc.).
        $lastItem = $list ? end($list) : null;
        if ($lastItem && $lastItem['channel'] === $touch['channel'] && $lastItem['campaign'] === $touch['campaign']) {
            return;
        }

        // Compact copy: the browser cookie is shared with PrestaShop's own session data, so keep it small.
        $list[] = array_intersect_key($touch, array_flip(['channel', 'source', 'medium', 'campaign', 'referrer']));
        $list = array_slice($list, -self::MAX_TOUCHPOINTS);

        $cookie->{self::COOKIE_TOUCH} = json_encode($list);
    }

    private function readTouchpoints(): array
    {
        $cookie = Context::getContext()->cookie;
        if (!$cookie) {
            return [];
        }
        $raw = $cookie->{self::COOKIE_TOUCH} ?? '';
        $list = $raw ? json_decode($raw, true) : [];
        return is_array($list) ? $list : [];
    }

    private function isBot(): bool
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|headless|monitor/i', $ua);
    }
}
