<?php
require __DIR__ . '/../gsc_sync/classes/BlogIdeas.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$r = function ($q, $imp, $pos, $page = 'https://t.es/c/maquinas') { return ['query' => $q, 'page' => $page, 'clicks' => 0, 'impressions' => $imp, 'position' => $pos]; };
$t('questions and guides are informational', BlogIdeas::isInformational('como enhebrar una maquina de coser') && BlogIdeas::isInformational('qué es una remalladora') && BlogIdeas::isInformational('singer vs brother') && BlogIdeas::isInformational('mejores hilos para coser'));
$t('shopping searches are not', !BlogIdeas::isInformational('maquina de coser singer') && !BlogIdeas::isInformational('comprar aguja overlock') && !BlogIdeas::isInformational('comodidad en casa'));
$t('title: question gets accents and signs', BlogIdeas::title('como enhebrar una maquina de coser') === '¿Cómo enhebrar una maquina de coser?' && BlogIdeas::title('que es una remalladora') === '¿Qué es una remalladora?');
$t('title: other searches become a guide', BlogIdeas::title('mejores hilos para coser') === 'Mejores hilos para coser: guía completa');
$rows = [$r('como enhebrar una maquina de coser', 120, 14), $r('como enhebrar maquina coser singer', 40, 12, 'https://t.es/p/singer'), $r('enhebrar maquina de coser paso a paso', 30, 15),
    $r('que es una remalladora', 60, 9), $r('como coser un dobladillo', 8, 20), $r('maquina de coser singer', 900, 3), $r('como elegir hilo', 200, 2), $r('mejores agujas', 15, 11)];
$f = BlogIdeas::find($rows);
$labels = array_column($f['items'], 'label');
$t('ideas come from informational searches that do not rank well', in_array('¿Cómo enhebrar una maquina de coser?', $labels, true) && in_array('¿Qué es una remalladora?', $labels, true) && in_array('Mejores agujas: guía completa', $labels, true), json_encode($labels));
$t('searches you already rank for, shopping searches and tiny ones are left out', count($labels) === 3 && !in_array('¿Cómo elegir hilo?', $labels, true));
$t('most impressions first', $labels[0] === '¿Cómo enhebrar una maquina de coser?');
$d = $f['items'][0]['detail'];
$t('the idea says the search, the numbers and the page that shows today', strpos($d, '120 impresiones') !== false && strpos($d, '/c/maquinas') !== false, $d);
$t('related searches are listed so the article answers them too', strpos($d, 'responde también') !== false && strpos($d, 'enhebrar maquina de coser paso a paso') !== false, $d);
$t('two phrasings of the same search give one idea', count(array_filter($labels, function ($l) { return stripos($l, 'enhebrar') !== false; })) === 1);
$t('nothing to suggest: no finding', BlogIdeas::find([$r('maquina de coser', 500, 4)]) === null);
$t('the finding is low priority and tells how to write it', $f['severity'] === 'low' && strpos($f['fix'], 'experiencia real') !== false && $f['code'] === 'gsc_blog_ideas');
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
