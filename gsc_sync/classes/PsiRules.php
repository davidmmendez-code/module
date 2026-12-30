<?php
/** Core Web Vitals and speed recommendations from PageSpeed results. No PrestaShop dependencies. */
class PsiRules
{
    // [good up to, poor above]
    const LIMITS = ['lcp' => [2500, 4000], 'cls' => [0.1, 0.25], 'inp' => [200, 500], 'tbt' => [200, 600]];
    const NAMES = ['home' => 'Inicio', 'product' => 'Producto', 'category' => 'Categoría'];
    const SOURCE = ['page' => 'datos reales de la página', 'site' => 'datos reales del sitio', 'lab' => 'prueba de laboratorio'];

    public static function status(string $metric, float $value): string
    {
        [$good, $poor] = self::LIMITS[$metric];
        return $value <= $good ? 'good' : ($value > $poor ? 'poor' : 'needs');
    }

    public static function format(string $metric, float $v): string
    {
        return $metric === 'cls' ? number_format($v, 2, ',', '') : ($metric === 'lcp' ? number_format($v / 1000, 1, ',', '') . ' s' : (int) round($v) . ' ms');
    }

    /**
     * @param array  $pages    kind => parsed result (PsiClient::parse) or ['error' => string]
     * @param string $measured date shown in the findings
     * @param array  $urls     kind => page URL
     */
    public static function analyze(array $pages, array $urls, string $measured): array
    {
        $out = [];
        $texts = [
            'lcp' => ['Las páginas cargan su contenido principal con lentitud (LCP)',
                'El LCP es lo que tarda en verse el elemento principal (normalmente la imagen de producto o el banner). Es una señal de posicionamiento de Google y, si pasa de 2,5 s, los clientes abandonan.',
                'Comprime y redimensiona la imagen principal (WebP o AVIF), no la cargues en diferido, activa la caché y la compresión del servidor y revisa el tiempo de respuesta del hosting.'],
            'cls' => ['La página «salta» mientras carga (CLS)',
                'Si los elementos se mueven mientras carga, el cliente pulsa donde no quiere. Google lo mide y lo usa para posicionar.',
                'Fija ancho y alto a las imágenes y banners, reserva el espacio de avisos y cookies y evita insertar contenido por encima de lo ya cargado.'],
            'inp' => ['La página tarda en responder a los clics (INP/TBT)',
                'Un exceso de JavaScript bloquea la página: el botón de comprar tarda en reaccionar. Google lo usa como señal de experiencia.',
                'Desactiva módulos que no uses, reduce los scripts de terceros (chat, píxeles, reseñas) y retrasa los que no sean imprescindibles.'],
        ];
        foreach ($texts as $key => [$title, $why, $fix]) {
            $items = [];
            $worst = 'good';
            foreach ($pages as $kind => $r) {
                $m = $r[$key] ?? null;
                if (!$m) {
                    continue;
                }
                $metric = $key === 'inp' && ($m['metric'] ?? '') === 'TBT' ? 'tbt' : $key;
                $st = self::status($metric, $m['value']);
                if ($st === 'good') {
                    continue;
                }
                $worst = $st === 'poor' ? 'poor' : $worst;
                $name = strtoupper($key === 'inp' ? ($m['metric'] ?? 'INP') : $key);
                $items[] = ['label' => (self::NAMES[$kind] ?? $kind) . ' · ' . $name . ' ' . self::format($metric, $m['value'])
                    . ' (' . self::SOURCE[$m['source']] . ')' . ($st === 'poor' ? ' · malo' : ' · mejorable'), 'url' => $urls[$kind] ?? ''];
            }
            if ($items) {
                $f = SeoFinding::make('psi_' . $key, $worst === 'poor' ? 'high' : 'medium', $title, $why . ' Medido el ' . $measured . '.', $fix, $items, false);
                $out[] = $f;
            }
        }

        // Estimated savings, grouped by what Google found.
        $by = [];
        foreach ($pages as $kind => $r) {
            foreach ($r['opportunities'] ?? [] as $o) {
                $k = $o['id'];
                $by[$k] = $by[$k] ?? ['title' => $o['title'], 'ms' => 0, 'pages' => [], 'url' => $urls[$kind] ?? ''];
                $by[$k]['ms'] = max($by[$k]['ms'], $o['savings_ms']);
                $by[$k]['pages'][] = self::NAMES[$kind] ?? $kind;
            }
        }
        if ($by) {
            uasort($by, function ($a, $b) { return $b['ms'] <=> $a['ms']; });
            $items = [];
            foreach ($by as $b) {
                $items[] = ['label' => $b['title'] . ' · ahorro estimado de hasta ' . number_format($b['ms'] / 1000, 1, ',', '') . ' s · ' . implode(', ', $b['pages']), 'url' => $b['url']];
            }
            $out[] = SeoFinding::make('psi_opportunities', max(array_column($by, 'ms')) >= 3000 ? 'high' : 'medium',
                'Mejoras de velocidad que propone Google',
                'Google ha detectado cosas concretas que hacen la página más lenta; corregirlas mejora la experiencia y el posicionamiento. Medido el ' . $measured . '.',
                'Aplica las de mayor ahorro primero. Las más habituales en PrestaShop: optimizar imágenes, activar la caché y la compresión (Parámetros avanzados → Rendimiento) y reducir módulos y scripts de terceros.',
                $items, false);
        }
        return $out;
    }
}
