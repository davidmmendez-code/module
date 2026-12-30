<?php
/** Renders the audit report as HTML for the module page. No PrestaShop dependencies. */
class SeoReportView
{
    const LABEL = ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja'];
    const COLOR = ['high' => '#dc2626', 'medium' => '#d97706', 'low' => '#6b7280'];

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function delta(float $cur, float $prev): string
    {
        if ($prev <= 0) {
            return '';
        }
        $d = ($cur / $prev - 1) * 100;
        return ' <span style="font-size:12px;color:' . ($d >= 0 ? '#16a34a' : '#dc2626') . '">' . ($d >= 0 ? '+' : '') . number_format($d, 0, ',', '') . '%</span>';
    }

    /** Search Console summary, or a hint when it is not connected / failed. */
    public static function renderGsc(?array $g, string $error): string
    {
        if (!$g) {
            if ($error === 'not_configured' || $error === '') {
                return '<div class="alert alert-info">Conecta Search Console (más abajo) para ver clics, impresiones y recomendaciones basadas en búsquedas reales.</div>';
            }
            return '<div class="alert alert-warning">No se pudieron leer los datos de Search Console: ' . self::h($error) . '</div>';
        }
        $c = $g['cur'];
        $p = $g['prev'];
        $cell = function (string $label, string $value, string $delta) {
            return '<div style="background:#f9fafb;padding:10px 16px;border-radius:6px;min-width:130px"><div style="font-size:12px;color:#6b7280">' . $label
                . '</div><div style="font-size:22px;font-weight:600">' . $value . $delta . '</div></div>';
        };
        $html = '<h4 style="margin:18px 0 8px">Search Console · ' . self::h($g['period']) . '</h4><div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">'
            . $cell('Clics', number_format($c['clicks'], 0, ',', '.'), self::delta($c['clicks'], $p['clicks']))
            . $cell('Impresiones', number_format($c['impressions'], 0, ',', '.'), self::delta($c['impressions'], $p['impressions']))
            . $cell('CTR', number_format($c['ctr'] * 100, 1, ',', '') . '%', '')
            . $cell('Posición media', number_format($c['position'], 1, ',', ''), '') . '</div>';
        $table = function (string $title, array $rows, bool $isPage) {
            $t = '<div style="flex:1;min-width:300px"><b>' . $title . '</b><table class="table" style="font-size:12px"><thead><tr><th></th><th>Clics</th><th>Imp.</th><th>Pos.</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $name = $isPage ? preg_replace('#^https?://[^/]+#', '', $r['name']) : $r['name'];
                $t .= '<tr><td style="max-width:260px;overflow:hidden;text-overflow:ellipsis">' . self::h((string) $name) . '</td><td>' . $r['clicks'] . '</td><td>' . $r['impressions']
                    . '</td><td>' . number_format($r['position'], 1, ',', '') . '</td></tr>';
            }
            return $t . '</tbody></table></div>';
        };
        $html .= '<details style="margin-bottom:14px"><summary style="cursor:pointer">Principales búsquedas y páginas</summary><div style="display:flex;gap:20px;flex-wrap:wrap">'
            . $table('Búsquedas', $g['top_queries'], false) . $table('Páginas', $g['top_pages'], true) . '</div>'
            . (!empty($g['truncated']) ? '<p class="text-muted" style="font-size:12px">Se analizan las 5.000 combinaciones búsqueda-página con más impresiones.</p>' : '') . '</details>';
        return $html;
    }

    public static function render(?array $report): string
    {
        if (!$report) {
            return '<p class="text-muted">Todavía no hay ningún análisis. Pulsa «Analizar ahora».</p>';
        }
        $f = $report['findings'];
        $gscBlock = self::renderGsc($report['gsc'] ?? null, (string) ($report['gsc_error'] ?? ''));
        $n = ['high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($f as $x) {
            $n[$x['severity']]++;
        }
        $score = (int) $report['score'];
        $color = $score >= 80 ? '#16a34a' : ($score >= 50 ? '#d97706' : '#dc2626');
        $html = '<div style="display:flex;gap:24px;align-items:center;margin:8px 0 16px">'
            . '<div style="font-size:42px;font-weight:700;color:' . $color . '">' . $score . '<span style="font-size:16px;color:#6b7280">/100</span></div>'
            . '<div>Analizado el ' . self::h((string) $report['generated']) . '<br>'
            . '<b style="color:' . self::COLOR['high'] . '">' . $n['high'] . ' prioridad alta</b> · '
            . '<b style="color:' . self::COLOR['medium'] . '">' . $n['medium'] . ' media</b> · '
            . '<span style="color:' . self::COLOR['low'] . '">' . $n['low'] . ' baja</span>'
            . ' · ' . (int) ($report['pages_ok'] ?? 0) . ' páginas de muestra y ' . (int) ($report['entities'] ?? 0) . ' fichas revisadas</div></div>';
        $html .= $gscBlock;
        if (!$f) {
            return $html . '<div class="alert alert-success">No se han encontrado problemas.</div>';
        }
        return $html . self::findings($f);
    }

    /** The list of findings (what, why, how, affected pages). */
    public static function findings(array $f): string
    {
        $html = '';
        foreach ($f as $x) {
            $c = self::COLOR[$x['severity']];
            $html .= '<details style="border-left:4px solid ' . $c . ';background:#f9fafb;padding:10px 14px;margin-bottom:8px">'
                . '<summary style="cursor:pointer"><b>' . self::h($x['title']) . '</b> '
                . '<span style="color:' . $c . ';font-size:12px">· Prioridad ' . self::LABEL[$x['severity']] . ' · ' . (int) $x['count'] . ' afectad' . ($x['count'] == 1 ? 'a' : 'as') . '</span>'
                . ($x['auto'] ? ' <span class="label label-success">se corrige solo</span>' : '') . '</summary>'
                . '<p style="margin:10px 0 4px"><b>Por qué importa:</b> ' . self::h($x['why']) . '</p>'
                . '<p style="margin:0 0 6px"><b>Cómo arreglarlo:</b> ' . self::h($x['fix']) . '</p>';
            if ($x['items']) {
                $html .= '<ul style="margin:6px 0 0">';
                foreach ($x['items'] as $it) {
                    $html .= '<li><a href="' . self::h($it['url']) . '" target="_blank" rel="noopener">' . self::h($it['label']) . '</a></li>';
                }
                if ($x['count'] > count($x['items'])) {
                    $html .= '<li class="text-muted">… y ' . ($x['count'] - count($x['items'])) . ' más</li>';
                }
                $html .= '</ul>';
            }
            $html .= '</details>';
        }
        return $html;
    }
}
