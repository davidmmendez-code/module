<?php
foreach (['SeoFinding', 'ContentRules', 'HtmlInspector', 'SchemaRules', 'SchemaAdvisor'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$node = function ($type, $miss = [], $req = []) { return ['type' => $type, 'top' => true, 'known' => true, 'missing_required' => $req, 'missing_recommended' => $miss, 'json' => '{}']; };
$by = function ($a, $label) { foreach ($a['checks'] as $c) { if (strpos($c['label'], $label) === 0) { return $c; } } return null; };

// the home page of the screenshot: theme declares Organization without sameAs/contact and WebSite twice (one without name)
$home = ['nodes' => [$node('Organization', ['redes sociales (sameAs)', 'contacto']), $node('WebSite', ['nombre']), $node('WebSite'), $node('BreadcrumbList')], 'dups' => ['WebSite' => 2], 'mixed' => false, 'errors' => 0];
$on = ['organization' => true, 'product' => true, 'breadcrumb' => true, 'local' => true];
$a = SchemaAdvisor::advise('home', $home, ['on' => $on, 'auto' => true, 'replace' => false, 'org' => []]);
$t('duplicate WebSite is reported as a problem with the way out', count($a['problems']) === 1 && strpos($a['problems'][0], 'Tu sitio web') === 0 && strpos($a['problems'][0], 'en lugar de los del tema') !== false, json_encode($a['problems']));
$t('social profiles: missing, and it says how', $by($a, 'Perfiles')['status'] === 'todo' && strpos($by($a, 'Perfiles')['detail'], 'Datos de tu empresa') !== false);
$t('logo present in the theme data is recognised', $by($a, 'Logotipo')['status'] === 'ok');
$t('the summary counts what is left', strpos($a['summary'], 'problema') !== false);

$a = SchemaAdvisor::advise('home', $home, ['on' => $on, 'auto' => true, 'replace' => true, 'org' => ['sameas' => ['https://x.com/a'], 'phone' => '600']]);
$t('with replace on, the module takes over the fields it can fill', $by($a, 'Perfiles')['status'] === 'auto' && $by($a, 'Teléfono')['status'] === 'auto' && $by($a, 'Nombre de la empresa')['status'] === 'auto');
$t('replace on: duplicates are handled', strpos($a['problems'][0], 'limpia') !== false);
$t('replace on, but no social profiles filled in: still asks for them', $by(SchemaAdvisor::advise('home', $home, ['on' => $on, 'auto' => true, 'replace' => true, 'org' => []]), 'Perfiles')['status'] === 'todo');

$a = SchemaAdvisor::advise('home', ['nodes' => [], 'dups' => [], 'errors' => 0], ['on' => $on, 'auto' => true, 'replace' => false, 'org' => []]);
$t('nothing declared: the module adds company and website', $by($a, 'Nombre de la empresa')['status'] === 'auto' && $by($a, 'Nombre del sitio web')['status'] === 'auto');
$a = SchemaAdvisor::advise('home', ['nodes' => [], 'dups' => [], 'errors' => 0], ['on' => $on, 'auto' => false, 'replace' => false, 'org' => []]);
$t('automatic adding off: it says what is missing instead', $by($a, 'Nombre de la empresa')['status'] === 'todo');

$prod = ['nodes' => [$node('Product', ['marca']), ['type' => 'Offer', 'top' => false, 'known' => true, 'missing_required' => [], 'missing_recommended' => ['envío'], 'json' => '']], 'dups' => [], 'mixed' => true, 'errors' => 0];
$a = SchemaAdvisor::advise('product', $prod, ['on' => $on, 'auto' => true, 'replace' => false, 'org' => []]);
$t('product with price: ok; rating and shipping are notices that never promise invented data', $by($a, 'Precio')['status'] === 'ok' && $by($a, 'Estrellas')['status'] === 'info' && strpos($by($a, 'Estrellas')['detail'], 'no inventa') !== false && $by($a, 'Gastos')['status'] === 'info');
$t('product and breadcrumb added by the module', $by($a, 'Ruta')['status'] === 'auto' && $by($a, 'Marca')['status'] === 'auto');
$t('product declared twice (JSON-LD + microdata) is a problem', count($a['problems']) === 1 && strpos($a['problems'][0], 'microdatos') !== false);
$t('technical names are translated', SchemaAdvisor::name('Organization') === 'Tu empresa' && SchemaAdvisor::name('Foo') === 'Foo');
$a = SchemaAdvisor::advise('contact', ['nodes' => [], 'dups' => [], 'errors' => 0], ['on' => $on, 'auto' => true, 'replace' => false, 'org' => []]);
$t('pages without rules say all is fine', $a['summary'] === 'Todo en orden.' && $a['checks'] === []);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
