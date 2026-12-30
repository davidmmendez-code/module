<?php
require __DIR__ . '/../gsc_sync/classes/Diagnostics.php';
$fails = 0;
$t = function ($name, $cond) use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . "\n"; $fails += $cond ? 0 : 1; };
$by = function (array $c, string $id) { foreach ($c as $x) { if ($x['id'] === $id) { return $x; } } return null; };
$good = ['php' => '8.1.2', 'ext' => ['curl' => 1, 'openssl' => 1, 'mbstring' => 1, 'json' => 1], 'shop_online' => true, 'ssl' => true, 'rewriting' => true,
    'configured' => true, 'key_state' => 'ok', 'site_url' => 'sc-domain:x.es', 'last_send_ok' => true, 'last_send_date' => '2026-12-20',
    'last_audit' => '2026-12-28 10:00', 'digest_email' => true, 'mail_disabled' => false, 'last_cron' => strtotime('2026-12-27'), 'tables_missing' => [], 'now' => strtotime('2026-12-30')];
$c = Diagnostics::run($good);
$t('healthy shop has no problems', Diagnostics::problems($c) === 0);

$bad = Diagnostics::run(['php' => '7.0.33', 'ext' => ['curl' => 1], 'shop_online' => false, 'key_state' => 'unreadable', 'digest_email' => true, 'mail_disabled' => true,
    'tables_missing' => ['gsc_sync_404'], 'now' => strtotime('2026-12-30')]);
$t('old PHP fails', $by($bad, 'php')['status'] === 'fail');
$t('missing extensions named', strpos($by($bad, 'ext')['detail'], 'openssl') !== false && strpos($by($bad, 'ext')['detail'], 'mbstring') !== false);
$t('maintenance mode fails', $by($bad, 'shop_online')['status'] === 'fail');
$t('unreadable key explains re-paste', $by($bad, 'google')['status'] === 'fail' && strpos($by($bad, 'google')['fix'], 'JSON') !== false);
$t('mail disabled fails when a recipient exists', $by($bad, 'mail')['status'] === 'fail');
$t('cron never run warns', $by($bad, 'cron')['status'] === 'warn' && strpos($by($bad, 'cron')['detail'], 'Nunca') !== false);
$t('missing tables fail', $by($bad, 'tables')['status'] === 'fail');
$t('failures sorted first', $bad[0]['status'] === 'fail' && end($bad)['status'] !== 'fail');

$g = $good; $g['last_send_ok'] = false; $g['last_send_message'] = '403 forbidden';
$t('failed sitemap send shows Google answer', strpos($by(Diagnostics::run($g), 'sitemap_send')['detail'], '403 forbidden') !== false);
$g = $good; $g['last_audit'] = '2026-10-01 10:00';
$t('old audit warns', $by(Diagnostics::run($g), 'audit')['status'] === 'warn');
$g = $good; $g['digest_email'] = false;
$t('no recipient is only information', $by(Diagnostics::run($g), 'mail')['status'] === 'info' && $by(Diagnostics::run($g), 'cron') === null);
$t('render escapes html', strpos(Diagnostics::render(Diagnostics::run(['php' => '<script>x', 'now' => 1])), '<script>') === false);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
