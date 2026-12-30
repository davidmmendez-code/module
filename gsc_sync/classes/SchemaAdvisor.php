<?php
/**
 * Explains in plain words what Google can show for a page given its structured data, what is missing and how to get it.
 * Input: a page of SchemaRules::analyze()['pages'] and what the module will add by itself. No PrestaShop dependencies.
 */
class SchemaAdvisor
{
    /** Plain names for the technical types. */
    const NAMES = ['Organization' => 'Tu empresa', 'WebSite' => 'Tu sitio web', 'WebPage' => 'Página web', 'BreadcrumbList' => 'Ruta de navegación',
        'ItemList' => 'Listado de productos', 'Product' => 'Producto', 'Offer' => 'Precio y disponibilidad', 'AggregateRating' => 'Valoraciones', 'LocalBusiness' => 'Tienda física',
        'Store' => 'Tienda física', 'Brand' => 'Marca', 'ListItem' => 'Elemento de lista', 'SearchAction' => 'Buscador interno', 'ImageObject' => 'Imagen', 'Review' => 'Opinión'];

    public static function name(string $type): string
    {
        return self::NAMES[$type] ?? $type;
    }

    private static function find(array $nodes, string $type): array
    {
        return array_values(array_filter($nodes, function ($n) use ($type) { return SchemaRules::canonicalType($n['type']) === $type; }));
    }

