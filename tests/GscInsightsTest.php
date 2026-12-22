<?php
/** Run with: php tests/GscInsightsTest.php — Search Console rules and download, with a fake Google. Pure PHP. */
$dir = __DIR__ . '/../gsc_sync/classes/';
foreach (['SeoFinding', 'ContentRules', 'GscClient', 'GscRules', 'GscInsights', 'SeoReportView'] as $c) {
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
$row = function ($q, $page, $clicks, $imp, $pos) {
    return ['query' => $q, 'page' => $page, 'clicks' => $clicks, 'impressions' => $imp, 'ctr' => $imp ? $clicks / $imp : 0, 'position' => $pos];
};

// ---- helpers ----
$check('url normalisation', 'x.es/p/singer', GscRules::normalizeUrl('https://www.X.es/p/Singer/?a=1'));
$check('title misses a word', true, GscRules::titleMisses('máquina de coser singer', 'Singer 4423 Máquina'));
$check('accents and stopwords ignored', false, GscRules::titleMisses('máquina de coser singer', 'Maquina de COSER Singer 4423'));
$check('only stopwords => no miss', false, GscRules::titleMisses('de la', 'nada'));

// ---- rules ----
$P1 = 'https://x.es/p1'; $P2 = 'https://x.es/p2'; $P3 = 'https://x.es/p3'; $P4 = 'https://x.es/p4';
$catalog = [
    GscRules::normalizeUrl($P1) => ['label' => '#1 Singer 4423', 'url' => $P1, 'type' => 'product', 'text' => 'Singer 4423'],
    GscRules::normalizeUrl($P2) => ['label' => '#2 Brother', 'url' => $P2, 'type' => 'product', 'text' => 'Brother XL'],
    GscRules::normalizeUrl($P3) => ['label' => '#3 Sin datos', 'url' => $P3, 'type' => 'product', 'text' => 'Otro'],
    GscRules::normalizeUrl($P4) => ['label' => '#4 CMS', 'url' => $P4, 'type' => 'cms', 'text' => 'Envíos'],
];
$rows = [
    $row('singer 4423', $P1, 2, 400, 3.2),                 // pos 3, expected 10% => CTR 0.5% => low CTR
    $row('máquina de coser singer', $P1, 5, 300, 12.4),     // striking distance + title misses "maquina"/"coser"
    $row('overlock brother', $P2, 30, 200, 2.0),           // healthy
    $row('maquina coser barata', $P1, 1, 80, 14.0),        // cannibalisation with P2
    $row('maquina coser barata', $P2, 1, 60, 16.0),
    $row('rara', $P2, 0, 5, 9.0),                           // too few impressions => ignored
];
$cur = ['clicks' => 39, 'impressions' => 1045, 'ctr' => 0.037, 'position' => 8.1];
$f = GscRules::analyze($rows, $catalog, $cur, ['clicks' => 40, 'impressions' => 900]);
$by = array_column($f, null, 'code');
$check('low CTR flagged only for the page-one query', 1, $by['gsc_low_ctr']['count']);
$check('low CTR label has query and numbers', true, strpos($by['gsc_low_ctr']['items'][0]['label'], '«singer 4423» · pos 3,2 · 400 imp · CTR 0,5%') !== false);
$check('low CTR links to the page', $P1, $by['gsc_low_ctr']['items'][0]['url']);
$check('striking distance (12.4 and 14.0 and 16.0)', 3, $by['gsc_striking_distance']['count']);
$check('title miss only for page best query', 1, $by['gsc_query_not_in_title']['count']);
$check('cannibalisation: one query, two pages', 1, $by['gsc_cannibalization']['count']);
$check('pages with no impressions: #3 only (cms ignored)', ['#3 Sin datos'], array_column($by['gsc_no_impressions']['items'], 'label'));
$check('no drop when clicks are stable', false, isset($by['gsc_clicks_drop']));
$check('every finding explains why and how', true, !in_array('', array_merge(array_column($f, 'why'), array_column($f, 'fix')), true));

$drop = array_column(GscRules::analyze($rows, $catalog, ['clicks' => 30, 'impressions' => 1000], ['clicks' => 100, 'impressions' => 1000]), null, 'code');
$check('drop of 70% => high, listed first', 'high', $drop['gsc_clicks_drop']['severity']);
$check('drop explains numbers', true, strpos($drop['gsc_clicks_drop']['why'], '30') !== false && strpos($drop['gsc_clicks_drop']['why'], '100') !== false);
$small = GscRules::analyze($rows, $catalog, ['clicks' => 1, 'impressions' => 1000], ['clicks' => 10, 'impressions' => 1000]);
$check('tiny previous volume => no drop alert', false, in_array('gsc_clicks_drop', array_column($small, 'code'), true));
$check('no data at all => no findings', [], GscRules::analyze([], [], [], []));
$check('no site data => no "never shown" finding', false, in_array('gsc_no_impressions', array_column(GscRules::analyze([], $catalog, ['impressions' => 10], []), 'code'), true));

$s = GscRules::summary($rows, $cur, [], '2026-11-01 – 2026-11-28');
$check('top query by clicks', 'overlock brother', $s['top_queries'][0]['name']);
$check('top page aggregates', 8, array_column($s['top_pages'], null, 'name')[$P1]['clicks']);

// ---- download with a fake Google ----
$res = openssl_pkey_new(['private_key_bits' => 2048]);
openssl_pkey_export($res, $pem);
$key = ['client_email' => 'bot@p.iam.gserviceaccount.com', 'private_key' => $pem];
$calls = [];
$transport = function ($m, $u, $h, $b) use (&$calls) {
    if (strpos($u, 'oauth2') !== false) return [200, '{"access_token":"t"}'];
    $body = json_decode($b, true);
    $calls[] = [$u, $body];
    if (isset($body['dimensions'])) {
        return [200, json_encode(['rows' => [['keys' => ['singer 4423', 'https://x.es/p1'], 'clicks' => 2, 'impressions' => 400, 'ctr' => 0.005, 'position' => 3.2]]])];
    }
    return [200, $body['startDate'] === '2026-10-23' ? '{"rows":[{"clicks":10,"impressions":900,"ctr":0.011,"position":9.5}]}' : '{}'];
};
$ins = new GscInsights(new GscClient($key, $transport), 'sc-domain:x.es', strtotime('2026-12-20 12:00:00 UTC'));
$r = $ins->analyze([['type' => 'product', 'id' => 1, 'name' => 'Singer 4423', 'meta_title' => '', 'url' => 'https://x.es/p1']]);
$check('three API calls', 3, count($calls));
$check('url encodes the property', true, strpos($calls[0][0], 'sites/sc-domain%3Ax.es/searchAnalytics/query') !== false);
$check('period ends 3 days ago, 28 days long', ['2026-11-20', '2026-12-17'], [$calls[0][1]['startDate'], $calls[0][1]['endDate']]);
$check('previous period right before', ['2026-10-23', '2026-11-19'], [$calls[2][1]['startDate'], $calls[2][1]['endDate']]);
$check('summary period text', '2026-11-20 – 2026-12-17', $r['summary']['period']);
$check('28 days each', [28, 28], [(strtotime($calls[0][1]['endDate']) - strtotime($calls[0][1]['startDate'])) / 86400 + 1, (strtotime($calls[2][1]['endDate']) - strtotime($calls[2][1]['startDate'])) / 86400 + 1]);
$check('empty totals => zeros, previous kept', [0, 10], [$r['summary']['cur']['clicks'], $r['summary']['prev']['clicks']]);
$check('low CTR finding from downloaded rows', 'gsc_low_ctr', $r['findings'][0]['code']);

// ---- report view ----
$report = ['generated' => '2026-12-22 10:00', 'score' => 70, 'findings' => $r['findings'], 'entities' => 1, 'pages_ok' => 4, 'gsc' => $r['summary'], 'gsc_error' => ''];
$html = SeoReportView::render($report);
$check('view shows Search Console block', true, strpos($html, 'Search Console · 2026-11-20') !== false && strpos($html, 'Principales búsquedas') !== false);
$check('not connected => hint', true, strpos(SeoReportView::renderGsc(null, 'not_configured'), 'Conecta Search Console') !== false);
$check('error is escaped', true, strpos(SeoReportView::renderGsc(null, '<b>403</b>'), '&lt;b&gt;403') !== false);

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
