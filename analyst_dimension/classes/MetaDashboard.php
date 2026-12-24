<?php
/**
 * HTML of the Analyst Dimension dashboard. Styles are scoped to .cm-* and no external assets are loaded.
 */
class MetaDashboard
{
    public static function render(string $baseUrl, string $from, string $to, string $campaign = ''): string
    {
        $r = MetaReport::range($from, $to);
        $h = function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        $money = function ($v) {
            return $v === null ? '–' : Tools::displayPrice((float) $v);
        };
        $pct = function ($v) {
            return $v === null ? '–' : number_format((float) $v, 1, ',', '.') . ' %';
        };
        $url = function (array $extra) use ($baseUrl, $r, $campaign, $h) {
            $params = array_merge(['from' => $r['from'], 'to' => $r['to'], 'campaign' => $campaign], $extra);
            return $h($baseUrl . '&' . http_build_query($params));
        };

        $totals = MetaReport::totals($r['from'], $r['to'], $campaign);
        $html = '<style>' . self::css() . '</style><div class="cm">';

        // Header and quick ranges.
        $html .= '<div class="cm-head"><div><h2 class="cm-title">Analyst Dimension</h2>'
            . '<div class="cm-sub">' . $h(self::fmt($r['from'])) . ' – ' . $h(self::fmt($r['to']))
            . ($campaign !== '' ? ' · Campaña: <strong>' . $h($campaign) . '</strong>' : '') . '</div></div><div class="cm-presets">';
        foreach (self::presets() as $label => [$pf, $pt]) {
            $active = ($pf === $r['from'] && $pt === $r['to']) ? ' cm-active' : '';
            $html .= '<a class="cm-preset' . $active . '" href="' . $url(['from' => $pf, 'to' => $pt, 'campaign' => '']) . '">' . $h($label) . '</a>';
        }
        $html .= '</div></div>';

        // Custom range.
        $html .= '<form method="post" action="' . $h($baseUrl) . '" class="cm-range">'
            . '<label>Desde <input type="date" name="from" value="' . $h($r['from']) . '"></label>'
            . '<label>Hasta <input type="date" name="to" value="' . $h($r['to']) . '"></label>'
            . '<input type="hidden" name="campaign" value="' . $h($campaign) . '">'
            . '<button type="submit" class="btn btn-default">Aplicar</button></form>';

        // KPIs.
        $html .= '<div class="cm-grid">'
            . self::kpi('Pedidos de Meta', (string) $totals['orders'])
            . self::kpi('Ingresos de Meta', $money($totals['revenue']))
            . self::kpi('Visitas desde Meta', (string) $totals['visits'])
            . self::kpi('Conversión', $pct($totals['conversion_rate']))
            . self::kpi('Ticket medio', $money($totals['avg_order']))
            . '</div>';
        $html .= '<p class="cm-note">Atribución por último clic de Meta. Cuenta solo visitas con <code>fbclid</code> o con <code>utm_source</code> de Facebook o Instagram.</p>';

        // Daily chart.
        $daily = MetaReport::daily($r['from'], $r['to'], $campaign);
        $max = 0.0;
        foreach ($daily as $d) {
            $max = max($max, $d['revenue']);
        }
        $html .= '<div class="cm-card"><h3>Ingresos diarios de Meta</h3><div class="cm-chart">';
        foreach ($daily as $d) {
            $height = $max > 0 ? max(2, $d['revenue'] / $max * 100) : 2;
            $cls = $d['revenue'] > 0 ? '' : ' class="zero"';
            $html .= '<div' . $cls . ' style="height:' . number_format($height, 1, '.', '') . '%" title="'
                . $h(self::fmt($d['day'])) . ': ' . $h($money($d['revenue'])) . ' · ' . (int) $d['orders'] . ' pedidos"></div>';
        }
        $html .= '</div></div>';

        // Campaigns (click to filter the orders list).
        $html .= '<div class="cm-card"><h3>Campañas</h3><div class="cm-scroll"><table class="cm-table"><thead><tr>'
            . '<th>Campaña (utm_campaign)</th><th class="r">Visitas</th><th class="r">Pedidos</th><th class="r">Conversión</th><th class="r">Ingresos</th>'
            . '</tr></thead><tbody>';
        $campaigns = MetaReport::byCampaign($r['from'], $r['to']);
        if (!$campaigns) {
            $html .= '<tr><td colspan="5" class="cm-muted">Sin visitas ni pedidos de Meta en este periodo.</td></tr>';
        }
        foreach ($campaigns as $c) {
            $name = $c['campaign'] !== '' ? $h($c['campaign']) : '<span class="cm-muted">(sin campaña)</span>';
            $html .= '<tr><td><a href="' . $url(['campaign' => $c['campaign']]) . '">' . $name . '</a></td>'
                . '<td class="r">' . (int) $c['visits'] . '</td>'
                . '<td class="r">' . (int) $c['orders'] . '</td>'
                . '<td class="r">' . $pct($c['conversion_rate']) . '</td>'
                . '<td class="r">' . $money($c['revenue']) . '</td></tr>';
        }
        $html .= '</tbody></table></div></div>';

        // Ads (utm_content).
        $html .= '<div class="cm-card"><h3>Anuncios (utm_content)</h3><div class="cm-scroll"><table class="cm-table"><thead><tr>'
            . '<th>Campaña</th><th>Anuncio / conjunto</th><th class="r">Visitas</th><th class="r">Pedidos</th><th class="r">Conversión</th><th class="r">Ingresos</th>'
            . '</tr></thead><tbody>';
        $ads = MetaReport::byContent($r['from'], $r['to']);
        if (!$ads) {
            $html .= '<tr><td colspan="6" class="cm-muted">Sin datos de anuncios en este periodo.</td></tr>';
        }
        foreach ($ads as $a) {
            $html .= '<tr><td>' . $h($a['campaign'] !== '' ? $a['campaign'] : '(sin campaña)') . '</td>'
                . '<td>' . ($a['content'] !== '' ? $h($a['content']) : '<span class="cm-muted">(sin utm_content)</span>') . '</td>'
                . '<td class="r">' . (int) $a['visits'] . '</td>'
                . '<td class="r">' . (int) $a['orders'] . '</td>'
                . '<td class="r">' . $pct($a['conversion_rate']) . '</td>'
                . '<td class="r">' . $money($a['revenue']) . '</td></tr>';
        }
        $html .= '</tbody></table></div></div>';

        // Orders with their UTM.
        $html .= '<div class="cm-card"><h3>Pedidos de Meta' . ($campaign !== '' ? ' · ' . $h($campaign) : '') . '</h3>';
        if ($campaign !== '') {
            $html .= '<p><a class="cm-preset" href="' . $url(['campaign' => '']) . '">Quitar filtro de campaña</a></p>';
        }
        $html .= '<div class="cm-scroll"><table class="cm-table"><thead><tr>'
            . '<th>Pedido</th><th>Fecha</th><th class="r">Importe</th><th>Campaña</th><th>Anuncio</th><th>Término</th><th>Clic</th>'
            . '<th>Recorrido</th>'
            . '</tr></thead><tbody>';
        $orders = MetaReport::orders($r['from'], $r['to'], $campaign);
        if (!$orders) {
            $html .= '<tr><td colspan="8" class="cm-muted">No hay pedidos de Meta en este periodo.</td></tr>';
        }
        foreach ($orders as $o) {
            $html .= '<tr><td>#' . (int) $o['id_order'] . '</td>'
                . '<td>' . $h($o['date_add']) . '</td>'
                . '<td class="r">' . $money($o['total_price']) . '</td>'
                . '<td>' . ($o['last_campaign'] !== '' ? $h($o['last_campaign']) : '<span class="cm-muted">–</span>') . '</td>'
                . '<td>' . ($o['last_content'] !== '' ? $h($o['last_content']) : '<span class="cm-muted">–</span>') . '</td>'
                . '<td>' . ($o['last_term'] !== '' ? $h($o['last_term']) : '<span class="cm-muted">–</span>') . '</td>'
                . '<td>' . ((int) $o['has_fbclid'] === 1 ? 'fbclid' : 'utm') . '</td>'
                . '<td>' . self::journeyLabel((string) $o['journey']) . '</td>'
                . '</tr>';
        }
        $html .= '</tbody></table></div></div>';

        return $html . '</div>';
    }

