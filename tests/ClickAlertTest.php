<?php
require __DIR__ . '/../gsc_sync/classes/ClickAlert.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$e = function ($c) { return ['t' => 1, 'score' => 50, 'clicks' => $c]; };
$t('a 40% drop alerts at the default threshold', ClickAlert::check([$e(1000), $e(600)], 30)[1] === 40);
$t('message gives the numbers and where to look', strpos(ClickAlert::check([$e(1000), $e(600)], 30)[0], 'de 1000 a 600') !== false && strpos(ClickAlert::check([$e(1000), $e(600)], 30)[0], '404') !== false);
$t('a small drop does not', ClickAlert::check([$e(1000), $e(850)], 30) === null);
$t('growth does not', ClickAlert::check([$e(1000), $e(1500)], 30) === null);
$t('tiny numbers do not (30 → 5 is noise)', ClickAlert::check([$e(30), $e(5)], 30) === null);
$t('no Search Console data does not', ClickAlert::check([$e(1000), $e(null)], 30) === null && ClickAlert::check([$e(null), $e(10)], 30) === null);
$t('one audit only does not', ClickAlert::check([$e(1000)], 30) === null && ClickAlert::check([], 30) === null);
$t('threshold 0 turns it off', ClickAlert::check([$e(1000), $e(100)], 0) === null);
$t('threshold default / clamped', ClickAlert::threshold(false) === 30 && ClickAlert::threshold('') === 30 && ClickAlert::threshold('0') === 0 && ClickAlert::threshold('500') === 90 && ClickAlert::threshold('-4') === 0);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
