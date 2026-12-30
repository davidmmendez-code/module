<?php
/** Index-status findings from URL Inspection results. No PrestaShop dependencies. */
class IndexRules
{
    /**
     * @param array  $results label => ['url', 'important' => bool, 'error'? , verdict, coverage, robots, google_canonical, user_canonical]
     */
    public static function analyze(array $results, string $measured): array
    {
        $out = [];
        $not = [];
        $blocked = [];
        $mismatch = [];
        $important = false;
        foreach ($results as $label => $r) {
            if (isset($r['error'])) {
                continue;
            }
            if ($r['verdict'] !== 'PASS') {
                $not[] = ['label' => $label . ' · ' . ($r['coverage'] !== '' ? $r['coverage'] : 'no indexada'), 'url' => $r['url']];
                $important = $important || !empty($r['important']);
            }
            if ($r['robots'] === 'DISALLOWED') {
                $blocked[] = ['label' => $label, 'url' => $r['url']];
            }
            if ($r['google_canonical'] !== '' && $r['user_canonical'] !== '' && self::norm($r['google_canonical']) !== self::norm($r['user_canonical'])) {
                $mismatch[] = ['label' => $label . ' · Google prefiere ' . $r['google_canonical'], 'url' => $r['url']];
            }
        }
        if ($not) {
            $out[] = SeoFinding::make('idx_not_indexed', $important ? 'high' : 'medium', 'Páginas que Google no tiene indexadas',
                'Una página fuera del índice no puede aparecer en los resultados, por mucho que se optimice. Comprobado el ' . $measured . '.',
                'Abre la URL en Search Console → Inspección de URLs y mira el motivo. «Rastreada, actualmente sin indexar»: amplía y diferencia el contenido y enlázala desde más páginas. '
                . '«Descubierta, sin rastrear»: faltan enlaces internos o sitemap. «Excluida por noindex» o bloqueada: quita la etiqueta o la regla de robots.txt.', $not, false);
        }
        if ($blocked) {
            $out[] = SeoFinding::make('idx_blocked_robots', 'high', 'Páginas bloqueadas por robots.txt',
                'Google no puede leerlas, así que no puede indexarlas bien ni ver sus datos estructurados. Comprobado el ' . $measured . '.',
                'Quita la regla de robots.txt que las bloquea (Tráfico y SEO → generar robots.txt) salvo que sea intencionado.', $blocked, false);
        }
        if ($mismatch) {
            $out[] = SeoFinding::make('idx_canonical_mismatch', 'medium', 'Google elige otra URL como principal',
                'Tu canonical dice una cosa y Google prefiere otra: señal de páginas duplicadas o muy parecidas, y el posicionamiento se reparte. Comprobado el ' . $measured . '.',
                'Diferencia el contenido de las páginas parecidas, deja un canonical coherente y enlaza internamente siempre a la URL principal.', $mismatch, false);
        }
        return $out;
    }

    private static function norm(string $u): string
    {
        return rtrim(strtolower(preg_replace('#^https?://(www\.)?#i', '', $u)), '/');
    }
}
