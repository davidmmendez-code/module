<?php
/**
 * Run with: php tests/run.php
 * Pure PHP, no network: the crawler test starts PHP's built-in server on a local fixture site.
 */
require __DIR__ . '/../src/autoload.php';

use Seo\{Auditor, Competitors, Crawler, Fetcher, Keywords, PageParser, RobotsTxt, Runner, Storage, Url};

// The crawler test below talks to 127.0.0.1; the SSRF tests turn the guard back on explicitly.
putenv('SEO_ALLOW_PRIVATE=1');

$failures = 0;
$check = function (string $name, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    } else {
        echo "ok:   $name\n";
    }
};

// ---- Url ----
$check('relative path', 'https://a.com/dir/b', Url::resolve('https://a.com/dir/page', 'b'));
$check('parent path', 'https://a.com/b', Url::resolve('https://a.com/dir/page', '../b'));
$check('root path', 'https://a.com/x?y=1', Url::resolve('https://a.com/dir/', '/x?y=1'));
$check('protocol-relative', 'https://cdn.com/x', Url::resolve('https://a.com/', '//cdn.com/x'));
$check('fragment dropped', 'https://a.com/p', Url::resolve('https://a.com/', '/p#top'));
$check('mailto ignored', null, Url::resolve('https://a.com/', 'mailto:x@a.com'));
$check('host lowercased', 'https://a.com/', Url::normalize('HTTPS://A.COM'));
$check('www same site', true, Url::sameSite('https://www.a.com/x', 'https://a.com/'));
$check('subdomain other site', false, Url::sameSite('https://blog.a.com/', 'https://a.com/'));
$check('input without scheme', 'https://a.com/', Url::fromInput('a.com'));

// ---- robots.txt ----
$r = new RobotsTxt("User-agent: *\nDisallow: /carrito/\nDisallow: /*?s=\nAllow: /carrito/publico\nCrawl-delay: 10\nSitemap: https://a.com/sm.xml");
$check('robots disallow', false, $r->isAllowed('https://a.com/carrito/1'));
$check('robots longest allow wins', true, $r->isAllowed('https://a.com/carrito/publico'));
$check('robots wildcard', false, $r->isAllowed('https://a.com/buscar?s=x'));
$check('robots default allow', true, $r->isAllowed('https://a.com/producto'));
$check('robots crawl-delay', 10.0, $r->crawlDelay);
$check('robots sitemap', ['https://a.com/sm.xml'], $r->sitemaps);
$check('robots empty disallow allows', false, (new RobotsTxt("User-agent: *\nDisallow:"))->blocksEverything());
$check('robots blocks all', true, (new RobotsTxt("User-agent: *\nDisallow: /"))->blocksEverything());
$check('robots specific agent group', true, (new RobotsTxt("User-agent: *\nDisallow: /\n\nUser-agent: SeoAnalyzerBot\nDisallow: /x"))->isAllowed('https://a.com/y'));

// ---- Page parser ----
$p = PageParser::parse(file_get_contents(__DIR__ . '/fixtures/page.html'), 'https://ejemplo.com/cat/maquinas');
$check('title with accents', 'Máquinas de coser Singer | Tienda Ejemplo', $p['title']);
$check('meta description', 'Compra máquinas de coser Singer con envío en 24 h.', $p['meta_description']);
$check('canonical resolved', 'https://ejemplo.com/maquinas-singer', $p['canonical']);
$check('lang', 'es', $p['lang']);
$check('viewport', true, $p['viewport']);
$check('h1', ['Máquinas de coser Singer'], $p['h1']);
$check('schema types from @graph', ['Product', 'BreadcrumbList'], $p['schema_types']);
$check('hreflang', ['pt' => 'https://ejemplo.com/pt/maquinas-singer'], $p['hreflang']);
$check('internal links (www counts as internal)', ['https://ejemplo.com/overlock', 'https://www.ejemplo.com/bordadoras', 'https://ejemplo.com/repuestos/'], array_column($p['internal_links'], 'url'));
$check('external nofollow', [true], array_column($p['external_links'], 'nofollow'));
$check('images without alt', 1, $p['images_without_alt']);
$check('mixed content', 1, $p['mixed_content']);
$check('script text excluded', false, str_contains($p['text'], 'no cuenta'));
$check('og title', 'Máquinas Singer', $p['og']['og:title']);

