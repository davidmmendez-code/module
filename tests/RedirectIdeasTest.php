<?php
require __DIR__ . '/../gsc_sync/classes/PageAliases.php';
require __DIR__ . '/../gsc_sync/classes/RedirectSuggester.php';
$fails = 0;
$t = function ($name, $cond, $info = '') use (&$fails) { echo ($cond ? 'ok:   ' : 'FAIL: ') . $name . ($cond ? '' : " — $info") . "\n"; $fails += $cond ? 0 : 1; };
$t('login → sign in page', PageAliases::find('/login') === 'authentication' && PageAliases::find('/iniciar-sesion') === 'authentication');
$t('black friday → price drops', PageAliases::find('/black-friday') === 'prices-drop' && PageAliases::find('/Black-Friday/') === 'prices-drop');
$t('accents, extensions and case are ignored', PageAliases::find('/Contáctanos.html') === 'contact' && PageAliases::find('/Novedades.html') === 'new-products' && PageAliases::find('/más-vendidos') === 'best-sales');
$t('only top-level single segments', PageAliases::find('/categoria/login') === null && PageAliases::find('/') === null);
$t('unknown words are not guessed', PageAliases::find('/ml') === null && PageAliases::find('/profesional.') === null);
$c = function ($id, $slug, $type = 'category') { return ['type' => $type, 'id' => $id, 'slug' => $slug]; };
$cands = [$c(1, 'maquinas-domesticas'), $c(2, 'maquinas-industriales'), $c(3, 'hilos'), $c(4, 'profesional-peluqueria'), $c(5, 'profesional-estetica'), $c(6, 'domestico-pro', 'product')];
$t('one word that starts like exactly one category suggests it', RedirectSuggester::suggestLoose('/doméstico', $cands)['id'] === 1);
$t('ambiguous (two categories) gives nothing', RedirectSuggester::suggestLoose('/profesional.', $cands) === null);
$t('short words give nothing', RedirectSuggester::suggestLoose('/ml', $cands) === null && RedirectSuggester::suggestLoose('/hilo', $cands) === null);
$t('products are not used by the loose match', RedirectSuggester::suggestLoose('/domestico-pro', [$c(6, 'domestico-pro', 'product')]) === null);
$t('multi-word paths are left to the normal matching', RedirectSuggester::suggestLoose('/maquinas-domesticas-singer', $cands) === null);
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
