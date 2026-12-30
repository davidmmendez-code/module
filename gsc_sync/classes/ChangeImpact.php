<?php
/** Did a change of title/description help? Compares a page's Search Console numbers before and after it. No PrestaShop dependencies. */
class ChangeImpact
{
    const MIN_DAYS = 14;     // do not judge earlier
    const MAX_WINDOW = 28;
    const LAG = 3;           // Search Console data is 2-3 days late

    /**
     * Date windows [beforeStart, beforeEnd, afterStart, afterEnd] (Y-m-d) for a change made at $changed, or null if it is too recent.
     * Both windows have the same length: up to 28 days, as many as have passed since the change.
     */
    public static function windows(int $changed, int $now): ?array
    {
        $end = $now - self::LAG * 86400;
        $days = (int) floor(($end - $changed) / 86400);
        if ($days < self::MIN_DAYS) {
            return null;
        }
        $len = min(self::MAX_WINDOW, $days);
        $day = function (int $ts) { return gmdate('Y-m-d', $ts); };
        $afterStart = $changed + 86400;                       // the day of the change belongs to neither window
        $afterEnd = $afterStart + ($len - 1) * 86400;
        return [$day($changed - $len * 86400), $day($changed - 86400), $day($afterStart), $day($afterEnd), $len];
    }

    /**
     * @param array $before,$after ['clicks','impressions','position']
     * @return array [verdict, text]  verdict: better, worse, same, little (too few data)
     */
    public static function verdict(array $before, array $after): array
    {
        if ($before['impressions'] < 50) {
            return ['little', 'Pocas impresiones antes del cambio: aún no se puede saber.'];
        }
        $dc = $before['clicks'] > 0 ? ($after['clicks'] - $before['clicks']) / $before['clicks'] : ($after['clicks'] > 0 ? 1.0 : 0.0);
        $di = ($after['impressions'] - $before['impressions']) / $before['impressions'];
        $dp = $before['position'] > 0 && $after['position'] > 0 ? $before['position'] - $after['position'] : 0.0; // positive = climbed
        $parts = ['clics ' . self::pct($dc), 'impresiones ' . self::pct($di)] + [2 => 'posición ' . ($dp > 0 ? 'sube ' : ($dp < 0 ? 'baja ' : 'igual')) . ($dp != 0 ? number_format(abs($dp), 1, ',', '') : '')];
        $text = implode(' · ', $parts);
        if ($dc >= 0.15 || ($dc > 0 && $dp >= 1)) {
            return ['better', 'Ha ayudado: ' . $text];
        }
        if ($dc <= -0.15 || ($dc < 0 && $dp <= -1)) {
            return ['worse', 'Ha empeorado: ' . $text . '. Puede ser estacionalidad; si te preocupa, deshaz el cambio.'];
        }
        return ['same', 'Sin cambios claros: ' . $text];
    }

    private static function pct(float $d): string
    {
        $p = (int) round($d * 100);
        return ($p > 0 ? '+' : '') . $p . ' %';
    }
}
