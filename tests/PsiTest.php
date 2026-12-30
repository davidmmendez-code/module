<?php
/** Run with: php tests/PsiTest.php — PageSpeed parsing, Core Web Vitals rules and view, with a fake Google. Pure PHP. */
$dir = __DIR__ . '/../gsc_sync/classes/';
foreach (['SeoFinding', 'ContentRules', 'PsiClient', 'PsiRules', 'PsiView'] as $c) {
    require_once $dir . $c . '.php';
}
$failures = 0;
$check = function (string $name, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    } else {
        echo "ok:   $name\n";
    }
};

$api = function (array $extra = []) {
    return array_replace_recursive([
        'lighthouseResult' => [
            'categories' => ['performance' => ['score' => 0.43]],
            'audits' => [
                'first-contentful-paint' => ['numericValue' => 1900.0],
                'largest-contentful-paint' => ['numericValue' => 5200.0],
                'cumulative-layout-shift' => ['numericValue' => 0.31],
                'total-blocking-time' => ['numericValue' => 720.0],
                'uses-optimized-images' => ['title' => 'Codifica las imágenes de forma eficiente', 'score' => 0.2, 'details' => ['overallSavingsMs' => 1800]],
                'render-blocking-resources' => ['title' => 'Elimina recursos que bloqueen el renderizado', 'score' => 0.5, 'details' => ['overallSavingsMs' => 450]],
                'unused-css-rules' => ['title' => 'Reduce el CSS sin usar', 'score' => 0.95, 'details' => ['overallSavingsMs' => 900]], // passing
                'tiny' => ['title' => 'Pequeño', 'score' => 0.1, 'details' => ['overallSavingsMs' => 50]],
                'image-delivery-insight' => ['title' => 'Mejora la entrega de imágenes', 'score' => 0.3, 'metricSavings' => ['LCP' => 1200, 'FCP' => 0]],
            ],
        ],
    ], $extra);
};

// ---- parse ----
$p = PsiClient::parse($api());
$check('score', 43, $p['score']);
$check('lab LCP when no field data', ['value' => 5200.0, 'source' => 'lab'], $p['lcp']);
$check('lab CLS', ['value' => 0.31, 'source' => 'lab'], $p['cls']);
$check('TBT replaces INP in the lab', ['value' => 720.0, 'source' => 'lab', 'metric' => 'TBT'], $p['inp']);
$check('opportunities sorted, passing and tiny ones dropped', ['uses-optimized-images', 'image-delivery-insight', 'render-blocking-resources'], array_column($p['opportunities'], 'id'));
$check('insight savings read from metricSavings', 1200, $p['opportunities'][1]['savings_ms']);

$field = PsiClient::parse($api(['loadingExperience' => ['metrics' => [
    'LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 2100], 'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 8],
    'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 310]]]]));
$check('field LCP preferred, from the page', ['value' => 2100.0, 'source' => 'page'], $field['lcp']);
$check('field CLS divided by 100', ['value' => 0.08, 'source' => 'page'], $field['cls']);
$check('field INP', ['value' => 310.0, 'source' => 'page', 'metric' => 'INP'], $field['inp']);
$origin = PsiClient::parse($api(['originLoadingExperience' => ['metrics' => ['LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 3000]]]]));
$check('falls back to site-wide data', ['value' => 3000.0, 'source' => 'site'], $origin['lcp']);
$check('empty response does not throw', null, PsiClient::parse([])['lcp']);

// ---- client ----
$seen = [];
$ok = new PsiClient('KEY&1', function ($m, $u, $h, $b) use (&$seen, $api) { $seen = [$m, $u]; return [200, json_encode($api())]; });
$ok->run('https://x.es/p?a=1', 'mobile');
$check('GET with encoded url, strategy, locale and key', true, $seen[0] === 'GET' && strpos($seen[1], 'url=https%3A%2F%2Fx.es%2Fp%3Fa%3D1') !== false
    && strpos($seen[1], 'strategy=mobile') !== false && strpos($seen[1], 'locale=es') !== false && strpos($seen[1], 'key=KEY%261') !== false);
$nokey = '';
(new PsiClient('', function ($m, $u) use (&$nokey, $api) { $nokey = $u; return [200, json_encode($api())]; }))->run('https://x.es/');
$check('no key => no key parameter', false, strpos($nokey, 'key=') !== false);
$err = function (int $code, string $body) {
    try { (new PsiClient('', function () use ($code, $body) { return [$code, $body]; }))->run('https://x.es/'); } catch (RuntimeException $e) { return $e->getMessage(); }
    return '';
};
$check('429 explains the quota', true, strpos($err(429, '{"error":{"message":"Quota exceeded"}}'), 'clave de API') !== false);
$check('unreachable page explained', true, strpos($err(500, '{"error":{"message":"Lighthouse returned error: FAILED_DOCUMENT_REQUEST"}}'), 'no pudo abrir') !== false);
$check('other error shows the message', true, strpos($err(400, '{"error":{"message":"Invalid URL"}}'), 'Invalid URL') !== false);

// ---- rules ----
$check('status good/needs/poor', ['good', 'needs', 'poor'], [PsiRules::status('lcp', 2500), PsiRules::status('lcp', 3000), PsiRules::status('lcp', 4001)]);
$check('format', ['4,1 s', '0,31', '720 ms'], [PsiRules::format('lcp', 4100), PsiRules::format('cls', 0.31), PsiRules::format('tbt', 720)]);
$urls = ['home' => 'https://x.es/', 'product' => 'https://x.es/p'];
$f = PsiRules::analyze(['home' => $p, 'product' => $field], $urls, '2026-12-22');
$by = array_column($f, null, 'code');
$check('LCP: poor on home only, product is good', ['Inicio'], array_map(function ($i) { return explode(' · ', $i['label'])[0]; }, $by['psi_lcp']['items']));
$check('LCP poor => high', 'high', $by['psi_lcp']['severity']);
$check('CLS: home 0.31 poor, product 0.08 good', 1, $by['psi_cls']['count']);
$check('INP: home TBT poor and product INP 310 needs', [2, 'high'], [$by['psi_inp']['count'], $by['psi_inp']['severity']]);
$check('INP label says TBT for lab', true, strpos($by['psi_inp']['items'][0]['label'], 'TBT 720 ms (prueba de laboratorio)') !== false);
$check('opportunities grouped across pages', true, isset($by['psi_opportunities']) && $by['psi_opportunities']['count'] === 3);
$check('opportunity text has the savings', true, strpos($by['psi_opportunities']['items'][0]['label'], 'hasta 1,8 s') !== false);
$check('measured date in why', true, strpos($by['psi_lcp']['why'], '2026-12-22') !== false);
$check('errors are skipped', [], PsiRules::analyze(['home' => ['error' => 'x']], $urls, 'd'));
$check('all good => no findings', [], PsiRules::analyze(['home' => ['score' => 99, 'lcp' => ['value' => 1000, 'source' => 'page'], 'cls' => ['value' => 0.01, 'source' => 'page'],
    'inp' => ['value' => 90, 'source' => 'page', 'metric' => 'INP'], 'opportunities' => []]], $urls, 'd'));

// ---- view ----
$html = PsiView::render(['measured' => '2026-12-22 10:00', 'urls' => $urls, 'pages' => ['home' => $p, 'product' => ['error' => '<b>x</b>']]]);
$check('view shows score and metric', true, strpos($html, '>43<') !== false && strpos($html, '5,2 s') !== false);
$check('view escapes errors', true, strpos($html, '&lt;b&gt;x') !== false);
$check('view without data', true, strpos(PsiView::render(null), 'Medir velocidad') !== false);

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
