<?php
require __DIR__ . '/../gsc_sync/classes/CategoryText.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$d = CategoryText::draft(['name' => 'Máquinas de Coser', 'shop' => 'Mi Tienda', 'count' => 42, 'brands' => ['Singer', 'Brother', 'Alfa'], 'subcategories' => ['Domésticas', 'Overlock']]);
$t('uses the real facts of the shop', strpos($d, 'Mi Tienda') !== false && strpos($d, '42 productos') !== false && strpos($d, 'Singer, Brother y Alfa') !== false && strpos($d, 'Domésticas y Overlock') !== false, $d);
$t('category name goes in lower case inside the sentence', strpos($d, 'máquinas de coser') !== false);
$t('what only the owner knows is left to complete', substr_count($d, '[COMPLETAR') === 5 && CategoryText::hasPlaceholders($d));
$t('no claims are invented (no price, guarantee or shipping promise)', !preg_match('/€|gratis|garant[ií]a de \d|24 ?h|mejor precio/iu', $d));
$t('a filled-in text has no placeholders', CategoryText::hasPlaceholders(str_replace('[COMPLETAR', 'Texto', $d)) === false);
$one = CategoryText::draft(['name' => 'Hilos', 'count' => 1]);
$t('singular, and no shop or brands when unknown', strpos($one, '1 producto ') !== false && strpos($one, 'marcas como') === false && strpos($one, 'En ') !== 0 && strpos($one, '<p>encontrarás') === 0);
$t('name with html is escaped', strpos(CategoryText::draft(['name' => '<b>x</b>', 'count' => 0]), '<b>x') === false);
$s = CategoryText::sanitize('<p onclick="x()" style="color:red">Hola <a href="http://evil">enlace</a><script>alert(1)</script><strong>fuerte</strong></p><h2 class="a">T</h2><br>');
$t('sanitize keeps simple tags and drops attributes, links and scripts', $s === '<p>Hola enlace' . 'alert(1)<strong>fuerte</strong></p><h2>T</h2><br />', $s);
$t('sanitize caps the length', mb_strlen(CategoryText::sanitize(str_repeat('a', 20000))) === CategoryText::MAX_LEN);
$t('word count reads the visible text', CategoryText::words('<p>Hola <strong>mundo</strong> bonito</p><ul><li>uno</li></ul>') === 4);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
