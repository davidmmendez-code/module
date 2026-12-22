<?php
/** HTML for the speed panel. No PrestaShop dependencies. */
class PsiView
{
    const COLOR = ['good' => '#16a34a', 'needs' => '#d97706', 'poor' => '#dc2626'];
    const WORD = ['good' => 'bueno', 'needs' => 'mejorable', 'poor' => 'malo'];

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    public static function render(?array $data): string
    {
        if (!$data) {
            return '<p class="text-muted">Todavía no se ha medido. Pulsa «Medir velocidad ahora» (tarda 1–2 minutos).</p>';
        }
        $html = '<p class="text-muted">Medido el ' . self::h((string) $data['measured']) . ' · móvil · datos de Google PageSpeed Insights</p><div style="display:flex;gap:14px;flex-wrap:wrap">';
        foreach ($data['pages'] as $kind => $r) {
            $name = PsiRules::NAMES[$kind] ?? $kind;
            $html .= '<div style="flex:1;min-width:250px;background:#f9fafb;padding:12px 16px;border-radius:8px"><b>' . self::h($name) . '</b> '
                . '<a href="' . self::h((string) ($data['urls'][$kind] ?? '#')) . '" target="_blank" rel="noopener" style="font-size:11px">abrir</a>';
            if (isset($r['error'])) {
                $html .= '<p class="text-danger" style="font-size:12px;margin-top:8px">' . self::h((string) $r['error']) . '</p></div>';
                continue;
            }
            $s = $r['score'];
            $sc = $s === null ? '#6b7280' : ($s >= 90 ? self::COLOR['good'] : ($s >= 50 ? self::COLOR['needs'] : self::COLOR['poor']));
            $html .= '<div style="font-size:34px;font-weight:700;color:' . $sc . '">' . ($s === null ? '–' : (int) $s) . '<span style="font-size:13px;color:#6b7280">/100</span></div>';
            foreach (['lcp' => 'LCP', 'cls' => 'CLS', 'inp' => 'INP'] as $k => $label) {
                $m = $r[$k] ?? null;
                if (!$m) {
                    continue;
                }
                $metric = $k === 'inp' && ($m['metric'] ?? '') === 'TBT' ? 'tbt' : $k;
                $st = PsiRules::status($metric, $m['value']);
                $html .= '<div style="font-size:13px">' . ($k === 'inp' ? ($m['metric'] ?? 'INP') : $label) . ' <b style="color:' . self::COLOR[$st] . '">'
                    . self::h(PsiRules::format($metric, $m['value'])) . '</b> <span style="color:' . self::COLOR[$st] . ';font-size:11px">' . self::WORD[$st] . '</span>'
                    . '<span class="text-muted" style="font-size:11px"> · ' . self::h(PsiRules::SOURCE[$m['source']]) . '</span></div>';
            }
            $html .= '</div>';
        }
        return $html . '</div>';
    }
}
