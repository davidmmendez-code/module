<?php
require __DIR__ . '/../gsc_sync/classes/FindingState.php';
require __DIR__ . '/../gsc_sync/classes/AuditHistory.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$f = function ($c, $sev = 'high') { return ['code' => $c, 'severity' => $sev]; };
$all = [$f('title_missing'), $f('404_pending'), $f('robots_missing', 'low')];

$s = FindingState::set([], 'title_missing', 'resolved', 1000);
$s = FindingState::set($s, '404_pending', 'ignored', 1000);
$v = FindingState::split($all, $s, 900);
$t('before a new audit: resolved is hidden, ignored is hidden, the rest is open', array_column($v['open'], 'code') === ['robots_missing'] && count($v['resolved']) === 1 && count($v['ignored']) === 1);
$v = FindingState::split($all, $s, 2000);
$t('a newer audit that still finds the resolved one reopens it', array_column($v['open'], 'code') === ['title_missing', 'robots_missing'] && $v['open'][0]['reopened'] === true);
$t('ignored stays ignored after new audits', count($v['ignored']) === 1 && $v['ignored'][0]['code'] === '404_pending');
[$s2, $solved] = FindingState::reconcile($s, [$f('404_pending'), $f('robots_missing')], 2000);
$t('a resolved problem that no longer appears is counted as solved and its mark removed', $solved === 1 && !isset($s2['title_missing']) && isset($s2['404_pending']));
[$s3, $solved] = FindingState::reconcile($s, $all, 2000);
$t('a still-present one is not counted as solved', $solved === 0 && isset($s3['title_missing']));
$t('open removes the mark', !isset(FindingState::set($s, 'title_missing', 'open', 1)['title_missing']));
$t('bad code or status is refused', FindingState::set($s, 'x; DROP', 'ignored', 1) === $s && FindingState::set($s, 'abc', 'weird', 1) === $s);
$t('parse survives garbage', FindingState::parse('nonsense') === [] && FindingState::parse('{"a":{"s":"hack"},"b":{"s":"ignored","t":5}}') === ['b' => ['s' => 'ignored', 't' => 5]]);
$t('round trip', FindingState::parse(json_encode($s)) === $s);

$r1 = ['generated' => '2026-12-01 10:00', 'score' => 60, 'findings' => [$f('a'), $f('b', 'medium'), $f('c', 'low')], 'gsc' => ['cur' => ['clicks' => 100, 'impressions' => 5000]]];
$r2 = ['generated' => '2026-12-08 10:00', 'score' => 72, 'findings' => [$f('a')], 'gsc' => ['cur' => ['clicks' => 130, 'impressions' => 6000]]];
$e1 = AuditHistory::entry($r1);
$t('entry counts problems by priority', $e1['high'] === 1 && $e1['medium'] === 1 && $e1['low'] === 1 && $e1['clicks'] === 100);
$t('entry without Search Console has null clicks', AuditHistory::entry(['generated' => '2026-12-01 10:00', 'score' => 5, 'findings' => []])['clicks'] === null);
$h = AuditHistory::append([], $e1);
$t('one entry: tells the user to analyse again', strpos(AuditHistory::summary($h), 'otro análisis') !== false);
$h = AuditHistory::append($h, AuditHistory::entry($r2, 2));
$sum = AuditHistory::summary($h);
$t('summary: score up, solved, clicks', strpos($sum, 'subido 12 puntos') !== false && strpos($sum, 'resuelto 2 problemas') !== false && strpos($sum, '+30 %') !== false, $sum);
$h = AuditHistory::append($h, AuditHistory::entry($r2));
$t('same minute replaces the last entry', count($h) === 2);
$big = [];
for ($i = 0; $i < 40; $i++) { $big = AuditHistory::append($big, ['t' => $i * 1000, 'score' => $i, 'high' => 0, 'medium' => 0, 'low' => 0, 'clicks' => null, 'impr' => null, 'solved' => 0]); }
$t('history is capped', count($big) === AuditHistory::MAX && $big[count($big) - 1]['score'] === 39);
$t('parse survives garbage', AuditHistory::parse('x') === [] && count(AuditHistory::parse(json_encode($big))) === AuditHistory::MAX);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
