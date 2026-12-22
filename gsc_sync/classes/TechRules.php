<?php
require_once __DIR__ . '/HtmlInspector.php';

/**
 * Technical checks over sampled pages (rendered HTML facts) and robots.txt.
 * $pages: kind (home|category|product|cms|contact) => ['url', 'error'?, 'facts'?]
 */
class TechRules
{
    const KIND_NAMES = ['home' => 'Inicio', 'category' => 'Categoría', 'product' => 'Producto', 'cms' => 'Página de contenido', 'contact' => 'Contacto',
        'category_sorted' => 'Categoría ordenada por precio'];

    public static function analyze(array $pages, ?string $robots, bool $hasStores, bool $autoSd): array
    {
        $f = [];
        // The sorted-category sample only serves the filter checks below; it must not repeat the per-page findings.
        $sorted = $pages['category_sorted'] ?? null;
        unset($pages['category_sorted']);
        $ok = array_filter($pages, function ($p) { return empty($p['error']) && !empty($p['facts']); });
        $hit = function (array $kinds) use ($pages) {
            return array_map(function ($k) use ($pages) {
                return ['label' => TechRules::KIND_NAMES[$k] ?? $k, 'url' => $pages[$k]['url']];
            }, $kinds);
        };
        $with = function (callable $cond) use ($ok) {
            return array_keys(array_filter($ok, function ($p) use ($cond) { return $cond($p['facts']); }));
        };
        $add = function (string $code, string $sev, string $title, string $why, string $fix, array $kinds, bool $auto = false) use (&$f, $hit) {
            if ($kinds) {
                $f[] = SeoFinding::make($code, $sev, $title, $why, $fix, $hit($kinds), $auto);
            }
        };

        $bad = array_keys(array_filter($pages, function ($p) { return !empty($p['error']); }));
        if ($bad) {
            $f[] = SeoFinding::make('page_unreachable', 'high', 'Páginas que el auditor no pudo abrir',
                'Si el auditor no puede abrirlas, es posible que Google tampoco (o que el servidor bloquee peticiones a sí mismo).',
                'Comprueba que la página carga y que el hosting no bloquea las conexiones internas. Error: ' . ($pages[$bad[0]]['error'] ?? ''),
                array_map(function ($k) use ($pages) { return ['label' => TechRules::KIND_NAMES[$k] ?? $k, 'url' => $pages[$k]['url']]; }, $bad), false);
        }

        $add('noindex', 'high', 'Páginas que le piden a Google que no las indexe',
            'Con «noindex» la página no aparecerá nunca en los resultados de Google.',
            'Quita la etiqueta «noindex» (en PrestaShop: Parámetros de la tienda → Tráfico y SEO, y la ficha de la página) salvo que sea intencionado.',
            $with(function ($x) { return strpos($x['robots'], 'noindex') !== false; }));

        $add('title_missing', 'high', 'Páginas sin título (etiqueta title)',
            'El título es lo primero que ve el usuario en Google y la señal de contenido más importante.',
            'Rellena el título SEO de la página.',
            $with(function ($x) { return $x['title'] === ''; }));

        $add('canonical_missing', 'medium', 'Páginas sin URL canónica',
            'Sin canonical, las variantes de la misma página (filtros, parámetros, ordenaciones) pueden contarse como contenido duplicado.',
            'Activa «Redirección a la URL canónica» en Parámetros de la tienda → Tráfico y SEO y revisa que el tema imprima la etiqueta canonical.',
            $with(function ($x) { return $x['canonical'] === ''; }));

        $add('h1_missing', 'medium', 'Páginas sin título principal (H1)',
            'El H1 le dice a Google y a los usuarios de qué trata la página.',
            'Asegúrate de que cada página tiene exactamente un H1 con su tema principal (suele ser el nombre del producto o categoría).',
            $with(function ($x) { return count($x['h1']) === 0; }));

        $add('h1_multiple', 'low', 'Páginas con más de un H1',
            'Varios H1 diluyen el tema principal de la página.',
            'Deja un solo H1 y baja el resto a H2 o H3 (se corrige en la plantilla del tema).',
            $with(function ($x) { return count($x['h1']) > 1; }));

        $add('images_no_alt', 'medium', 'Imágenes sin texto alternativo',
            'Sin alt, Google no entiende la imagen, no la posiciona en Google Imágenes y se pierde accesibilidad.',
            'Rellena la leyenda de las imágenes de producto (se usa como texto alternativo) y revisa las del tema.',
            $with(function ($x) { return $x['images_no_alt'] > 0; }));

        // Open Graph
        $add('og_missing', 'low', 'Páginas sin Open Graph completo',
            'Al compartir el enlace en WhatsApp, Facebook o LinkedIn no se ve bien el título, la descripción ni la imagen.',
            $autoSd ? 'El módulo añade automáticamente las etiquetas que faltan.' : 'Añade las etiquetas og:title, og:description, og:image y og:url.',
            $with(function ($x) {
                foreach (['og:title', 'og:description', 'og:image', 'og:url'] as $p) {
                    if (empty($x['og'][$p])) {
                        return true;
                    }
                }
                return false;
            }), $autoSd);

        // Structured data
        $types = function ($k) use ($ok) { return isset($ok[$k]) ? HtmlInspector::types($ok[$k]['facts']) : null; };
        $missing = function (string $type, array $kinds) use ($types) {
            return array_values(array_filter($kinds, function ($k) use ($types, $type) {
                $t = $types($k);
                return $t !== null && !in_array($type, $t, true);
            }));
        };
        $add('sd_product_missing', 'high', 'Ficha de producto sin datos estructurados de Producto',
            'Sin ellos Google no puede mostrar precio y disponibilidad en los resultados ni incluir el producto en Shopping gratuito.',
            $autoSd ? 'El módulo añade el marcado Product con precio, stock, marca y referencia reales.' : 'Añade JSON-LD de tipo Product con su Offer.',
            $missing('Product', ['product']), $autoSd);
        $add('sd_breadcrumb_missing', 'medium', 'Sin datos estructurados de ruta de navegación',
            'Google puede mostrar la ruta (Inicio › Categoría › Producto) en lugar de la URL, lo que mejora los clics.',
            $autoSd ? 'El módulo añade BreadcrumbList.' : 'Añade JSON-LD de tipo BreadcrumbList.',
            $missing('BreadcrumbList', ['product', 'category']), $autoSd);
        $add('sd_organization_missing', 'medium', 'Sin datos estructurados de la empresa',
            'Ayudan a Google a asociar el nombre y logotipo de la tienda con tu web.',
            $autoSd ? 'El módulo añade Organization y WebSite en la portada.' : 'Añade JSON-LD Organization y WebSite en la portada.',
            array_merge($missing('Organization', ['home']), $missing('WebSite', ['home'])), $autoSd);

        if ($hasStores) {
            $local = false;
            foreach (['home', 'contact'] as $k) {
                foreach ((array) $types($k) as $t) {
                    if ($t === 'LocalBusiness' || substr($t, -5) === 'Store') {
                        $local = true;
                    }
                }
            }
            if (!$local && (isset($ok['home']) || isset($ok['contact']))) {
                $add('sd_localbusiness_missing', 'medium', 'Tiendas físicas sin datos estructurados de negocio local',
                    'Ayudan a aparecer en búsquedas locales («tienda de máquinas de coser cerca de mí») y en Google Maps.',
                    $autoSd ? 'El módulo añade LocalBusiness con la dirección, teléfono y horario de tus tiendas.' : 'Añade JSON-LD LocalBusiness por tienda.',
                    array_values(array_intersect(['home', 'contact'], array_keys($ok))), $autoSd);
            }
        }

        // Product schema completeness: only when it already exists (ours is complete).
        $incomplete = [];
        $offerIncomplete = [];
        foreach ($ok as $k => $p) {
            foreach ($p['facts']['jsonld'] as $n) {
                if ($n['type'] === 'Product') {
                    foreach (['name', 'image', 'offers'] as $need) {
                        if (empty($n['data'][$need])) {
                            $incomplete[$k] = true;
                        }
                    }
                }
                if ($n['type'] === 'Offer') {
                    foreach (['price', 'priceCurrency', 'availability'] as $need) {
                        if (!isset($n['data'][$need]) || $n['data'][$need] === '') {
                            $offerIncomplete[$k] = true;
                        }
                    }
                }
            }
        }
        $add('sd_product_incomplete', 'medium', 'Datos estructurados de Producto incompletos',
            'Faltan nombre, imagen u oferta: Google puede ignorar el marcado o no mostrar el resultado enriquecido.',
            'Completa name, image y offers en el JSON-LD del tema (o desactiva el del tema y deja que lo añada este módulo).',
            array_keys($incomplete));
        $add('sd_offer_incomplete', 'high', 'Oferta sin precio, moneda o disponibilidad',
            'Google exige estos tres campos en la oferta; sin ellos no muestra el precio en los resultados.',
            'Completa price, priceCurrency y availability en el JSON-LD del tema.',
            array_keys($offerIncomplete));

        // Sorted / filtered URLs must not be indexed as duplicates of the category.
        if ($sorted && empty($sorted['error']) && !empty($sorted['facts'])) {
            $x = $sorted['facts'];
            if (strpos($x['robots'], 'noindex') === false && ($x['canonical'] === '' || strpos($x['canonical'], 'order=') !== false)) {
                $f[] = SeoFinding::make('filters_canonical', 'medium', 'Las páginas ordenadas o filtradas se pueden indexar como duplicados',
                    'Cada orden o filtro crea una URL nueva con el mismo contenido que la categoría: Google rastrea miles de copias y reparte entre ellas el posicionamiento.',
                    'La URL ordenada debe llevar canonical a la categoría sin parámetros (o noindex). En PrestaShop: módulo de filtros (ps_facetedsearch) actualizado y «URL canónica» activada en Tráfico y SEO.',
                    [['label' => 'Categoría con ?order=product.price.asc', 'url' => $sorted['url']]], false);
            }
        }

        // robots.txt
        if ($robots === null) {
            $f[] = SeoFinding::make('robots_missing', 'low', 'No se pudo leer robots.txt',
                'Sin robots.txt los buscadores rastrean todo, incluidas páginas de carrito y cuenta que no aportan.',
                'Genera el archivo en Parámetros de la tienda → Tráfico y SEO → Generar el archivo robots.txt.', [], false);
            $f[count($f) - 1]['count'] = 1;
        } else {
            if (self::robotsBlocksAll($robots)) {
                $f[] = array_merge(SeoFinding::make('robots_blocks_all', 'high', 'robots.txt bloquea toda la tienda',
                    'Con «Disallow: /» para todos los buscadores, Google no puede rastrear ninguna página.',
                    'Elimina esa regla: regenera el robots.txt desde Tráfico y SEO o quita «Disallow: /» a mano.', [], false), ['count' => 1]);
            }
            if (!preg_match('/^\s*disallow\s*:\s*\/\*\?(order|q)=/mi', $robots)) {
                $f[] = array_merge(SeoFinding::make('robots_no_filter_rules', 'low', 'robots.txt no bloquea las URLs de orden y filtros',
                    'Los rastreadores gastan su tiempo en variantes de ordenación y filtros en lugar de en tus productos.',
                    'Regenera el robots.txt (Tráfico y SEO) o añade «Disallow: /*?order=» y «Disallow: /*?q=».', [], false), ['count' => 1]);
            }
            if (!preg_match('/^\s*sitemap\s*:/mi', $robots)) {
                $f[] = array_merge(SeoFinding::make('robots_no_sitemap', 'low', 'robots.txt no indica el sitemap',
                    'Es la forma estándar de que cualquier buscador encuentre tu sitemap.',
                    'Añade una línea «Sitemap: https://tutienda/…» con la URL del sitemap del módulo.', [], false), ['count' => 1]);
            }
        }
        return $f;
    }

    /** True if a "User-agent: *" group contains "Disallow: /" (and no "Allow: /"). */
    public static function robotsBlocksAll(string $robots): bool
    {
        $star = false;
        $blocks = false;
        foreach (preg_split('/\R/', $robots) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if (preg_match('/^user-agent\s*:\s*(.*)$/i', $line, $m)) {
                $star = trim($m[1]) === '*';
            } elseif ($star && preg_match('/^disallow\s*:\s*\/\s*$/i', $line)) {
                $blocks = true;
            } elseif ($star && preg_match('/^allow\s*:\s*\/\s*$/i', $line)) {
                return false;
            }
        }
        return $blocks;
    }
}
