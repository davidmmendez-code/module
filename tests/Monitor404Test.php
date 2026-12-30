<?php
/** Run with: php tests/Monitor404Test.php — 404 path handling, redirect validation and suggestions. Pure PHP. */
$dir = __DIR__ . '/../gsc_sync/classes/';
foreach (['SeoFinding', 'ContentRules', 'Rules404', 'RedirectSuggester'] as $c) {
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

// ---- paths ----
$check('query and trailing slash dropped, lowercased', '/12-singer-4423.html', Rules404::normalizePath('/12-Singer-4423.html/?utm_source=x'));
$check('duplicate slashes collapsed', '/a/b', Rules404::normalizePath('//a///b/'));
$check('root stays root', '/', Rules404::normalizePath('/?x=1'));
$check('encoded path decoded', '/máquina', Rules404::normalizePath('/M%C3%A1QUINA'));
$check('control characters rejected', null, Rules404::normalizePath("/a%0Ab"));
$check('too long rejected', null, Rules404::normalizePath('/' . str_repeat('a', 600)));
foreach (['/wp-login.php', '/.env', '/img/foo.jpg', '/themes/x/app.js', '/phpmyadmin/index.php', '/backup.zip'] as $n) {
    $check("noise: $n", true, Rules404::isNoise($n));
}
foreach (['/12-singer-4423.html', '/maquinas-de-coser', '/blog/nota-1'] as $n) {
    $check("not noise: $n", false, Rules404::isNoise($n));
}

// ---- redirect targets (open redirect and header injection) ----
$check('path ok', '/maquinas', Rules404::validateTarget(' /maquinas ', 'x.es'));
$check('same host ok', 'https://www.x.es/a', Rules404::validateTarget('https://www.x.es/a', 'x.es'));
$check('other host refused', null, Rules404::validateTarget('https://evil.com/a', 'x.es'));
$check('protocol-relative refused', null, Rules404::validateTarget('//evil.com/a', 'x.es'));
$check('javascript refused', null, Rules404::validateTarget('javascript:alert(1)', 'x.es'));
$check('newline refused', null, Rules404::validateTarget("/a\r\nSet-Cookie: x=1", 'x.es'));
$check('backslash refused', null, Rules404::validateTarget('/\\evil.com', 'x.es'));
$check('empty refused', null, Rules404::validateTarget('  ', 'x.es'));
$check('lookalike host refused', null, Rules404::validateTarget('https://x.es.evil.com/', 'x.es'));
$check('external referer', true, Rules404::isExternalReferer('https://www.google.com/search?q=x', 'x.es'));
$check('own referer', false, Rules404::isExternalReferer('https://www.x.es/cat', 'x.es'));
$check('no referer', false, Rules404::isExternalReferer('', 'x.es'));

// ---- finding ----
$rows = [
    ['path' => '/viejo-1', 'hits' => 10, 'referer' => 'https://blog.com/post', 'external_ref' => 1],
    ['path' => '/viejo-2', 'hits' => 4, 'referer' => '', 'external_ref' => 0],
    ['path' => '/typo', 'hits' => 1, 'referer' => '', 'external_ref' => 0],
];
$f = Rules404::finding($rows, 'https://x.es/');
$check('typo with 1 hit ignored', 2, $f['count']);
$check('inbound link => high', 'high', $f['severity']);
$check('label with referer host', '/viejo-1 · 10 visitas · enlace desde blog.com', $f['items'][0]['label']);
$check('item url absolute', 'https://x.es/viejo-1', $f['items'][0]['url']);
$check('without inbound links => medium', 'medium', Rules404::finding([$rows[1]], 'https://x.es')['severity']);
$check('nothing pending => no finding', null, Rules404::finding([$rows[2]], 'https://x.es'));

// ---- suggestions ----
$cands = [
    ['type' => 'product', 'id' => 7, 'slug' => 'singer-4423-maquina-de-coser'],
    ['type' => 'product', 'id' => 8, 'slug' => 'brother-xl-2800'],
    ['type' => 'category', 'id' => 3, 'slug' => 'maquinas-de-coser'],
];
$check('path tokens drop id and extension', ['singer', 'maquina', 'coser'], RedirectSuggester::pathTokens('/12-singer-maquina-coser-4423.html'));
$s = RedirectSuggester::suggest('/12-singer-4423-maquina-de-coser.html', $cands);
$check('old product URL => same product', ['product', 7], [$s['type'], $s['id']]);
$s = RedirectSuggester::suggest('/categoria/3-maquinas-coser', $cands);
$check('old category URL => category', ['category', 3], [$s['type'], $s['id']]);
$check('nothing close => null', null, RedirectSuggester::suggest('/9-bicicleta-azul.html', $cands));
$check('only numbers => null', null, RedirectSuggester::suggest('/123', $cands));
$check('no candidates => null', null, RedirectSuggester::suggest('/singer', []));

foreach (['/llms.txt', '/meta.json', '/config.json', '/search', '/z0f76a1d14fd21a8fb5fd0d03e0fdc3d3cedae52f', '/>✔', '/sitemap.xml'] as $p) {
    $check('noise is not reported: ' . $p, true, Rules404::isNoise($p));
}
foreach (['/12-singer.html', '/categoria-vieja', '/blog/como-enhebrar'] as $p) {
    $check('real pages are still reported: ' . $p, false, Rules404::isNoise($p));
}

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