// ---- Keywords ----
$check('ngrams skip stopword edges', ['maquinas', 'maquinas de coser', 'coser'], Keywords::ngrams('las máquinas de coser'));
$check('ngrams skip repeated words', false, in_array('singer singer', Keywords::ngrams('singer singer'), true));

$check('key singularises', 'maquina de coser', Keywords::key('maquinas de coser'));
$check('key -es plural', 'industrial', Keywords::key('industriales'));
$check('key keeps short words', 'dtf', Keywords::key('dtf'));

// ---- Auditor (synthetic crawl) ----
$page = fn(string $url, array $o = []) => $o + [
    'url' => $url, 'final_url' => $url, 'status' => 200, 'error' => null, 'redirects' => [], 'time_ms' => 100, 'bytes' => 1000,
    'depth' => 1, 'in_sitemap' => true, 'is_html' => true, 'x_robots' => '', 'hsts' => true, 'content_hash' => md5($url),
    'title' => 'Título suficientemente largo para ' . $url, 'meta_description' => str_repeat('descripción ', 10), 'meta_robots' => '',
    'canonical' => null, 'lang' => 'es', 'viewport' => true, 'charset' => true, 'h1' => ['H1'], 'h2' => [], 'h3' => [],
    'word_count' => 400, 'text' => 'texto', 'internal_links' => [], 'external_links' => [], 'nofollow_links' => 0,
    'images' => 0, 'images_without_alt' => 0, 'images_without_dimensions' => 0, 'hreflang' => [], 'schema_types' => ['Product'],
    'og' => ['og:title' => 'x'], 'twitter_card' => false, 'scripts' => 0, 'stylesheets' => 0, 'inline_bytes' => 0, 'mixed_content' => 0,
    'inlinks' => 3, 'cms' => null,
];
$crawl = [
    'origin' => 'https://a.com', 'site' => 'a.com',
    'robots' => ['exists' => true, 'blocks_all' => false, 'crawl_delay' => null], 'sitemap' => ['found' => true, 'url_count' => 5],
    'pages' => [
        $page('https://a.com/', ['depth' => 0, 'internal_links' => [['url' => 'https://a.com/rota', 'nofollow' => false, 'anchor' => '']]]),
        $page('https://a.com/rota', ['status' => 404, 'is_html' => false]),
        $page('https://a.com/b', ['title' => 'Mismo título repetido aquí', 'meta_description' => null]),
        $page('https://a.com/c', ['title' => 'Mismo título repetido aquí', 'h1' => [], 'word_count' => 80]),
        $page('https://a.com/d', ['meta_robots' => 'noindex,follow']),
    ],
];
$audit = Auditor::audit($crawl);
$ids = array_column($audit['issues'], 'count', 'id');
$check('404 detected', 1, $ids['http_4xx'] ?? 0);
$check('broken link detected', 1, $ids['broken_internal_link'] ?? 0);
$check('duplicate titles', 2, $ids['duplicate_title'] ?? 0);
$check('missing description', 1, $ids['missing_description'] ?? 0);
$check('missing h1', 1, $ids['missing_h1'] ?? 0);
$check('thin content', 1, $ids['thin_content'] ?? 0);
$check('noindex page reported', 1, $ids['noindex_page'] ?? 0);
$check('noindex page in sitemap', true, in_array('https://a.com/d', array_column($audit['issues'][array_search('sitemap_bad_url', array_column($audit['issues'], 'id'))]['urls'], 'url'), true));
$check('errors sorted first', 'error', $audit['issues'][0]['sev']);
$check('health below 100', true, $audit['health'] < 100 && $audit['health'] > 0);
$clean = Auditor::audit(['pages' => [$page('https://a.com/', ['depth' => 0])]] + $crawl);
$check('clean site scores 100', 100, $clean['health']);

