<?php
foreach (['SeoFinding', 'ContentRules', 'GscRules', 'FixAdvisor', 'ActionPlan'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$f = function ($code, $sev, $count, $extra = []) { return array_merge(['code' => $code, 'severity' => $sev, 'title' => $code, 'count' => $count, 'auto' => false, 'items' => []], $extra); };

// gains
$low = ['impressions' => 3876, 'position' => 3.9, 'ctr' => 0.016, 'query' => 'q', 'page' => 'p'];
$gain = GscRules::gainLowCtr($low);
$t('low CTR gain: 60% of the usual CTR of position 4 minus today', abs($gain - (3876 * 0.07 * 0.6 - 3876 * 0.016)) < 0.01 && $gain > 90, (string) $gain);
$t('no gain when the CTR is already good', GscRules::gainLowCtr(['impressions' => 1000, 'position' => 3, 'ctr' => 0.2] + $low) == 0);
$t('striking distance gain is never negative', GscRules::gainStriking(['impressions' => 100, 'position' => 12, 'ctr' => 0.5] + $low) == 0);

$rows = [['query' => 'remalladora', 'page' => 'https://t.es/a', 'clicks' => 60, 'impressions' => 3876, 'ctr' => 0.016, 'position' => 3.9],
         ['query' => 'bordadora', 'page' => 'https://t.es/b', 'clicks' => 20, 'impressions' => 1803, 'ctr' => 0.013, 'position' => 5.5]];
$out = GscRules::analyze($rows, [], ['clicks' => 80, 'impressions' => 5679], []);
$byCode = []; foreach ($out as $x) { $byCode[$x['code']] = $x; }
$t('low CTR finding carries the total estimated gain', isset($byCode['gsc_low_ctr']['gain']) && $byCode['gsc_low_ctr']['gain'] > 100, json_encode($byCode['gsc_low_ctr']['gain'] ?? null));

// plan
$plan = ActionPlan::build([
    $f('meta_description_length', 'low', 40),
    $f('gsc_low_ctr', 'high', 163, ['gain' => 400]),
    $f('title_duplicate', 'high', 12),
    $f('psi_lcp', 'high', 2),
    $f('og_missing', 'low', 4, ['auto' => true]),
    $f('sd_invalid_json', 'high', 1),
    $f('robots_no_sitemap', 'low', 1),
]);
$codes = array_column($plan, 'code');
$t('automatic fixes are not tasks', !in_array('og_missing', $codes, true));
$t('the finding with the biggest estimated gain comes first', $codes[0] === 'gsc_low_ctr', json_encode($codes));
$t('high priority beats low priority', array_search('title_duplicate', $codes) < array_search('meta_description_length', $codes));
$t('quick wins rank above technical work at equal severity', array_search('title_duplicate', $codes) < array_search('psi_lcp', $codes), json_encode($codes));
$t('limit respected', count(ActionPlan::build([$f('a', 'high', 1), $f('b', 'high', 2), $f('c', 'high', 3)], 2)) === 2);
$t('each task says where to solve it', array_column($plan, 'tab', 'code')['gsc_low_ctr'] === 'gsc' && array_column($plan, 'tab', 'code')['sd_invalid_json'] === 'schema' && array_column($plan, 'tab', 'code')['psi_lcp'] === 'speed' && array_column($plan, 'tab', 'code')['title_duplicate'] === 'audit');
$t('effort labels', ActionPlan::effort('title_length') === 'rapido' && ActionPlan::effort('psi_lcp') === 'tecnico' && ActionPlan::effort('h1_missing') === 'medio');
$t('empty report gives an empty plan', ActionPlan::build([]) === []);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
