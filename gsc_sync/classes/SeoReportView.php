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

    public static function render(?array $report): string
    {
        if (!$report) {
            return '<p class="text-muted">Todavía no hay ningún análisis. Pulsa «Analizar ahora».</p>';
        }
        $f = $report['findings'];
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
        if (!$f) {
            return $html . '<div class="alert alert-success">No se han encontrado problemas.</div>';
        }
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
