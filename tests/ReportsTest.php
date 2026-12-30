<?php
/** Run with: php tests/ReportsTest.php — index status, filters, structure and weekly digest. Pure PHP. */
$dir = __DIR__ . '/../gsc_sync/classes/';
foreach (['SeoFinding', 'ContentRules', 'HtmlInspector', 'TechRules', 'GscClient', 'IndexRules', 'StructureRules', 'DigestBuilder'] as $c) {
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

// ---- URL inspection ----
$res = openssl_pkey_new(['private_key_bits' => 2048]);
openssl_pkey_export($res, $pem);
$sent = null;
$client = new GscClient(['client_email' => 'b@p.iam.gserviceaccount.com', 'private_key' => $pem], function ($m, $u, $h, $b) use (&$sent) {
    if (strpos($u, 'oauth2') !== false) return [200, '{"access_token":"t"}'];
    $sent = [$u, json_decode($b, true)];
    return [200, '{"inspectionResult":{"indexStatusResult":{"verdict":"NEUTRAL","coverageState":"Rastreada: actualmente sin indexar","robotsTxtState":"ALLOWED","googleCanonical":"https://x.es/a","userCanonical":"https://x.es/b","lastCrawlTime":"2026-12-01T10:00:00Z"}}}'];
});
$r = $client->inspectUrl('sc-domain:x.es', 'https://x.es/b');
$check('inspect endpoint and body', ['https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', 'https://x.es/b', 'sc-domain:x.es'], [$sent[0], $sent[1]['inspectionUrl'], $sent[1]['siteUrl']]);
$check('inspect parsed', ['NEUTRAL', 'Rastreada: actualmente sin indexar'], [$r['verdict'], $r['coverage']]);
$check('empty result does not throw', 'NEUTRAL', (new GscClient(['client_email' => 'b@p', 'private_key' => $pem], function ($m, $u) { return strpos($u, 'oauth2') !== false ? [200, '{"access_token":"t"}'] : [200, '{}']; }))->inspectUrl('s', 'u')['verdict'] === '' ? 'NEUTRAL' : 'X');

$ok = ['verdict' => 'PASS', 'coverage' => 'Enviada e indexada', 'robots' => 'ALLOWED', 'google_canonical' => 'https://www.x.es/a/', 'user_canonical' => 'https://x.es/a', 'url' => 'https://x.es/a', 'important' => true];
$f = IndexRules::analyze([
    'Inicio' => $ok,
    'Producto' => array_merge($ok, ['verdict' => 'NEUTRAL', 'coverage' => 'Descubierta: actualmente sin indexar', 'url' => 'https://x.es/p']),
    'Categoría' => array_merge($ok, ['robots' => 'DISALLOWED', 'google_canonical' => 'https://x.es/otra', 'url' => 'https://x.es/c']),
    'Error' => ['error' => 'HTTP 403', 'url' => 'u'],
], '2026-12-22');
$by = array_column($f, null, 'code');
$check('not indexed flagged high (important page)', ['high', 1], [$by['idx_not_indexed']['severity'], $by['idx_not_indexed']['count']]);
$check('reason shown', 'Producto · Descubierta: actualmente sin indexar', $by['idx_not_indexed']['items'][0]['label']);
$check('blocked by robots', ['Categoría'], array_column($by['idx_blocked_robots']['items'], 'label'));
$check('canonical mismatch ignores www and slash', 1, $by['idx_canonical_mismatch']['count']);
$check('errors skipped, all fine => none', [], IndexRules::analyze(['Inicio' => $ok, 'X' => ['error' => 'e', 'url' => 'u']], 'd'));
$check('unimportant page not indexed => medium', 'medium', IndexRules::analyze(['CMS' => array_merge($ok, ['verdict' => 'FAIL', 'important' => false])], 'd')[0]['severity']);

// ---- filters ----
$page = function ($url, $html) { return ['url' => $url, 'facts' => HtmlInspector::inspect($html)]; };
$base = '<title>t</title><h1>h</h1><link rel="canonical" href="https://x.es/c">';
$pagesBad = ['category' => $page('https://x.es/c', $base), 'category_sorted' => $page('https://x.es/c?order=product.price.asc', '<title>t</title><h1>h</h1>')];
$codes = function ($f) { return array_column($f, 'code'); };
$t = TechRules::analyze($pagesBad, "User-agent: *\nDisallow: /cart\nSitemap: x", false, false);
$check('sorted page without canonical flagged', true, in_array('filters_canonical', $codes($t), true));
$check('canonical missing not reported for the category (it has one)', false, in_array('canonical_missing', $codes($t), true));
$pagesOk = ['category' => $page('https://x.es/c', $base), 'category_sorted' => $page('https://x.es/c?order=product.price.asc', '<title>t</title><h1>h</h1><link rel="canonical" href="https://x.es/c">')];
$check('canonical to the clean url => fine', false, in_array('filters_canonical', $codes(TechRules::analyze($pagesOk, 'Sitemap: x', false, false)), true));
$pagesNoindex = ['category_sorted' => $page('https://x.es/c?order=p', '<title>t</title><meta name="robots" content="noindex,follow">')];
$check('noindex => fine', false, in_array('filters_canonical', $codes(TechRules::analyze($pagesNoindex, 'Sitemap: x', false, false)), true));
$check('robots without filter rules flagged', true, in_array('robots_no_filter_rules', $codes($t), true));
$check('robots with PrestaShop rules fine', false, in_array('robots_no_filter_rules', $codes(TechRules::analyze($pagesOk, "User-agent: *\nDisallow: /*?order=\nDisallow: /*?q=\nSitemap: x", false, false)), true));
$check('failed sorted sample is not reported as unreachable', false, in_array('page_unreachable', $codes(TechRules::analyze(['category_sorted' => ['url' => 'u', 'error' => 'HTTP 404']], 'Sitemap: x', false, false)), true));

// ---- structure ----
$s = StructureRules::analyze([['id' => 5, 'name' => 'Suelto', 'url' => 'https://x.es/5']], [['id' => 9, 'name' => 'Vacía', 'url' => 'https://x.es/c9']]);
$check('two structure findings', ['struct_orphan_products', 'struct_empty_categories'], array_column($s, 'code'));
$check('label', '#5 Suelto', $s[0]['items'][0]['label']);
$check('nothing wrong => none', [], StructureRules::analyze([], []));

// ---- digest ----
$fi = function ($code, $sev, $title, $n = 1) { return ['code' => $code, 'severity' => $sev, 'title' => $title, 'fix' => 'Arréglalo', 'count' => $n]; };
$prev = ['score' => 60, 'findings' => [$fi('a', 'high', 'Viejo problema'), $fi('b', 'low', 'Se queda')]];
$cur = ['score' => 72, 'findings' => [$fi('b', 'low', 'Se queda'), $fi('c', 'high', 'Problema <nuevo>', 4)],
    'gsc' => ['cur' => ['clicks' => 120, 'impressions' => 5000], 'prev' => ['clicks' => 100, 'impressions' => 5000]]];
$d = DigestBuilder::build($cur, $prev, 'Mi Tienda', 'https://x.es/admin');
$check('subject has score, delta and new problems', 'Mi Tienda · SEO 72/100 (+12) · 1 problemas nuevos', $d['subject']);
$check('html lists new and fixed', true, strpos($d['html'], 'Problema &lt;nuevo&gt; (4)') !== false && strpos($d['html'], 'Viejo problema') !== false);
$check('html escapes', false, strpos($d['html'], '<nuevo>') !== false);
$check('gsc change in text', true, strpos($d['text'], '120 clics (+20%)') !== false);
$check('text has the link', true, strpos($d['text'], 'https://x.es/admin') !== false);
$first = DigestBuilder::build(['score' => 90, 'findings' => []], null, 'T', 'u');
$check('first report: no delta, good news', ['T · SEO 90/100', true], [$first['subject'], strpos($first['text'], 'No hay problemas de prioridad alta') !== false]);

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
