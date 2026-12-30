<?php
foreach (['SeoFinding', 'ContentRules', 'HtmlInspector', 'StructuredData', 'SchemaCleaner'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$ld = function (array $d, string $attr = '') { return '<script type="application/ld+json"' . $attr . '>' . json_encode($d) . '</script>'; };
$types = ['Organization', 'WebSite'];
$org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Tema'];
$site = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Tema', 'url' => 'https://t.es'];
$prod = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'P', 'brand' => ['@type' => 'Brand', 'name' => 'B'], 'publisher' => ['@type' => 'Organization', 'name' => 'X']];

$html = '<head>' . $ld($org) . $ld($site) . $ld($site) . $ld($prod) . '<title>x</title></head>';
$out = SchemaCleaner::strip($html, $types);
$t('theme Organization and both WebSite blocks removed', substr_count($out, 'application/ld+json') === 1 && strpos($out, '"Product"') !== false);
$t('a nested Organization inside Product is untouched', strpos($out, '"publisher"') !== false);
$t('rest of the page intact', strpos($out, '<title>x</title>') !== false);

$mine = StructuredData::script(StructuredData::organization('Mi Tienda', 'https://t.es/', null));
$out = SchemaCleaner::strip($ld($org) . $mine, $types);
$t('the module\'s own block (data-seorganic) is kept', strpos($out, 'Mi Tienda') !== false && strpos($out, '"Tema"') === false);

$graph = ['@context' => 'https://schema.org', '@graph' => [$org, ['@type' => 'WebPage', 'name' => 'Inicio'], $site]];
$out = SchemaCleaner::strip($ld($graph), $types);
$t('a @graph keeps the entities that are not replaced', strpos($out, 'WebPage') !== false && strpos($out, 'Organization') === false && strpos($out, 'WebSite') === false, $out);
$decoded = json_decode(preg_replace('~^.*?>(.*)</script>$~s', '$1', $out), true);
$t('and stays valid JSON', is_array($decoded) && count($decoded['@graph']) === 1);
$all = ['@context' => 'https://schema.org', '@graph' => [$org, $site]];
$t('a @graph with only replaced entities is removed', SchemaCleaner::strip($ld($all), $types) === '');
$t('a list of entities is handled too', SchemaCleaner::strip($ld([$org, $site]), $types) === '');
$broken = '<script type="application/ld+json">{"@type": "Organization",}</script>';
$t('broken JSON is left for the audit to report', SchemaCleaner::strip($broken, $types) === $broken);
$t('no types, or no JSON-LD: nothing changes', SchemaCleaner::strip($html, []) === $html && SchemaCleaner::strip('<p>hola</p>', $types) === '<p>hola</p>');
$t('attribute order does not matter', SchemaCleaner::strip('<script data-x="1" type=\'application/ld+json\'>' . json_encode($org) . '</script>', $types) === '');
$scan = HtmlInspector::inspect('<html><head>' . $mine . '</head></html>');
$t('the audit still reads the module\'s blocks', count($scan['jsonld']) === 1 && $scan['jsonld'][0]['type'] === 'Organization');
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