    /** "google_ads > meta_ads" becomes "Google Ads › Meta Ads". */
    private static function journeyLabel(string $journey): string
    {
        $names = [
            'google_ads' => 'Google Ads',
            'search' => 'Búsqueda de Google',
            'meta_ads' => 'Meta Ads',
        ];
        if ($journey === '') {
            return '<span class="cm-muted">–</span>';
        }
        $parts = array_map(function ($c) use ($names) {
            return htmlspecialchars($names[$c] ?? $c, ENT_QUOTES, 'UTF-8');
        }, explode(' > ', $journey));
        return implode(' › ', $parts);
    }

    private static function kpi(string $label, string $value): string
    {
        return '<div class="cm-card cm-kpi"><div class="cm-kpi-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="cm-kpi-value">' . $value . '</div></div>';
    }

    /** Quick ranges as [label => [from, to]]. */
    private static function presets(): array
    {
        $today = date('Y-m-d');
        return [
            '7 días' => [date('Y-m-d', strtotime('-6 days')), $today],
            '30 días' => [date('Y-m-d', strtotime('-29 days')), $today],
            '90 días' => [date('Y-m-d', strtotime('-89 days')), $today],
            'Este mes' => [date('Y-m-01'), $today],
            'Mes anterior' => [
                date('Y-m-01', strtotime('first day of last month')),
                date('Y-m-t', strtotime('last day of last month')),
            ],
        ];
    }

