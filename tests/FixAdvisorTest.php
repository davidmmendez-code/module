<?php
foreach (['GscRules', 'FixAdvisor'] as $c) { require __DIR__ . '/../gsc_sync/classes/' . $c . '.php'; }
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$row = ['name' => 'Singer 14SH654 Overlock', 'meta_title' => '', 'meta_description' => '',
    'short' => '<p>Remalladora de 4 hilos con arrastre diferencial y <b>14 puntadas</b>. Ideal para tejidos elásticos &amp; punto.</p>', 'long' => ''];

// cleaning
$t('clean strips tags, entities and forbidden characters', FixAdvisor::clean('<p>Hola &amp; <b>adiós</b>; x=1 #2 {a}</p>') === 'Hola & adiós x 1 2 a');
$t('sanitize cuts to the field size', mb_strlen(FixAdvisor::sanitize(str_repeat('palabra ', 100), 255)) <= 255);
$t('clip prefers a sentence end', FixAdvisor::clip('Primera frase completa y larga. Segunda frase que sobra del todo aquí.', 40) === 'Primera frase completa y larga.');
$t('clip falls back to a word', FixAdvisor::clip('uno dos tres cuatro cinco seis siete', 15) === 'uno dos tres.', FixAdvisor::clip('uno dos tres cuatro cinco seis siete', 15));
$t('missingTokens finds the missing words only', GscRules::missingTokens('remalladora singer', 'Singer 14SH654') === ['remalladora']);
$t('missingTokens ignores accents and stopwords', GscRules::missingTokens('máquina de coser', 'Maquina Coser Singer') === []);

// title
$title = FixAdvisor::title($row, 'Mi Tienda');
$t('title keeps the name and adds the shop when it fits', $title === 'Singer 14SH654 Overlock | Mi Tienda', $title);
$title = FixAdvisor::title($row, 'Mi Tienda', 'remalladora singer');
$t('title adds only the missing search words', strpos($title, 'Remalladora Singer 14SH654') === 0 && mb_strlen($title) <= 60, $title);
$t('title never exceeds 60', mb_strlen(FixAdvisor::title(['name' => str_repeat('Máquina de coser ', 10)], 'Tienda')) <= 60);

// description
$d = FixAdvisor::description($row, 'Mi Tienda');
$t('description starts with what the page is and uses its text, plain', strpos($d, 'Singer 14SH654 Overlock: remalladora de 4 hilos') === 0 && strpos($d, '<') === false, $d);
$t('description length 70-155', mb_strlen($d) >= 70 && mb_strlen($d) <= 155, (string) mb_strlen($d) . ' ' . $d);
$t('description mentions the shop', strpos($d, 'Mi Tienda') !== false, $d);
$d = FixAdvisor::description(['name' => 'Aguja', 'short' => '', 'long' => ''], 'T');
$t('description with no text still reaches 70', mb_strlen($d) >= 70 || strpos($d, 'Consulta características') !== false, $d);
$d = FixAdvisor::description($row, 'Mi Tienda', 'bordadora');
$t('description covers the search when missing', stripos($d, 'Bordadora:') === 0, $d);

// propose
$p = FixAdvisor::propose('meta_description_missing', $row, ['shop' => 'Mi Tienda']);
$t('description finding on a page with no SEO title also proposes one (an empty title would show «sin título»)', $p['meta_title'] !== '' && $p['meta_description'] !== '' && strpos($p['why'], 'no tiene título SEO propio') !== false);
$t('a page that already has a title keeps it', FixAdvisor::propose('meta_description_missing', ['name' => 'X Y', 'meta_title' => 'Mi título actual', 'meta_description' => '', 'short' => 'Texto de la ficha del producto.', 'long' => ''], ['shop' => 'T'])['meta_title'] === 'Mi título actual');
$tp = $p['tips']; $texts = implode(' ', array_column($tp, 1));
$t('the editor gets a checklist of recommendations', count($tp) >= 5 && strpos($texts, 'Entre 70 y 155 caracteres') !== false && strpos($texts, 'beneficio real') !== false && strpos($texts, 'Título de 20 a 60') !== false);
$t('the checklist ticks what the draft already meets', in_array(true, array_column($tp, 0), true) && in_array(false, array_column($tp, 0), true));
$p = FixAdvisor::propose('title_length', ['name' => 'X', 'meta_title' => 'Corto', 'meta_description' => 'Ya hay una', 'short' => '', 'long' => ''], ['shop' => 'Mi Tienda']);
$t('title finding leaves the description alone', $p['meta_description'] === 'Ya hay una' && $p['meta_title'] === 'X | Mi Tienda');
$p = FixAdvisor::propose('gsc_low_ctr', $row, ['shop' => 'Mi Tienda', 'query' => 'remalladora']);
$t('low CTR drafts both fields and explains', $p['meta_title'] !== '' && $p['meta_description'] !== '' && strpos($p['why'], 'remalladora') !== false);
$t('duplicate title explains how to differentiate', strpos(FixAdvisor::propose('title_duplicate', $row, ['shop' => ''])['why'], 'modelo') !== false);
$t('findings that are not texts have no draft', FixAdvisor::propose('product_no_images', $row, []) === null && !FixAdvisor::editable('noindex'));
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
