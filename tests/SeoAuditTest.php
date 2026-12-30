<?php
/** Run with: php tests/SeoAuditTest.php — HTML inspection, audit rules and structured data builders. Pure PHP. */
$dir = __DIR__ . '/../gsc_sync/classes/';
foreach (['SeoFinding', 'ContentRules', 'HtmlInspector', 'TechRules', 'StructuredData', 'StoreHours'] as $c) {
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
$codes = function (array $f) { return array_column($f, 'code'); };

// ---- HtmlInspector ----
$html = '<html><head><title>Singer 4423</title><meta name="description" content="Máquina">
<meta name="robots" content="noindex,follow"><link rel="canonical" href="https://x.es/p">
<meta property="og:title" content="Singer"><meta property="og:image" content="">
<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"BreadcrumbList"},{"@type":["Product"],"name":"S","offers":{"@type":"Offer","price":"10"}}]}</script>
</head><body><h1>Singer</h1><h1>Otro</h1><img src="a.jpg" alt="ok"><img src="b.jpg"><img src="c.jpg" alt=" ">
<div itemscope itemtype="http://schema.org/Organization"></div></body></html>';
$x = HtmlInspector::inspect($html);
$check('title', 'Singer 4423', $x['title']);
$check('robots lowercased', 'noindex,follow', $x['robots']);
$check('canonical', 'https://x.es/p', $x['canonical']);
$check('two h1', 2, count($x['h1']));
$check('og ignores empty content', ['og:title' => 'Singer'], $x['og']);
$check('images / without alt', [3, 2], [$x['images'], $x['images_no_alt']]);
$check('types from @graph, nested and microdata', ['BreadcrumbList', 'Product', 'Offer', 'Organization'], HtmlInspector::types($x));
$check('broken html does not throw', true, is_array(HtmlInspector::inspect('<div><p>')));

// ---- ContentRules ----
$mk = function ($type, $id, $name, $title = '', $desc = '', $short = '', $long = '', $images = null) {
    return ['type' => $type, 'id' => $id, 'name' => $name, 'meta_title' => $title, 'meta_description' => $desc,
        'short' => $short, 'long' => $long, 'url' => "https://x.es/$id", 'images' => $images];
};
$longText = str_repeat('texto util ', 30);
$rows = [
    $mk('product', 1, 'Singer 4423', '', '', '', $longText, 0),
    $mk('product', 2, 'Singer 4423', '', str_repeat('d', 100), '', '<p>corto</p>', 2),
    $mk('product', 3, 'Brother XL', 'Brother XL máquina de coser mecánica con 37 puntadas y enhebrador', str_repeat('d', 100), '', $longText, 1),
    $mk('category', 4, 'Máquinas', 'Máquinas de coser', str_repeat('e', 80), '', ''),
];
$f = ContentRules::analyze($rows);
$byCode = array_column($f, null, 'code');
$check('product without images', 1, $byCode['product_no_images']['count']);
$check('meta description missing (only #1)', 1, $byCode['meta_description_missing']['count']);
$check('duplicate title finds the pair', 2, $byCode['title_duplicate']['count']);
$d0 = $byCode['title_duplicate']['items'][0]['detail'] ?? '';
$check('each duplicate says which title is repeated and by how many pages', true, strpos($d0, 'Título que ve Google') !== false && strpos($d0, 'lo comparten 2 páginas') !== false);
$check('duplicate description finds the pair', 2, $byCode['description_duplicate']['count']);
$check('title too long flagged', true, in_array('#3 Brother XL', array_column($byCode['title_length']['items'], 'label'), true));
$check('thin product is #2', ['#2 Singer 4423'], array_column($byCode['product_thin_content']['items'], 'label'));
$check('thin category', 1, $byCode['category_thin_content']['count']);
$check('every finding explains why and how', true, !in_array('', array_merge(array_column($f, 'why'), array_column($f, 'fix')), true));
$check('clean catalogue => no findings', [], ContentRules::analyze([
    $mk('product', 1, 'A producto único', 'Título único de producto A bueno', str_repeat('a', 100), '', $longText, 2)]));

