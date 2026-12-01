<?php
namespace Seo;

/**
 * Applies SEO checks to a crawl and returns issues grouped by check, plus a 0-100 health score.
 *
 * Severity: error (blocks ranking/indexing), warning (hurts performance), notice (worth reviewing).
 */
class Auditor
{
    /** check id => [severity, category, title, advice] */
    public const CHECKS = [
        // Errors
        'http_4xx'            => ['error', 'Rastreo', 'Páginas con error 4xx', 'Corrige o redirige (301) las URLs rotas y actualiza los enlaces que apuntan a ellas.'],
        'http_5xx'            => ['error', 'Rastreo', 'Páginas con error 5xx', 'El servidor falla en estas URLs. Revisa logs y hosting.'],
        'fetch_error'         => ['error', 'Rastreo', 'Páginas que no se pudieron descargar', 'Timeout o error de conexión. Revisa el rendimiento del servidor.'],
        'broken_internal_link'=> ['error', 'Enlaces', 'Páginas con enlaces internos rotos', 'Cambia los enlaces para que apunten a URLs que respondan 200.'],
        'missing_title'       => ['error', 'On-page', 'Falta la etiqueta <title>', 'Añade un title único y descriptivo con la palabra clave principal.'],
        'duplicate_title'     => ['error', 'On-page', 'Titles duplicados', 'Cada página indexable debe tener un title único.'],
        'redirect_chain'      => ['error', 'Rastreo', 'Cadenas de redirecciones (2+ saltos)', 'Redirige directamente a la URL final.'],
        'canonical_broken'    => ['error', 'Indexación', 'Canonical apunta a una URL con error o redirección', 'El canonical debe apuntar a una URL final que responda 200.'],
        'mixed_content'       => ['error', 'Seguridad', 'Contenido mixto (recursos http en página https)', 'Carga todas las imágenes y recursos por https.'],
        'duplicate_content'   => ['error', 'Contenido', 'Contenido duplicado', 'Unifica las páginas, usa canonical o diferencia el contenido.'],
        'sitemap_bad_url'     => ['error', 'Indexación', 'URLs del sitemap con error, redirección o noindex', 'El sitemap solo debe contener URLs canónicas, indexables y con respuesta 200.'],
        // Warnings
        'missing_description' => ['warning', 'On-page', 'Falta la meta description', 'Escribe una descripción de 120-160 caracteres que invite al clic.'],
        'duplicate_description'=> ['warning', 'On-page', 'Meta descriptions duplicadas', 'Haz cada descripción única.'],
        'title_too_long'      => ['warning', 'On-page', 'Title demasiado largo (>60 caracteres)', 'Google lo cortará. Pon lo importante al principio.'],
        'title_too_short'     => ['warning', 'On-page', 'Title demasiado corto (<25 caracteres)', 'Aprovecha el title para incluir palabra clave y marca.'],
        'description_length'  => ['warning', 'On-page', 'Meta description fuera de 70-160 caracteres', 'Ajusta la longitud para que no se corte ni se quede corta.'],
        'missing_h1'          => ['warning', 'On-page', 'Falta el H1', 'Añade un H1 que resuma el tema de la página.'],
        'multiple_h1'         => ['warning', 'On-page', 'Varios H1 en la página', 'Usa un único H1 y H2/H3 para el resto.'],
        'thin_content'        => ['warning', 'Contenido', 'Poco contenido (<250 palabras)', 'Amplía con información útil: descripción, dudas frecuentes, comparativas.'],
        'images_no_alt'       => ['warning', 'Imágenes', 'Imágenes sin atributo alt', 'Describe cada imagen en el alt (ayuda a Google Imágenes y accesibilidad).'],
        'slow_page'           => ['warning', 'Rendimiento', 'Respuesta lenta del servidor (>1,5 s)', 'Revisa caché, hosting y consultas lentas.'],
        'large_page'          => ['warning', 'Rendimiento', 'HTML muy pesado (>1 MB)', 'Reduce scripts/estilos en línea y el tamaño del HTML.'],
        'no_viewport'         => ['warning', 'Móvil', 'Sin meta viewport', 'Añade <meta name="viewport" content="width=device-width, initial-scale=1">.'],
        'internal_redirect_link'=> ['warning', 'Enlaces', 'Enlaces internos a URLs que redirigen', 'Enlaza directamente a la URL final.'],
        'deep_page'           => ['warning', 'Rastreo', 'Páginas a más de 3 clics de la portada', 'Mejora el enlazado interno para acercarlas a la home.'],
        'orphan_page'         => ['warning', 'Enlaces', 'Páginas huérfanas (en sitemap, sin enlaces internos)', 'Enlázalas desde categorías, menú o artículos relacionados.'],
        'noindex_page'        => ['warning', 'Indexación', 'Páginas con noindex', 'Comprueba que no se quieren posicionar. Si sí, quita el noindex.'],
        // Notices
        'no_schema'           => ['notice', 'Datos estructurados', 'Sin datos estructurados (schema)', 'Añade Product, BreadcrumbList, Organization… para optar a resultados enriquecidos.'],
        'no_og'               => ['notice', 'Social', 'Sin etiquetas Open Graph', 'Añade og:title, og:description y og:image para compartir en redes.'],
        'no_lang'             => ['notice', 'On-page', 'Sin atributo lang en <html>', 'Indica el idioma: <html lang="es">.'],
        'images_no_dimensions'=> ['notice', 'Rendimiento', 'Imágenes sin width/height', 'Indica dimensiones para evitar saltos de diseño (CLS).'],
        'single_inlink'       => ['notice', 'Enlaces', 'Páginas con un solo enlace interno entrante', 'Refuerza el enlazado interno hacia ellas.'],
        'nofollow_internal'   => ['notice', 'Enlaces', 'Enlaces internos con nofollow', 'No uses nofollow en enlaces internos: corta el flujo de autoridad.'],
        'url_format'          => ['notice', 'URLs', 'URLs con mayúsculas, guiones bajos o muy largas', 'Usa URLs cortas, en minúsculas y con guiones.'],
        'not_in_sitemap'      => ['notice', 'Indexación', 'Páginas indexables que no están en el sitemap', 'Inclúyelas en el sitemap.xml.'],
    ];

