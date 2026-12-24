<?php
/**
 * Queries behind the Meta dashboard. Attribution is last click: each order
 * is credited to the campaign and ad (utm_content) of its last Meta click.
 */
class MetaReport
{
    /** Validates the range (Y-m-d). Defaults to the last 30 days. */
    public static function range(string $from, string $to): array
    {
        $valid = function ($d) {
            return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        };
        if (!$valid($from)) {
            $from = date('Y-m-d', strtotime('-29 days'));
        }
        if (!$valid($to)) {
            $to = date('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return ['from' => $from, 'to' => $to];
    }

    /** Visits, orders, revenue, conversion and average ticket for Meta traffic. */
    public static function totals(string $from, string $to, string $campaign = ''): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        [$s, $e] = self::bounds($from, $to);

        $visits = (int) $db->getValue(
            "SELECT COUNT(*) FROM {$p}analyst_dimension_visit WHERE date_add BETWEEN '$s' AND '$e'"
            . self::filter('campaign', $campaign)
        );
        $row = $db->getRow(
            "SELECT COUNT(*) AS orders, COALESCE(SUM(total_price), 0) AS revenue
             FROM {$p}analyst_dimension_order WHERE date_add BETWEEN '$s' AND '$e'"
            . self::filter('last_campaign', $campaign)
        ) ?: [];
        $orders = (int) ($row['orders'] ?? 0);
        $revenue = (float) ($row['revenue'] ?? 0);

        return [
            'visits' => $visits,
            'orders' => $orders,
            'revenue' => $revenue,
            'conversion_rate' => $visits > 0 ? $orders / $visits * 100 : null,
            'avg_order' => $orders > 0 ? $revenue / $orders : null,
        ];
    }

    /** One row per campaign: visits, orders and revenue (last click). */
    public static function byCampaign(string $from, string $to): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        [$s, $e] = self::bounds($from, $to);

        $visits = $db->executeS(
            "SELECT campaign, COUNT(*) AS visits FROM {$p}analyst_dimension_visit
             WHERE date_add BETWEEN '$s' AND '$e' GROUP BY campaign"
        ) ?: [];
        $orders = $db->executeS(
            "SELECT last_campaign AS campaign, COUNT(*) AS orders, SUM(total_price) AS revenue
             FROM {$p}analyst_dimension_order WHERE date_add BETWEEN '$s' AND '$e' GROUP BY last_campaign"
        ) ?: [];

        $rows = [];
        foreach ($visits as $v) {
            $rows[$v['campaign']] = ['campaign' => $v['campaign'], 'visits' => (int) $v['visits'], 'orders' => 0, 'revenue' => 0.0];
        }
        foreach ($orders as $o) {
            $k = $o['campaign'];
            $rows[$k] = $rows[$k] ?? ['campaign' => $k, 'visits' => 0, 'orders' => 0, 'revenue' => 0.0];
            $rows[$k]['orders'] = (int) $o['orders'];
            $rows[$k]['revenue'] = (float) $o['revenue'];
        }
        foreach ($rows as &$r) {
            $r['conversion_rate'] = $r['visits'] > 0 ? $r['orders'] / $r['visits'] * 100 : null;
        }
        unset($r);

        usort($rows, function ($a, $b) {
            return $b['revenue'] <=> $a['revenue'] ?: $b['visits'] <=> $a['visits'];
        });
        return array_values($rows);
    }

    /** One row per ad (utm_content) inside each campaign. */
    public static function byContent(string $from, string $to): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        [$s, $e] = self::bounds($from, $to);

        $visits = $db->executeS(
            "SELECT campaign, content, COUNT(*) AS visits FROM {$p}analyst_dimension_visit
             WHERE date_add BETWEEN '$s' AND '$e' GROUP BY campaign, content"
        ) ?: [];
        $orders = $db->executeS(
            "SELECT last_campaign AS campaign, last_content AS content, COUNT(*) AS orders, SUM(total_price) AS revenue
             FROM {$p}analyst_dimension_order WHERE date_add BETWEEN '$s' AND '$e' GROUP BY last_campaign, last_content"
        ) ?: [];

        $rows = [];
        foreach ($visits as $v) {
            $k = $v['campaign'] . "\0" . $v['content'];
            $rows[$k] = ['campaign' => $v['campaign'], 'content' => $v['content'], 'visits' => (int) $v['visits'], 'orders' => 0, 'revenue' => 0.0];
        }
        foreach ($orders as $o) {
            $k = $o['campaign'] . "\0" . $o['content'];
            $rows[$k] = $rows[$k] ?? ['campaign' => $o['campaign'], 'content' => $o['content'], 'visits' => 0, 'orders' => 0, 'revenue' => 0.0];
            $rows[$k]['orders'] = (int) $o['orders'];
            $rows[$k]['revenue'] = (float) $o['revenue'];
        }
        foreach ($rows as &$r) {
            $r['conversion_rate'] = $r['visits'] > 0 ? $r['orders'] / $r['visits'] * 100 : null;
        }
        unset($r);

        usort($rows, function ($a, $b) {
            return $b['revenue'] <=> $a['revenue'] ?: $b['visits'] <=> $a['visits'];
        });
        return array_slice(array_values($rows), 0, 30);
    }

    /** One entry per day of the range (zero when there are no orders). */
    public static function daily(string $from, string $to, string $campaign = ''): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        [$s, $e] = self::bounds($from, $to);

        $byDay = [];
        foreach ($db->executeS(
            "SELECT DATE(date_add) AS day, COUNT(*) AS orders, SUM(total_price) AS revenue
             FROM {$p}analyst_dimension_order WHERE date_add BETWEEN '$s' AND '$e'"
            . self::filter('last_campaign', $campaign) . " GROUP BY DATE(date_add)"
        ) ?: [] as $r) {
            $byDay[$r['day']] = ['orders' => (int) $r['orders'], 'revenue' => (float) $r['revenue']];
        }

        $series = [];
        $last = strtotime($to);
        for ($c = strtotime($from); $c <= $last; $c += 86400) {
            $day = date('Y-m-d', $c);
            $series[] = [
                'day' => $day,
                'orders' => $byDay[$day]['orders'] ?? 0,
                'revenue' => $byDay[$day]['revenue'] ?? 0.0,
            ];
        }
        return $series;
    }

    /** Latest Meta orders with the UTM of their first and last click. */
    public static function orders(string $from, string $to, string $campaign = '', int $limit = 100): array
    {
        $db = Db::getInstance();
        $p = _DB_PREFIX_;
        [$s, $e] = self::bounds($from, $to);

        return $db->executeS(
            "SELECT id_order, date_add, total_price, has_fbclid, journey,
                    first_source, first_medium, first_campaign, first_content, first_term,
                    last_source, last_medium, last_campaign, last_content, last_term
             FROM {$p}analyst_dimension_order
             WHERE date_add BETWEEN '$s' AND '$e'" . self::filter('last_campaign', $campaign) . "
             ORDER BY date_add DESC
             LIMIT " . (int) $limit
        ) ?: [];
    }

    private static function filter(string $column, string $value): string
    {
        return $value === '' ? '' : " AND $column = '" . pSQL($value) . "'";
    }

    private static function bounds(string $from, string $to): array
    {
        return [$from . ' 00:00:00', $to . ' 23:59:59'];
    }
}
