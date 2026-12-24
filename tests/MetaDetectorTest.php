<?php
/**
 * Run with: php tests/MetaDetectorTest.php
 * Checks which requests count as Meta traffic and which UTM fields are kept. Pure PHP.
 */
require __DIR__ . '/../analyst_dimension/classes/MetaDetector.php';

$failures = 0;
$check = function (string $name, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    } else {
        echo "ok:   $name\n";
    }
};

$t = MetaDetector::fromRequest(['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'Verano',
    'utm_content' => 'Anuncio Zapatillas 2', 'utm_term' => 'pelota']);
$check('facebook utm => Meta', true, $t !== null);
$check('campaign is lowercased', 'verano', $t['campaign']);
$check('content keeps its case', 'Anuncio Zapatillas 2', $t['content']);
$check('term kept', 'pelota', $t['term']);
$check('no fbclid flag', 0, $t['fbclid']);

$t = MetaDetector::fromRequest(['utm_source' => 'instagram', 'utm_medium' => 'paid_social']);
$check('instagram utm => Meta', true, $t !== null);

$t = MetaDetector::fromRequest(['fbclid' => 'IwAR123']);
$check('fbclid alone => Meta', true, $t !== null);
$check('fbclid alone => source facebook', 'facebook', $t['source']);
$check('fbclid alone => medium cpc', 'cpc', $t['medium']);
$check('fbclid flag set', 1, $t['fbclid']);

$check('google utm => not Meta', null, MetaDetector::fromRequest(['utm_source' => 'google', 'utm_medium' => 'cpc']));
$check('email utm => not Meta', null, MetaDetector::fromRequest(['utm_source' => 'newsletter', 'utm_medium' => 'email']));
$check('no parameters => not Meta', null, MetaDetector::fromRequest([]));
$check('"fbi" is not Meta', null, MetaDetector::fromRequest(['utm_source' => 'fbi']));

$long = MetaDetector::fromRequest(['utm_source' => 'facebook', 'utm_content' => str_repeat('x', 200)]);
$check('long content cut to 80', 80, strlen($long['content']));

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