    /** Site-wide checks (not tied to pages). */
    public const SITE_CHECKS = [
        'no_https'        => ['error', 'Seguridad', 'El sitio no usa HTTPS', 'Instala un certificado SSL y redirige todo a https.'],
        'robots_blocks_all'=> ['error', 'Indexación', 'robots.txt bloquea todo el sitio', 'Revisa la regla Disallow: / del robots.txt.'],
        'no_robots'       => ['warning', 'Indexación', 'No hay robots.txt', 'Crea un robots.txt con la ruta del sitemap.'],
        'no_sitemap'      => ['warning', 'Indexación', 'No se encontró sitemap XML', 'Genera un sitemap.xml y decláralo en robots.txt.'],
        'no_hsts'         => ['notice', 'Seguridad', 'Sin cabecera HSTS', 'Añade Strict-Transport-Security para forzar https.'],
    ];

    public static function audit(array $crawl): array
    {
        $pages = [];
        foreach ($crawl['pages'] as $p) {
            $pages[$p['url']] = $p;
        }
        $hits = []; // check => [url => detail]
        $add = function (string $check, string $url, string $detail = '') use (&$hits) {
            $hits[$check][$url] = $detail;
        };

        $indexable = fn(array $p) => $p['is_html'] && $p['status'] === 200 && !$p['redirects']
            && !self::isNoindex($p) && ($p['canonical'] === null || $p['canonical'] === $p['url']);

        $titles = $descs = $hashes = [];
        foreach ($pages as $url => $p) {
            if ($p['error'] && $p['status'] === 0) {
                $add('fetch_error', $url, $p['error']);
                continue;
            }
            if ($p['status'] >= 500) {
                $add('http_5xx', $url, (string) $p['status']);
            } elseif ($p['status'] >= 400) {
                $add('http_4xx', $url, (string) $p['status']);
            }
            if (count($p['redirects']) >= 2) {
                $add('redirect_chain', $url, count($p['redirects']) . ' saltos → ' . $p['final_url']);
            }
            if ($p['in_sitemap'] && ($p['status'] !== 200 || $p['redirects'] || self::isNoindex($p))) {
                $add('sitemap_bad_url', $url, $p['redirects'] ? 'redirige' : (self::isNoindex($p) ? 'noindex' : 'HTTP ' . $p['status']));
            }
            if (preg_match('/[A-Z_]/', (string) parse_url($url, PHP_URL_PATH)) || strlen($url) > 115) {
                $add('url_format', $url);
            }
            if (!$p['is_html'] || $p['status'] !== 200 || $p['redirects']) {
                continue;
            }

            if (self::isNoindex($p)) {
                $add('noindex_page', $url, $p['meta_robots'] ?: $p['x_robots']);
            }
            if ($p['mixed_content'] > 0) {
                $add('mixed_content', $url, $p['mixed_content'] . ' recursos');
            }
            if ($p['time_ms'] > 1500) {
                $add('slow_page', $url, $p['time_ms'] . ' ms');
            }
            if ($p['bytes'] > 1_000_000) {
                $add('large_page', $url, round($p['bytes'] / 1024) . ' KB');
            }
            if (!$p['viewport']) {
                $add('no_viewport', $url);
            }
            if (!$p['lang']) {
                $add('no_lang', $url);
            }
            if ($p['images_without_alt'] > 0) {
                $add('images_no_alt', $url, $p['images_without_alt'] . ' de ' . $p['images']);
            }
            if ($p['images_without_dimensions'] > 0) {
                $add('images_no_dimensions', $url, $p['images_without_dimensions'] . ' de ' . $p['images']);
            }
            if (!$p['schema_types']) {
                $add('no_schema', $url);
            }
            if (empty($p['og']['og:title'])) {
                $add('no_og', $url);
            }
            if ($p['depth'] !== null && $p['depth'] > 3) {
                $add('deep_page', $url, 'profundidad ' . $p['depth']);
            }
            foreach ($p['internal_links'] as $l) {
                if ($l['nofollow']) {
                    $add('nofollow_internal', $url, $l['url']);
                    break;
                }
            }
            $broken = $redirecting = [];
            foreach ($p['internal_links'] as $l) {
                $t = $pages[$l['url']] ?? null;
                if (!$t) {
                    continue;
                }
                if ($t['status'] >= 400 || ($t['status'] === 0 && $t['error'])) {
                    $broken[] = $l['url'];
                } elseif ($t['redirects']) {
                    $redirecting[] = $l['url'];
                }
            }
            if ($broken) {
                $add('broken_internal_link', $url, implode(', ', array_slice($broken, 0, 5)));
            }
            if ($redirecting) {
                $add('internal_redirect_link', $url, implode(', ', array_slice($redirecting, 0, 5)));
            }
            if ($p['canonical'] && $p['canonical'] !== $url && isset($pages[$p['canonical']])) {
                $c = $pages[$p['canonical']];
                if ($c['status'] !== 200 || $c['redirects']) {
                    $add('canonical_broken', $url, $p['canonical']);
                }
            }

            if (!$indexable($p)) {
                continue;
            }
            // Checks that only matter for pages meant to rank.
            $title = $p['title'];
            if ($title === null || $title === '') {
                $add('missing_title', $url);
            } else {
                $titles[mb_strtolower($title)][] = $url;
                $len = mb_strlen($title);
                if ($len > 60) {
                    $add('title_too_long', $url, "$len car.");
                } elseif ($len < 25) {
                    $add('title_too_short', $url, "$len car.");
                }
            }
            $d = $p['meta_description'];
            if ($d === null || $d === '') {
                $add('missing_description', $url);
            } else {
                $descs[mb_strtolower($d)][] = $url;
                $len = mb_strlen($d);
                if ($len < 70 || $len > 160) {
                    $add('description_length', $url, "$len car.");
                }
            }
            if (!$p['h1']) {
                $add('missing_h1', $url);
            } elseif (count($p['h1']) > 1) {
                $add('multiple_h1', $url, count($p['h1']) . ' H1');
            }
            if ($p['word_count'] < 250) {
                $add('thin_content', $url, $p['word_count'] . ' palabras');
            }
            if ($p['content_hash'] && $p['word_count'] >= 50) {
                $hashes[$p['content_hash']][] = $url;
            }
            if ($p['depth'] !== 0 && $p['inlinks'] === 0 && $p['in_sitemap']) {
                $add('orphan_page', $url);
            } elseif ($p['depth'] !== 0 && $p['inlinks'] === 1) {
                $add('single_inlink', $url);
            }
            if (!$p['in_sitemap'] && $crawl['sitemap']['found']) {
                $add('not_in_sitemap', $url);
            }
        }
        foreach ($titles as $urls) {
            if (count($urls) > 1) {
                foreach ($urls as $u) {
                    $add('duplicate_title', $u, (count($urls) - 1) . ' más: ' . implode(', ', array_slice(array_diff($urls, [$u]), 0, 3)));
                }
            }
        }
        foreach ($descs as $urls) {
            if (count($urls) > 1) {
                foreach ($urls as $u) {
                    $add('duplicate_description', $u, (count($urls) - 1) . ' más');
                }
            }
        }
        foreach ($hashes as $urls) {
            if (count($urls) > 1) {
                foreach ($urls as $u) {
                    $add('duplicate_content', $u, 'igual que ' . implode(', ', array_slice(array_diff($urls, [$u]), 0, 3)));
                }
            }
        }

        // Site-wide checks.
        $site = [];
        if (!str_starts_with($crawl['origin'], 'https://')) {
            $site[] = 'no_https';
        }
        if ($crawl['robots']['exists'] && $crawl['robots']['blocks_all']) {
            $site[] = 'robots_blocks_all';
        }
        if (!$crawl['robots']['exists']) {
            $site[] = 'no_robots';
        }
        if (!$crawl['sitemap']['found']) {
            $site[] = 'no_sitemap';
        }
        $home = reset($pages);
        if ($home && str_starts_with($crawl['origin'], 'https://') && !$home['hsts']) {
            $site[] = 'no_hsts';
        }

        return self::summarize($hits, $site, $pages);
    }

