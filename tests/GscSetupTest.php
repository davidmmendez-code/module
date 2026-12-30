<?php
require __DIR__ . '/../gsc_sync/classes/GscSetup.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };

$pk = openssl_pkey_new(['private_key_bits' => 2048]); openssl_pkey_export($pk, $pem);
$good = json_encode(['type' => 'service_account', 'project_id' => 'mi-proyecto', 'client_email' => 'seo@mi-proyecto.iam.gserviceaccount.com', 'private_key' => $pem]);
$r = GscSetup::validateKey($good);
$t('valid key accepted, email and project returned', $r['ok'] && $r['email'] === 'seo@mi-proyecto.iam.gserviceaccount.com' && $r['project'] === 'mi-proyecto');
$t('not JSON explains what to copy', strpos(GscSetup::validateKey('hola')['error'], 'JSON válido') !== false);
$t('OAuth client file is recognised', strpos(GscSetup::validateKey('{"installed":{"client_id":"x"}}')['error'], 'ID de cliente de OAuth') !== false);
$t('other JSON type rejected', strpos(GscSetup::validateKey('{"type":"authorized_user"}')['error'], 'cuenta de servicio') !== false);
$t('missing email', strpos(GscSetup::validateKey('{"type":"service_account"}')['error'], 'client_email') !== false);
$t('missing private key', strpos(GscSetup::validateKey('{"type":"service_account","client_email":"a@b.iam.gserviceaccount.com"}')['error'], 'clave privada') !== false);
$broken = json_encode(['type' => 'service_account', 'client_email' => 'a@b.iam.gserviceaccount.com', 'private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----"]);
$t('corrupted private key detected', strpos(GscSetup::validateKey($broken)['error'], 'dañada') !== false);
$t('the key is really usable for signing', function_exists('openssl_sign') && openssl_sign('x', $sig, $pem, OPENSSL_ALGO_SHA256));

$t('domain property normalised', GscSetup::normalizeProperty(' SC-DOMAIN:Tienda.ES ') === ['sc-domain:tienda.es', '']);
$t('domain property written with https:// is corrected, not rejected', GscSetup::normalizeProperty('sc-domain:https://www.tienda.es/')=== ['sc-domain:tienda.es', '']);
$t('URL prefix gets the trailing slash and lower-case host', GscSetup::normalizeProperty('https://WWW.Tienda.es')[0] === 'https://www.tienda.es/');
$t('URL prefix with path keeps it', GscSetup::normalizeProperty('https://tienda.es/es')[0] === 'https://tienda.es/es/');
$t('plain host rejected with an example', strpos(GscSetup::normalizeProperty('tienda.es')[1], 'sc-domain:tutienda.es') !== false);
$t('empty is allowed', GscSetup::normalizeProperty('') === ['', '']);

$t('sitemap on the same site passes (www ignored, domain property)', GscSetup::checkSitemap('https://www.tienda.es/sitemap.xml', 'sc-domain:tienda.es') === '');
$t('sitemap on another domain explained', strpos(GscSetup::checkSitemap('https://otra.com/s.xml', 'sc-domain:tienda.es'), 'mismo sitio') !== false);
$t('sitemap without https', GscSetup::checkSitemap('tienda.es/s.xml', 'sc-domain:tienda.es') !== '');
$t('suggestions: domain and URL prefix', GscSetup::suggestProperties('https://www.tienda.es/') === ['sc-domain:tienda.es', 'https://www.tienda.es/']);
$t('suggestions: bare host gives two options too', count(GscSetup::suggestProperties('https://tienda.es/')) === 2 || GscSetup::suggestProperties('https://tienda.es/') === ['sc-domain:tienda.es', 'https://tienda.es/']);
$s = GscSetup::steps(['has_key' => true, 'has_site' => true, 'has_sitemap' => true, 'connected' => false]);
$t('steps: key and site done, permission and test pending', $s[0][2] && !$s[1][2] && $s[2][2] && !$s[3][2]);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