    /** True when at least one of the nodes has the field (it is not in its list of missing fields). */
    private static function anyHas(array $nodes, string $label): bool
    {
        foreach ($nodes as $n) {
            if (!in_array($label, $n['missing_recommended'], true) && !in_array($label, $n['missing_required'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array $page  kind, nodes, dups, mixed, errors (from SchemaRules)
     * @param array $ctx   kind; on (type switches); auto (module adds missing markup); replace (module's company data replaces the theme's);
     *                     org (logo?, sameas[], phone, email filled in the module)
     * @return array summary, checks [[label, status ok|auto|todo|info, detail]], problems [string]
     */
    public static function advise(string $kind, array $page, array $ctx): array
    {
        $nodes = $page['nodes'];
        $top = array_values(array_filter($nodes, function ($n) { return $n['top']; }));
        $on = $ctx['on'] ?? [];
        $auto = !empty($ctx['auto']);
        $replace = !empty($ctx['replace']);
        $org = $ctx['org'] ?? [];
        $checks = [];
        $add = function (string $label, string $status, string $detail) use (&$checks) { $checks[] = ['label' => $label, 'status' => $status, 'detail' => $detail]; };
        // what the module itself would publish for a kind of markup
        $moduleAdds = function (string $key) use ($on, $auto) { return $auto && !empty($on[$key]); };

        $orgNodes = self::find($top, 'Organization');
        $siteNodes = self::find($top, 'WebSite');
        $bc = self::find($top, 'BreadcrumbList');
        $products = self::find($top, 'Product');

        if ($kind === 'home') {
            $orgOn = $moduleAdds('organization');
            $themeHas = (bool) $orgNodes;
            $mine = $orgOn && (!$themeHas || $replace); // the module publishes the company data
            $item = function (string $label, string $field, bool $moduleHas, string $todo) use ($add, $themeHas, $replace, $mine, $orgNodes) {
                if ($mine && $moduleHas) {
                    $add($label, 'auto', $themeHas && $replace ? 'Lo publica SEOrganic con tus datos (sustituye al del tema).' : 'Lo añade SEOrganic.');
                } elseif ($themeHas && !$replace && self::anyHas($orgNodes, $field)) {
                    $add($label, 'ok', 'Ya lo declara tu tema.');
                } else {
                    $add($label, 'todo', $todo);
                }
            };
            $hasOrgMissing = $themeHas && !$replace;
            $howTheme = $hasOrgMissing ? ' Tu tema ya declara la empresa, así que activa «Usar los datos de SEOrganic en lugar de los del tema» para que se use.' : '';
            $item('Nombre de la empresa', 'nombre', $orgOn, 'Activa «Empresa y sitio web» en «Lo que añade el módulo».');
            $item('Logotipo', 'logotipo', $orgOn, 'Activa «Empresa y sitio web» o indica la URL del logotipo en «Datos de tu empresa».' . $howTheme);
            $item('Perfiles oficiales en redes sociales', 'redes sociales (sameAs)', $orgOn && !empty($org['sameas']), 'Escribe las direcciones de tus perfiles en «Datos de tu empresa».' . $howTheme);
            $item('Teléfono o email de contacto', 'contacto', $orgOn && (!empty($org['phone']) || !empty($org['email'])), 'Indica un teléfono o email en «Datos de tu empresa».' . $howTheme);
            $siteOk = $siteNodes && self::anyHas($siteNodes, 'nombre');
            if ($moduleAdds('organization') && (!$siteNodes || $replace)) {
                $add('Nombre del sitio web', 'auto', 'Lo añade SEOrganic.');
            } elseif ($siteOk) {
                $add('Nombre del sitio web', 'ok', 'Ya lo declara tu tema.');
            } else {
                $add('Nombre del sitio web', 'todo', $siteNodes ? 'El «WebSite» de tu tema no lleva nombre. Activa «Usar los datos de SEOrganic en lugar de los del tema».' : 'Activa «Empresa y sitio web».');
            }
        } elseif ($kind === 'product') {
            $offer = self::find($nodes, 'Offer');
            $priceOk = $products && $offer && !$offer[0]['missing_required'];
            $add('Precio y disponibilidad en el resultado', $priceOk ? 'ok' : ($moduleAdds('product') ? 'auto' : 'todo'),
                $priceOk ? 'Tu tema ya lo declara.' : ($moduleAdds('product') ? 'Lo añade SEOrganic con el precio, la moneda y el stock reales.' : 'Falta. Activa «Producto» en «Lo que añade el módulo».'));
            $rating = self::find($nodes, 'AggregateRating');
            $add('Estrellas de valoración', $rating ? 'ok' : 'info', $rating ? 'Tu tema ya las declara.' : 'Para que salgan estrellas hacen falta opiniones reales de clientes: instala un módulo de opiniones que las publique. SEOrganic no inventa valoraciones.');
            $ship = $offer && !in_array('envío', $offer[0]['missing_recommended'], true);
            $add('Gastos de envío y devoluciones', $ship ? 'ok' : 'info', $ship ? 'Ya figuran.' : 'Google los usa para destacar tu tienda en Shopping. Se configuran en Google Merchant Center (gratis) o en el marcado del tema; SEOrganic todavía no los añade.');
            $brand = $products && !in_array('marca', $products[0]['missing_recommended'], true);
            $add('Marca y referencia del producto', $brand ? 'ok' : ($moduleAdds('product') ? 'auto' : 'todo'),
                $brand ? 'Ya figuran.' : ($moduleAdds('product') ? 'SEOrganic las añade cuando el producto las tiene rellenas en su ficha.' : 'Rellena marca y referencia en la ficha del producto.'));
        }
        if (in_array($kind, ['product', 'category'], true)) {
            $add('Ruta de navegación (Inicio › Categoría › Producto)', $bc ? 'ok' : ($moduleAdds('breadcrumb') ? 'auto' : 'todo'),
                $bc ? 'Tu tema ya la declara.' : ($moduleAdds('breadcrumb') ? 'Lo añade SEOrganic.' : 'Falta. Activa «Ruta de navegación» en «Lo que añade el módulo».'));
        }

        $problems = [];
        foreach ($page['dups'] ?? [] as $type => $c) {
            $problems[] = self::name($type) . ' (' . $type . ') aparece ' . $c . ' veces en esta página. Google puede ver datos contradictorios. '
                . ($replace ? 'SEOrganic limpia los del tema.' : 'Activa «Usar los datos de SEOrganic en lugar de los del tema» o quita el sobrante en la plantilla.');
        }
        if (!empty($page['mixed'])) {
            $problems[] = 'El producto está declarado dos veces: en JSON-LD y en microdatos de la plantilla. Deja solo uno (mejor JSON-LD).';
        }
        if (!empty($page['errors'])) {
            $problems[] = $page['errors'] . ' bloque(s) de datos estructurados tienen errores de sintaxis y Google los ignora por completo. Suele ser un módulo o el tema: revísalos con «Probar en Google».';
        }
        $todo = count(array_filter($checks, function ($c) { return $c['status'] === 'todo'; }));
        $summary = $problems ? 'Hay ' . count($problems) . ' problema(s) que corregir.' : ($todo ? 'Faltan ' . $todo . ' cosa(s) por completar.' : 'Todo en orden.');
        return ['summary' => $summary, 'checks' => $checks, 'problems' => $problems];
    }
}
