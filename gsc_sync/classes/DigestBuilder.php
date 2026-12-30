<?php
/** Builds the weekly email from the last two audit reports. No PrestaShop dependencies. */
class DigestBuilder
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** @return array{subject:string,html:string,text:string} */
    public static function build(array $report, ?array $prev, string $shopName, string $moduleUrl): array
    {
        $cur = array_column($report['findings'], null, 'code');
        $old = $prev ? array_column($prev['findings'], null, 'code') : [];
        $new = $prev ? array_diff_key($cur, $old) : [];
        $fixed = $prev ? array_diff_key($old, $cur) : [];
        $delta = $prev ? $report['score'] - $prev['score'] : null;
        $sev = ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja'];

        $lines = [];
        $lines[] = ['h', 'Puntuación SEO: ' . $report['score'] . '/100' . ($delta === null ? '' : ' (' . ($delta >= 0 ? '+' : '') . $delta . ' desde el último informe)')];
        if ($report['gsc'] ?? null) {
            $c = $report['gsc']['cur'];
            $p = $report['gsc']['prev'];
            $chg = function ($a, $b) { return $b > 0 ? ' (' . ($a >= $b ? '+' : '') . round(($a / $b - 1) * 100) . '%)' : ''; };
            $lines[] = ['p', 'Search Console, 28 días: ' . $c['clicks'] . ' clics' . $chg($c['clicks'], $p['clicks']) . ', ' . $c['impressions'] . ' impresiones' . $chg($c['impressions'], $p['impressions']) . '.'];
        }
        if ($new) {
            $lines[] = ['h', 'Problemas nuevos'];
            foreach ($new as $f) {
                $lines[] = ['li', '[' . $sev[$f['severity']] . '] ' . $f['title'] . ' (' . $f['count'] . ')'];
            }
        }
        if ($fixed) {
            $lines[] = ['h', 'Resueltos'];
            foreach ($fixed as $f) {
                $lines[] = ['li', $f['title']];
            }
        }
        $top = array_slice(array_filter($report['findings'], function ($f) { return $f['severity'] === 'high'; }), 0, 5);
        if ($top) {
            $lines[] = ['h', 'Prioridad alta ahora'];
            foreach ($top as $f) {
                $lines[] = ['li', $f['title'] . ' (' . $f['count'] . ') — ' . $f['fix']];
            }
        } elseif (!$new) {
            $lines[] = ['p', 'No hay problemas de prioridad alta. Buen trabajo.'];
        }
        $lines[] = ['p', 'Informe completo: ' . $moduleUrl];

        $html = '';
        $text = '';
        $open = false;
        foreach ($lines as [$t, $s]) {
            if ($t !== 'li' && $open) {
                $html .= '</ul>';
                $open = false;
            }
            if ($t === 'li' && !$open) {
                $html .= '<ul>';
                $open = true;
            }
            $html .= $t === 'h' ? '<h3 style="margin:16px 0 6px">' . self::h($s) . '</h3>' : ($t === 'li' ? '<li>' . self::h($s) . '</li>' : '<p>' . self::h($s) . '</p>');
            $text .= ($t === 'h' ? "\n" . strtoupper($s) . "\n" : ($t === 'li' ? '- ' . $s . "\n" : $s . "\n"));
        }
        $html .= $open ? '</ul>' : '';
        $subject = $shopName . ' · SEO ' . $report['score'] . '/100' . ($delta === null || $delta === 0 ? '' : ' (' . ($delta > 0 ? '+' : '') . $delta . ')')
            . ($new ? ' · ' . count($new) . ' problemas nuevos' : '');
        return ['subject' => $subject, 'html' => $html, 'text' => trim($text)];
    }
}