// ---- TechRules ----
$page = function ($url, $facts) { return ['url' => $url, 'facts' => array_merge(HtmlInspector::inspect('<title>t</title><h1>h</h1>'), $facts)]; };
$pages = [
    'home' => $page('https://x.es/', []),
    'product' => $page('https://x.es/p', ['robots' => 'noindex']),
    'contact' => ['url' => 'https://x.es/c', 'error' => 'HTTP 500'],
];
$t = TechRules::analyze($pages, "User-agent: *\nDisallow: /\n", true, true);
$tc = $codes($t);
foreach (['page_unreachable', 'noindex', 'canonical_missing', 'sd_product_missing', 'sd_organization_missing',
    'sd_breadcrumb_missing', 'sd_localbusiness_missing', 'og_missing', 'robots_blocks_all', 'robots_no_sitemap'] as $c) {
    $check("tech finding $c", true, in_array($c, $tc, true));
}
$check('noindex only on product', ['Producto'], array_column(array_column($t, null, 'code')['noindex']['items'], 'label'));
$check('sd findings marked auto when enabled', true, array_column($t, null, 'code')['sd_product_missing']['auto']);
$check('no local business finding without stores', false, in_array('sd_localbusiness_missing', $codes(TechRules::analyze($pages, 'x', false, true)), true));
$check('local business present => no finding', false, in_array('sd_localbusiness_missing', $codes(TechRules::analyze(
    ['home' => $page('https://x.es/', ['jsonld' => [['type' => 'ElectronicsStore', 'keys' => [], 'data' => []]]])], 'Sitemap: x', true, true)), true));

$inc = TechRules::analyze(['product' => $page('https://x.es/p', ['jsonld' => [
    ['type' => 'Product', 'keys' => ['name'], 'data' => ['name' => 'S']],
    ['type' => 'Offer', 'keys' => ['price'], 'data' => ['price' => '10']]]])], 'Sitemap: x', false, false);
$check('incomplete product and offer flagged', true, in_array('sd_product_incomplete', $codes($inc), true) && in_array('sd_offer_incomplete', $codes($inc), true));

$check('robots: block all', true, TechRules::robotsBlocksAll("User-agent: *\nDisallow: /"));
$check('robots: only a folder', false, TechRules::robotsBlocksAll("User-agent: *\nDisallow: /cart"));
$check('robots: other bot blocked only', false, TechRules::robotsBlocksAll("User-agent: BadBot\nDisallow: /"));
$check('robots: allow / wins', false, TechRules::robotsBlocksAll("User-agent: *\nDisallow: /\nAllow: /"));

// ---- Score and order ----
$check('score', 100 - 12 - 5 - 1, SeoFinding::score([['severity' => 'high'], ['severity' => 'medium'], ['severity' => 'low']]));
$check('score floor 0', 0, SeoFinding::score(array_fill(0, 20, ['severity' => 'high'])));
$sorted = SeoFinding::sort([['severity' => 'low', 'count' => 9], ['severity' => 'high', 'count' => 1], ['severity' => 'high', 'count' => 5]]);
$check('sort: severity then count', [[ 'high', 5], ['high', 1], ['low', 9]], array_map(function ($f) { return [$f['severity'], $f['count']]; }, $sorted));

// ---- StructuredData ----
$p = StructuredData::product(['name' => 'S', 'url' => 'https://x.es/p', 'price' => 99.5, 'currency' => 'EUR', 'in_stock' => false,
    'ean13' => '84', 'brand' => 'Singer', 'image' => 'https://x.es/i.jpg']);
$check('offer price 2 decimals', '99.50', $p['offers']['price']);
$check('out of stock', 'https://schema.org/OutOfStock', $p['offers']['availability']);
$check('invalid ean dropped', false, isset($p['gtin13']));
$check('no invented rating', false, isset($p['aggregateRating']) || isset($p['review']));
$check('script escapes </', false, strpos(StructuredData::script(['a' => '</script><b>']), '</script><b>') !== false);
$check('breadcrumb positions', [1, 2], array_column(StructuredData::breadcrumb([['Inicio', 'u1'], ['Cat', 'u2']])['itemListElement'], 'position'));
$check('og only missing props', "<meta property=\"og:image\" content=\"https://x.es/i.jpg\">\n",
    StructuredData::openGraph(['og:title' => 'T', 'og:image' => 'https://x.es/i.jpg'], ['og:title']));
$check('og escapes quotes', true, strpos(StructuredData::openGraph(['og:title' => 'a"b'], []), 'a&quot;b') !== false);

// ---- StoreHours ----
$hours = [['09:00 - 13:00', '16:30-20:00'], ['9h00 - 14h00'], [], [], [], [], []];
$spec = StoreHours::specs(json_encode($hours));
$check('three slots', 3, count($spec));
$check('slot 2 day and times', ['Monday', '16:30', '20:00'], [$spec[1]['dayOfWeek'], $spec[1]['opens'], $spec[1]['closes']]);
$check('9h00 format', ['Tuesday', '09:00'], [$spec[2]['dayOfWeek'], $spec[2]['opens']]);
$check('serialized value', 3, count(StoreHours::specs(serialize($hours))));
$check('garbage => empty', [], StoreHours::specs('???'));
$check('localBusiness geo and hours', true, isset(StructuredData::localBusiness(['name' => 'T', 'url' => 'u', 'street' => 's', 'city' => 'c',
    'postcode' => 'p', 'country' => 'ES', 'lat' => 41.1, 'lng' => 2.1, 'hours' => $spec])['geo']));

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