    private static function fmt(string $ymd): string
    {
        $t = strtotime($ymd);
        return $t ? date('d/m/Y', $t) : $ymd;
    }

    private static function css(): string
    {
        return <<<'CSS'
.cm{color:#1f2937;font-size:14px;max-width:1200px}
.cm h2.cm-title{font-size:20px;font-weight:600;margin:0}
.cm h3{font-size:15px;font-weight:600;margin:0 0 12px}
.cm-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:12px}
.cm-sub,.cm-muted{color:#6b7280}
.cm-presets{display:flex;flex-wrap:wrap;gap:6px}
.cm-preset{display:inline-block;padding:5px 10px;border:1px solid #d1d5db;border-radius:999px;color:#374151;text-decoration:none;font-size:12px;background:#fff}
.cm-preset:hover{border-color:#1877f2;color:#1877f2}
.cm-preset.cm-active{background:#1877f2;border-color:#1877f2;color:#fff}
.cm-range{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:16px}
.cm-range input[type=date]{padding:4px 6px;border:1px solid #d1d5db;border-radius:6px}
.cm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:8px}
.cm-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:16px;margin-bottom:12px;min-width:0}
.cm-kpi-label{font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em}
.cm-kpi-value{font-size:26px;font-weight:600;margin-top:6px}
.cm-note{font-size:12px;color:#6b7280;margin:0 0 12px}
.cm-chart{display:flex;align-items:flex-end;gap:3px;height:160px;border-bottom:1px solid #e5e7eb}
.cm-chart div{flex:1;background:#1877f2;border-radius:3px 3px 0 0;min-height:2px}
.cm-chart div.zero{background:#e5e7eb}
.cm-scroll{overflow-x:auto}
.cm-table{width:100%;border-collapse:collapse;font-size:13px}
.cm-table th,.cm-table td{padding:8px 10px;border-bottom:1px solid #f3f4f6;text-align:left;white-space:nowrap;vertical-align:top}
.cm-table th{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:600}
.cm-table .r{text-align:right}
.cm-table a{color:#1877f2;text-decoration:none}
CSS;
    }
}
