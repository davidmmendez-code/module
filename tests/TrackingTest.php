<?php
foreach (['PositionTracker', 'ChangeImpact'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
require __DIR__ . '/../gsc_sync/classes/GscRules.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$q = function ($name, $pos, $clicks = 10) { return ['query' => $name, 'position' => $pos, 'clicks' => $clicks, 'impressions' => 100]; };

$s = PositionTracker::append([], [$q('maquina singer', 9.4, 30), $q('coser', 3.0, 5), $q('sin posicion', 0)], 1000000);
$t('stores positions by query and skips queries without position', count($s) === 1 && count($s[0]['q']) === 2 && $s[0]['q']['maquina singer'] === [9.4, 30]);
$s = PositionTracker::append($s, [$q('maquina singer', 6.1, 40), $q('coser', 3.4, 5), $q('nueva', 12.0, 2)], 1000000 + 7 * 86400);
$c = PositionTracker::compare($s);
$by = array_column($c, null, 'query');
$t('climbing is reported (positive change = up)', $by['maquina singer']['state'] === 'up' && $by['maquina singer']['change'] === 3.3);
$t('small moves are the same, unseen queries are new', $by['coser']['state'] === 'same' && $by['nueva']['state'] === 'new');
$t('most clicks first', $c[0]['query'] === 'maquina singer');
$t('falling is detected', PositionTracker::compare(PositionTracker::append($s, [$q('maquina singer', 10.0, 40)], 1000000 + 14 * 86400))[0]['state'] === 'down');
$big = [];
for ($i = 0; $i < 15; $i++) { $big = PositionTracker::append($big, [$q('a', $i + 1)], $i * 100000); }
$t('keeps the last snapshots only', count($big) === PositionTracker::KEEP);
$t('two snapshots in the same hour replace each other', count(PositionTracker::append($s, [$q('x', 1)], 1000000 + 7 * 86400 + 60)) === 2);
$t('parse survives garbage', PositionTracker::parse('x') === [] && json_encode(PositionTracker::parse(json_encode($s))) === json_encode($s));
$by = GscRules::byQuery([['query' => 'a', 'page' => '/1', 'clicks' => 5, 'impressions' => 100, 'position' => 2.0], ['query' => 'a', 'page' => '/2', 'clicks' => 5, 'impressions' => 300, 'position' => 6.0], ['query' => 'b', 'page' => '/1', 'clicks' => 1, 'impressions' => 10, 'position' => 1.0]]);
$t('byQuery merges pages and weights the position by impressions', $by[0]['query'] === 'a' && $by[0]['clicks'] === 10 && $by[0]['position'] === 5.0);

$changed = strtotime('2026-12-01 12:00:00 UTC');
$t('too recent: not measured yet', ChangeImpact::windows($changed, $changed + 10 * 86400) === null);
$w = ChangeImpact::windows($changed, $changed + 60 * 86400);
$t('full 28-day windows around the change, change day excluded', $w === ['2026-11-03', '2026-11-30', '2026-12-02', '2026-12-29', 28], json_encode($w));
$w = ChangeImpact::windows($changed, $changed + 20 * 86400);
$t('partial windows have equal length', $w[4] === 17 && (strtotime($w[1]) - strtotime($w[0])) === (strtotime($w[3]) - strtotime($w[2])), json_encode($w));
$z = function ($c, $i, $p) { return ['clicks' => $c, 'impressions' => $i, 'position' => $p]; };
$t('clearly more clicks: better', ChangeImpact::verdict($z(100, 2000, 9), $z(140, 2500, 7))[0] === 'better');
$t('clearly fewer clicks: worse, with the hint about seasonality', ChangeImpact::verdict($z(100, 2000, 9), $z(60, 1500, 10)) [0] === 'worse' && strpos(ChangeImpact::verdict($z(100, 2000, 9), $z(60, 1500, 10))[1], 'estacionalidad') !== false);
$t('small differences: same', ChangeImpact::verdict($z(100, 2000, 9), $z(104, 2050, 9))[0] === 'same');
$t('few impressions: no verdict', ChangeImpact::verdict($z(1, 20, 9), $z(5, 90, 7))[0] === 'little');
$t('no clicks before but some after is an improvement', ChangeImpact::verdict($z(0, 500, 12), $z(6, 700, 10))[0] === 'better');
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
