<?php
foreach (['SeoFinding', 'ContentRules', 'HtmlInspector', 'StructuredData', 'SchemaRules'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$page = function (string $head, string $body = '') { return '<html><head><title>x</title>' . $head . '</head><body>' . $body . '</body></html>'; };
$ld = function (array $d) { return '<script type="application/ld+json">' . json_encode($d) . '</script>'; };
$facts = function (string $html) { return ['url' => 'https://t.es/p', 'facts' => HtmlInspector::inspect($html)]; };
$codes = function (array $r) { return array_column($r['findings'], 'code'); };

// complete product: no findings about it
$full = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Singer', 'image' => 'https://t.es/i.jpg', 'description' => 'd', 'sku' => 'S1', 'brand' => ['@type' => 'Brand', 'name' => 'Singer'],
    'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 10],
    'offers' => ['@type' => 'Offer', 'url' => 'https://t.es/p', 'price' => '99.00', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock', 'priceValidUntil' => '2027-01-01', 'itemCondition' => 'x', 'shippingDetails' => ['a'], 'hasMerchantReturnPolicy' => ['a']]];
$r = SchemaRules::analyze(['product' => $facts($page($ld($full)))]);
$t('complete product has no findings', $r['findings'] === [], json_encode($codes($r)));
$types = array_column($r['pages']['product']['nodes'], 'type');
$t('nested Offer/Brand/AggregateRating are listed but not as top level', in_array('Offer', $types, true) && !array_values(array_filter($r['pages']['product']['nodes'], function ($n) { return $n['type'] === 'Offer'; }))[0]['top']);
$t('top level node keeps pretty JSON, nested does not', strpos($r['pages']['product']['nodes'][0]['json'], '"@type": "Product"') !== false);

// product missing brand/sku/rating, offer without shipping
$p = $full; unset($p['brand'], $p['sku'], $p['aggregateRating']); unset($p['offers']['shippingDetails'], $p['offers']['hasMerchantReturnPolicy']);
$r = SchemaRules::analyze(['product' => $facts($page($ld($p)))]);
$t('recommended product data flagged', in_array('sd_product_recommended', $codes($r), true));
$t('missing list names brand and reference', strpos(json_encode($r['findings'][0], JSON_UNESCAPED_UNICODE), 'marca') !== false);
$t('offer without shipping/returns flagged', in_array('sd_offer_recommended', $codes($r), true));

// duplicates: same Product twice at top level; nested Organization (publisher) does not count
$r = SchemaRules::analyze(['product' => $facts($page($ld($full) . $ld($full)))]);
$t('duplicate Product detected', in_array('sd_duplicate_type', $codes($r), true));
$withPublisher = $full; $withPublisher['publisher'] = ['@type' => 'Organization', 'name' => 'X'];
$r = SchemaRules::analyze(['product' => $facts($page($ld($withPublisher) . $ld(['@type' => 'Organization', 'name' => 'Tienda', 'url' => 'https://t.es', 'logo' => 'l', 'sameAs' => ['https://fb.com/x'], 'contactPoint' => ['@type' => 'ContactPoint']])))]);
$t('nested Organization is not a duplicate', !in_array('sd_duplicate_type', $codes($r), true), json_encode($codes($r)));
$graph = ['@context' => 'https://schema.org', '@graph' => [$full, ['@type' => 'WebSite', 'name' => 'T', 'url' => 'https://t.es'], ['@type' => 'WebSite', 'name' => 'T', 'url' => 'https://t.es']]];
$r = SchemaRules::analyze(['home' => $facts($page($ld($graph)))]);
$t('@graph entities count as top level (duplicate WebSite)', in_array('sd_duplicate_type', $codes($r), true));

// broken JSON
$r = SchemaRules::analyze(['product' => $facts($page('<script type="application/ld+json">{"@type": "Product", "name": "x",}</script>' . $ld($full)))]);
$t('invalid JSON-LD block detected', in_array('sd_invalid_json', $codes($r), true) && $r['pages']['product']['errors'] === 1);

// mixed formats
$r = SchemaRules::analyze(['product' => $facts($page($ld($full), '<div itemscope itemtype="https://schema.org/Product"></div>'))]);
$t('JSON-LD plus microdata Product flagged', in_array('sd_mixed_formats', $codes($r), true));

// breadcrumb
$bad = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [['@type' => 'ListItem', 'name' => 'Inicio'], ['@type' => 'ListItem', 'position' => 2, 'name' => 'X']]];
$r = SchemaRules::analyze(['category' => $facts($page($ld($bad)))]);
$t('breadcrumb item without position flagged', in_array('sd_breadcrumb_invalid', $codes($r), true));
$good = $bad; $good['itemListElement'][0]['position'] = 1;
$t('valid breadcrumb passes', !in_array('sd_breadcrumb_invalid', $codes(SchemaRules::analyze(['category' => $facts($page($ld($good)))])), true));

// local business and organization
$store = ['@context' => 'https://schema.org', '@type' => 'Store', 'name' => 'Tienda'];
$r = SchemaRules::analyze(['home' => $facts($page($ld($store) . $ld(['@type' => 'Organization', 'name' => 'T'])))]);
$t('Store without address/phone/hours flagged', in_array('sd_localbusiness_incomplete', $codes($r), true));
$t('Organization without logo/sameAs/contact flagged', in_array('sd_organization_recommended', $codes($r), true));

// our own builders produce what the rules ask for
$org = StructuredData::organization('Tienda', 'https://t.es/', 'https://t.es/logo.png', ['sameas' => ['https://facebook.com/t', 'javascript:x', 'no-url'], 'phone' => '+34 600 000 000', 'email' => 'a@b.es']);
$t('organization builder: only http(s) profiles, contact point', $org['sameAs'] === ['https://facebook.com/t'] && $org['contactPoint']['telephone'] === '+34 600 000 000');
[$req, $rec] = SchemaRules::check('Organization', $org);
$t('our organization satisfies the rules', $req === [] && $rec === [], json_encode([$req, $rec], JSON_UNESCAPED_UNICODE));
[$req, $rec] = SchemaRules::check('Product', StructuredData::product(['name' => 'N', 'url' => 'u', 'image' => 'i', 'description' => 'd', 'sku' => 's', 'brand' => 'B', 'price' => 10, 'currency' => 'EUR', 'in_stock' => true]));
$t('our product has every required field', $req === [], json_encode($req, JSON_UNESCAPED_UNICODE));
$t('pages with errors or unknown kinds are skipped', SchemaRules::analyze(['home' => ['url' => 'u', 'error' => 'HTTP 500'], 'weird' => $facts($page(''))]) === ['pages' => [], 'findings' => []]);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
