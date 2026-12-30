<?php
/**
 * Run with: php tests/GscClientTest.php
 * Checks the JWT signature and the requests sent to Google, with a fake transport. Pure PHP.
 */
require __DIR__ . '/../gsc_sync/classes/GscClient.php';

$failures = 0;
$check = function (string $name, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "FAIL: $name\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    } else {
        echo "ok:   $name\n";
    }
};

$res = openssl_pkey_new(['private_key_bits' => 2048]);
openssl_pkey_export($res, $pem);
$pub = openssl_pkey_get_details($res)['key'];
$key = ['client_email' => 'bot@proj.iam.gserviceaccount.com', 'private_key' => $pem];

$jwt = GscAuth::assertion($key, GscClient::SC_SCOPE, 1000);
[$h, $c, $s] = explode('.', $jwt);
$claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
$check('jwt iss', 'bot@proj.iam.gserviceaccount.com', $claims['iss']);
$check('jwt scope', GscClient::SC_SCOPE, $claims['scope']);
$check('jwt exp', 4600, $claims['exp']);
$check('jwt signature verifies', 1, openssl_verify("$h.$c", base64_decode(strtr($s, '-_', '+/')), $pub, OPENSSL_ALGO_SHA256));

$bad = false;
try { GscAuth::assertion(['client_email' => 'x'], 's', 1); } catch (InvalidArgumentException $e) { $bad = true; }
$check('missing private_key throws', true, $bad);

$calls = [];
$transport = function ($m, $u, $h, $b) use (&$calls) {
    $calls[] = [$m, $u, $h, $b];
    return strpos($u, 'oauth2') !== false ? [200, '{"access_token":"tok"}'] : [200, '{}'];
};
$client = new GscClient($key, $transport);
$client->submitSitemap('sc-domain:ejemplo.es', 'https://ejemplo.es/sitemap.xml');
$check('token request first', 'POST', $calls[0][0]);
$check('sitemap PUT url', 'https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aejemplo.es/sitemaps/https%3A%2F%2Fejemplo.es%2Fsitemap.xml', $calls[1][1]);
$check('sitemap PUT method', 'PUT', $calls[1][0]);
$check('bearer header', 'Authorization: Bearer tok', $calls[1][2][0]);

$check('sitemap sends no body', '', $calls[1][3]);

$err = new GscClient($key, function ($m, $u, $h, $b) {
    return strpos($u, 'oauth2') !== false ? [200, '{"access_token":"t"}'] : [403, '{"error":{"message":"User does not have permission"}}'];
});
$msg = '';
try { $err->submitSitemap('s', 'm'); } catch (RuntimeException $e) { $msg = $e->getMessage(); }
$check('api error surfaced', 'Google API 403: User does not have permission', $msg);


// listSites parses permission levels
$lister = new GscClient($key, function ($m, $u, $h, $b) {
    return strpos($u, 'oauth2') !== false ? [200, '{"access_token":"t"}']
        : [200, '{"siteEntry":[{"siteUrl":"sc-domain:a.es","permissionLevel":"siteOwner"},{"siteUrl":"https://b.es/","permissionLevel":"siteRestrictedUser"}]}'];
});
$check('listSites', ['sc-domain:a.es' => 'siteOwner', 'https://b.es/' => 'siteRestrictedUser'], $lister->listSites());

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