// ---- Competitor gap ----
$prof = fn(array $terms) => array_combine(array_column($terms, 'term'), $terms);
$t = fn($term, $score, $title = 1) => ['term' => $term, 'score' => $score, 'pages' => 1, 'in_title' => $title, 'in_h1' => 0, 'top_url' => "https://x/$term"];
$gap = Competitors::keywordGap(
    $prof([$t('overlock', 50), $t('bordadoras', 2, 0), $t('reparacion', 30)]),
    ['r1.com' => $prof([$t('overlock', 40), $t('bordadoras', 60), $t('remalladoras', 30)]), 'r2.com' => $prof([$t('remalladoras', 20)])]
);
$check('gap missing', ['remalladoras'], array_column($gap['missing'], 'term'));
$check('gap missing counts competitors', 2, $gap['missing'][0]['competitors']);
$check('gap weak', ['bordadoras'], array_column($gap['weak'], 'term'));
$check('gap shared', ['overlock'], array_column($gap['shared'], 'term'));
$check('gap unique', ['reparacion'], array_column($gap['unique'], 'term'));
$gap = Competitors::keywordGap($prof([$t('coser', 5)]), ['maquinasdioni.com' => $prof([$t('dioni', 90), $t('maquina', 40)]), 'r2.com' => $prof([$t('maquina', 10)])]);
$check('gap ignores competitor brand', ['maquina'], array_column($gap['missing'], 'term'));
$gap = Competitors::keywordGap($prof([$t('maquina de coser', 50)]), ['r.com' => $prof([$t('coser', 40), $t('bobina', 30)])]);
$check('gap: word inside one of my phrases is not missing', ['bobina'], array_column($gap['missing'], 'term'));

// ---- Crawler end to end against a local fixture site ----
$docroot = sys_get_temp_dir() . '/seo-fixture-' . getmypid();
@mkdir($docroot);
file_put_contents($docroot . '/router.php', <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$host = 'http://' . $_SERVER['HTTP_HOST'];
$page = fn($title, $body) => "<html lang=\"es\"><head><title>$title</title><meta name=\"viewport\" content=\"width=device-width\"></head><body><h1>$title</h1>$body</body></html>";
switch ($path) {
    case '/robots.txt': header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /privado\nSitemap: $host/sitemap.xml"; break;
    case '/sitemap.xml': header('Content-Type: application/xml'); echo "<?xml version=\"1.0\"?><urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"><url><loc>$host/</loc></url><url><loc>$host/huerfana</loc></url></urlset>"; break;
    case '/': echo $page('Inicio de la tienda de costura', '<a href="/a">A</a> <a href="/viejo">viejo</a> <a href="/privado">p</a> <a href="/rota">rota</a>'); break;
    case '/a': echo $page('Página A sobre overlock', '<a href="/">home</a>'); break;
    case '/viejo': header('Location: /a', true, 301); break;
    case '/huerfana': echo $page('Página huérfana de bordadoras', 'sin enlaces'); break;
    case '/privado': echo $page('Privado', ''); break;
    default: http_response_code(404); echo $page('No encontrado', '');
}
PHP);
$port = 18000 + getmypid() % 1000;
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $docroot . '/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
try {
    $crawler = new Crawler();
    $crawler->delayMs = 0;
    $result = $crawler->crawl("http://127.0.0.1:$port/");
    $byUrl = array_column($result['pages'], null, 'url');
    $base = "http://127.0.0.1:$port";
    $check('crawler: robots-blocked url skipped', [$base . '/privado'], $result['robots']['blocked_urls']);
    $check('crawler: sitemap read', 2, $result['sitemap']['url_count']);
    $check('crawler: 404 recorded', 404, $byUrl[$base . '/rota']['status'] ?? null);
    $check('crawler: redirect recorded', [$base . '/viejo'], $byUrl[$base . '/viejo']['redirects'] ?? null);
    $check('crawler: orphan found via sitemap (no link depth)', true, isset($byUrl[$base . '/huerfana']) && $byUrl[$base . '/huerfana']['depth'] === null);
    $check('crawler: inlinks counted', 1, $byUrl[$base . '/a']['inlinks'] ?? null);
    $report = Runner::buildReport($result);
    $ids = array_column($report['audit']['issues'], 'id');
    $check('report: orphan page flagged', true, in_array('orphan_page', $ids, true));
    $check('report: broken link flagged', true, in_array('broken_internal_link', $ids, true));
    $check('report: internal redirect link flagged', true, in_array('internal_redirect_link', $ids, true));
    $check('report: page text dropped', false, isset($report['crawl']['pages'][0]['text']));

    // One-shot report (what the GitHub Action runs): two aliases of the same fixture act as "site" and "competitor".
    $out = sys_get_temp_dir() . '/seo-report-test-' . getmypid() . '.html';
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../bin/seo') . ' report ' . escapeshellarg("http://127.0.0.1:$port/")
        . ' ' . escapeshellarg("http://localhost:$port/") . ' --max=10 --out=' . escapeshellarg($out) . ' 2>&1';
    exec($cmd, $lines, $code);
    $html = is_file($out) ? file_get_contents($out) : '';
    $check('report: command succeeds', 0, $code);
    $check('report: has audit section', true, str_contains($html, 'Auditoría: 127.0.0.1 (tu web)'));
    $check('report: has gap section', true, str_contains($html, 'Gap de contenido'));
    $check('report: has both sites', true, str_contains($html, 'Auditoría: localhost'));
    $check('report: no forms or scripts', false, str_contains($html, '<form') || str_contains($html, '<script'));
    $check('report: is self-contained', false, (bool) preg_match('#<link[^>]+stylesheet|<script src#', $html));
    @unlink($out);

    $threw = false;
    try {
        (new Crawler())->crawl('http://127.0.0.1:1/');
    } catch (RuntimeException $e) {
        $threw = true;
    }
    $check('crawler: unreachable site throws', true, $threw);
} finally {
    proc_terminate($server);
    @unlink($docroot . '/router.php');
    @rmdir($docroot);
}