    public static function isNoindex(array $p): bool
    {
        return str_contains($p['meta_robots'] ?? '', 'noindex') || str_contains($p['x_robots'] ?? '', 'noindex');
    }

    private static function summarize(array $hits, array $siteChecks, array $pages): array
    {
        $total = max(1, count($pages));
        $issues = [];
        $counts = ['error' => 0, 'warning' => 0, 'notice' => 0];
        $penalty = 0.0;
        $weights = ['error' => 12, 'warning' => 4, 'notice' => 0.5];

        foreach (self::SITE_CHECKS as $id => [$sev, $cat, $title, $advice]) {
            if (in_array($id, $siteChecks, true)) {
                $issues[] = compact('id', 'sev', 'cat', 'title', 'advice') + ['count' => 1, 'urls' => [], 'site_wide' => true];
                $counts[$sev]++;
                $penalty += $weights[$sev] * 1.5;
            }
        }
        foreach (self::CHECKS as $id => [$sev, $cat, $title, $advice]) {
            if (empty($hits[$id])) {
                continue;
            }
            $n = count($hits[$id]);
            $urls = [];
            foreach ($hits[$id] as $u => $detail) {
                $urls[] = ['url' => $u, 'detail' => $detail];
            }
            $issues[] = compact('id', 'sev', 'cat', 'title', 'advice') + ['count' => $n, 'urls' => $urls, 'site_wide' => false];
            $counts[$sev] += $n;
            // Penalty grows with the share of affected pages, but any occurrence costs something.
            $penalty += $weights[$sev] * (0.25 + 0.75 * min(1, $n / $total));
        }
        $order = ['error' => 0, 'warning' => 1, 'notice' => 2];
        usort($issues, fn($a, $b) => [$order[$a['sev']], -$a['count']] <=> [$order[$b['sev']], -$b['count']]);

        $pagesWithErrors = [];
        foreach ($issues as $i) {
            if ($i['sev'] === 'error') {
                foreach ($i['urls'] as $u) {
                    $pagesWithErrors[$u['url']] = true;
                }
            }
        }

        return [
            'health' => (int) max(0, min(100, round(100 - $penalty))),
            'counts' => $counts,
            'pages_with_errors' => count($pagesWithErrors),
            'issues' => $issues,
        ];
    }
}
