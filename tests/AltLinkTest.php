<?php
require __DIR__ . '/../gsc_sync/classes/AltText.php';
require __DIR__ . '/../gsc_sync/classes/LinkSuggester.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$t('first image: the name', AltText::legend('Singer 4423 Máquina de coser', 1) === 'Singer 4423 Máquina de coser');
$t('next images: name + view number', AltText::legend('Singer 4423', 3) === 'Singer 4423 - vista 3');
$t('html and forbidden characters are removed', AltText::legend('<b>Hilo</b> &amp; aguja; #5', 1) === 'Hilo & aguja 5');
$t('empty name gives nothing (never an empty or invented alt)', AltText::legend('  ', 1) === '');
$long = AltText::legend(str_repeat('abcdefghi ', 20), 2);
$t('never longer than the field', mb_strlen($long) <= AltText::MAX && substr($long, -10) === ' - vista 2', $long);

$cat = function ($id, $name, $url) { return ['type' => 'category', 'id' => $id, 'name' => $name, 'long' => '', 'url' => $url]; };
$rows = [$cat(5, 'Máquinas de coser', 'https://t.es/5-maquinas-de-coser'), $cat(6, 'Hilos', 'https://t.es/6-hilos'), $cat(7, 'Máquinas de coser industriales', 'https://t.es/7-industriales'),
    ['type' => 'cms', 'id' => 1, 'name' => 'Guía', 'url' => 'https://t.es/content/1', 'long' => '<p>Si buscas máquinas de coser industriales para talleres, o Máquinas de Coser domésticas.</p>'],
    ['type' => 'cms', 'id' => 2, 'name' => 'Otra', 'url' => 'https://t.es/content/2', 'long' => '<p>Nuestras <a href="https://t.es/5-maquinas-de-coser">máquinas de coser</a> son buenas. Los hilos no.</p>'],
    ['type' => 'product', 'id' => 9, 'name' => 'Aguja', 'url' => 'https://t.es/9', 'long' => '<p>Compatible con hilos finos. Hilosa no cuenta.</p>']];
$f = LinkSuggester::analyze($rows);
$byUrl = []; foreach ($f['items'] as $i) { $byUrl[$i['url']][] = $i['detail']; }
$t('mention of the longest category name is found once', isset($byUrl['https://t.es/content/1']) && count(array_filter($byUrl['https://t.es/content/1'], function ($d) { return strpos($d, 'industriales') !== false; })) === 1);
$t('the shorter name is found only where it appears alone (case-insensitive)', count(array_filter($byUrl['https://t.es/content/1'], function ($d) { return strpos($d, '«Máquinas de coser» sin') !== false; })) === 1);
$t('an existing link to the category is respected', !isset($byUrl['https://t.es/content/2']) || count(array_filter($byUrl['https://t.es/content/2'], function ($d) { return strpos($d, 'coser') !== false; })) === 0);
$t('but other categories mentioned there are still suggested', isset($byUrl['https://t.es/content/2']) && strpos($byUrl['https://t.es/content/2'][0], 'Hilos') !== false);
$t('whole words only', !isset($byUrl['https://t.es/9']) || count(array_filter($byUrl['https://t.es/9'], function ($d) { return strpos($d, 'Hilosa') !== false; })) === 0 && count($byUrl['https://t.es/9']) === 1);
$t('a category never suggests itself', LinkSuggester::analyze([$cat(5, 'Máquinas de coser', 'https://t.es/5') + [], ['type' => 'category', 'id' => 5, 'name' => 'Máquinas de coser', 'long' => 'Todas las máquinas de coser', 'url' => 'https://t.es/5']]) === null);
$t('short names are ignored', LinkSuggester::analyze([$cat(1, 'Cat', 'https://t.es/1'), ['type' => 'cms', 'id' => 2, 'name' => 'x', 'long' => 'una Cat bonita', 'url' => 'https://t.es/2']]) === null);
$t('the finding is low priority and explains how', $f['severity'] === 'low' && strpos($f['fix'], 'enlace') !== false && $f['code'] === 'internal_links_missing');
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
