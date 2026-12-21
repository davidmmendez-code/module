<?php
/** Run with: php tests/GscSitemapTest.php — sitemap XML and key encryption. Pure PHP. */
require __DIR__ . '/../gsc_sync/classes/SitemapBuilder.php';
require __DIR__ . '/../gsc_sync/classes/GscSecret.php';

$failures = 0;
$check = function (string $name, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    } else {
        echo "ok:   $name\n";
    }
};

$xml = SitemapBuilder::build([
    ['loc' => 'https://x.es/a?b=1&c=2', 'lastmod' => '2026-12-01 10:00:00'],
    ['loc' => 'https://x.es/a?b=1&c=2', 'lastmod' => '2026-12-02 10:00:00'],
    ['loc' => 'https://x.es/sin-fecha', 'lastmod' => '0000-00-00 00:00:00'],
    ['loc' => 'javascript:alert(1)', 'lastmod' => null],
    ['loc' => 'https://x.es/futuro', 'lastmod' => '2999-01-01 00:00:00'],
]);
$check('valid XML', true, simplexml_load_string($xml) !== false);
$check('three urls (duplicate and bad scheme dropped)', 3, substr_count($xml, '<url>'));
$check('ampersand escaped', true, strpos($xml, 'b=1&amp;c=2') !== false);
$check('real lastmod kept', true, strpos($xml, '<lastmod>2026-12-01T10:00:00') !== false);
$check('only the valid date gets a lastmod', 1, substr_count($xml, '<lastmod>'));
$check('future date => no lastmod', false, strpos($xml, '2999') !== false);
$check('lastmod null', '', SitemapBuilder::lastmod(null));

$enc = GscSecret::encrypt('{"private_key":"abc"}', 'cookie-key');
$check('ciphertext hides plaintext', false, strpos($enc, 'private_key') !== false);
$check('decrypts', '{"private_key":"abc"}', GscSecret::decrypt($enc, 'cookie-key'));
$check('wrong secret => empty', '', GscSecret::decrypt($enc, 'other'));
$check('plain legacy value => empty', '', GscSecret::decrypt('{"a":1}', 'cookie-key'));
$check('tampered => empty', '', GscSecret::decrypt(substr($enc, 0, -3) . 'AAA', 'cookie-key'));

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