// ---- SSRF guard ----
foreach (['127.0.0.1' => false, '10.1.2.3' => false, '192.168.0.5' => false, '172.16.9.9' => false, '169.254.169.254' => false,
          '100.64.1.1' => false, '0.0.0.0' => false, '::1' => false, 'fd00::1' => false, 'fe80::1' => false, '::ffff:127.0.0.1' => false,
          '93.184.216.34' => true, '8.8.8.8' => true, '2606:4700:4700::1111' => true] as $ip => $public) {
    $check("isPublicIp($ip)", $public, Fetcher::isPublicIp($ip));
}
$strict = new Fetcher();
$strict->allowPrivate = false;
foreach (['http://127.0.0.1/', 'http://localhost/', 'http://169.254.169.254/latest/meta-data/', 'http://[::1]/', 'http://example.com:22/'] as $u) {
    $r = $strict->get($u);
    $check("blocked: $u", [0, true], [$r['status'], $r['error'] !== null && str_contains($r['error'], 'no permitida')]);
}

// ---- Run queue ----
$dir = sys_get_temp_dir() . '/seo-store-' . getmypid();
$st = new Storage($dir);
$pid = $st->createProject('t', 'https://a.com/', ['https://b.com/'], 50);
$r1 = $st->createRun($st->project($pid));
$r2 = $st->createRun($st->project($pid));
$check('queue: oldest queued run first', $r1, (int) $st->nextQueuedRun()['id']);
$st->setRun($r1, 'running');
$st->updateAnalysis((int) $st->analyses($r1)[0]['id'], ['status' => 'running']);
$check('queue: interrupted runs are failed', 1, $st->failInterrupted());
$check('queue: interrupted run marked error', 'error', $st->run($r1)['status']);
$check('queue: interrupted analyses marked error', ['error', 'error'], array_column($st->analyses($r1), 'status'));
$check('queue: next queued is the second run', $r2, (int) $st->nextQueuedRun()['id']);
array_map('unlink', glob($dir . '/*.*') ?: []);
@rmdir($dir . '/reports');
@rmdir($dir);

echo $failures ? "\n$failures FAILED\n" : "\nAll tests passed\n";
exit($failures ? 1 : 0);
