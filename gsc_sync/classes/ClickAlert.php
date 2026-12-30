<?php
/** Detects a sharp drop of clicks between two consecutive audits (28-day windows). No PrestaShop dependencies. */
class ClickAlert
{
    const DEFAULT_DROP = 30;   // percent
    const MIN_CLICKS = 50;     // below this a percentage means nothing

    public static function threshold($stored): int
    {
        $v = $stored === false || $stored === null || $stored === '' ? self::DEFAULT_DROP : (int) $stored;
        return max(0, min(90, $v)); // 0 = alerts off
    }

    /** @param array $hist AuditHistory entries; @return array|null [message, drop %, from, to] */
    public static function check(array $hist, int $threshold): ?array
    {
        $n = count($hist);
        if ($threshold <= 0 || $n < 2) {
            return null;
        }
        [$a, $b] = [$hist[$n - 2], $hist[$n - 1]];
        if ($a['clicks'] === null || $b['clicks'] === null || $a['clicks'] < self::MIN_CLICKS) {
            return null;
        }
        $drop = (int) round(($a['clicks'] - $b['clicks']) / $a['clicks'] * 100);
        if ($drop < $threshold) {
            return null;
        }
        return ['Los clics desde Google han bajado un ' . $drop . ' % (de ' . $a['clicks'] . ' a ' . $b['clicks'] . ' en 28 días). '
            . 'Mira primero si cambiaste algo en la tienda (plantilla, URLs, robots.txt), si hay errores 404 nuevos y la pestaña «Search Console».', $drop, (int) $a['clicks'], (int) $b['clicks']];
    }
}
