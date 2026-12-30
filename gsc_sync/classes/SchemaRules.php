<?php
/**
 * Deep analysis of the structured data (JSON-LD) found on the sample pages: which entities there are, what each one
 * lacks according to Google's documentation, and conflicts (duplicates, broken JSON, mixed formats).
 * Input: kind => ['url', 'facts' (HtmlInspector::inspect)]. No PrestaShop dependencies.
 */
class SchemaRules
{
    const KIND_NAMES = ['home' => 'Inicio', 'product' => 'Producto', 'category' => 'Categoría', 'cms' => 'Página de contenido', 'contact' => 'Contacto'];
    const MAX_JSON = 5000;
    /** Entities that should appear once per page. */
    const SINGLE = ['Product', 'Organization', 'WebSite', 'BreadcrumbList', 'LocalBusiness'];

    /** type => [required[], recommended[]]; each entry is a label => 'key|alternative key'. */
    const RULES = [
        'Product' => [
            ['nombre' => 'name', 'imagen' => 'image', 'oferta, valoraciones u opiniones' => 'offers|review|aggregateRating'],
            ['descripción' => 'description', 'referencia (sku, mpn o gtin)' => 'sku|mpn|gtin|gtin8|gtin12|gtin13|gtin14', 'marca' => 'brand', 'valoraciones' => 'aggregateRating|review'],
        ],
        'Offer' => [
            ['precio' => 'price|priceSpecification', 'moneda' => 'priceCurrency', 'disponibilidad' => 'availability'],
            ['validez del precio' => 'priceValidUntil', 'URL de la oferta' => 'url', 'condición' => 'itemCondition', 'envío' => 'shippingDetails', 'política de devoluciones' => 'hasMerchantReturnPolicy'],
        ],
        'Organization' => [
            ['nombre' => 'name'],
            ['logotipo' => 'logo', 'redes sociales (sameAs)' => 'sameAs', 'contacto' => 'contactPoint', 'URL' => 'url'],
        ],
        'WebSite' => [['URL' => 'url'], ['nombre' => 'name']],
        'BreadcrumbList' => [['elementos de la ruta' => 'itemListElement'], []],
        'LocalBusiness' => [
            ['nombre' => 'name', 'dirección' => 'address'],
            ['teléfono' => 'telephone', 'horario' => 'openingHoursSpecification|openingHours', 'coordenadas' => 'geo', 'imagen' => 'image', 'URL' => 'url'],
        ],
        'AggregateRating' => [['nota media' => 'ratingValue', 'número de valoraciones' => 'reviewCount|ratingCount'], []],
        'Review' => [['autor' => 'author', 'nota' => 'reviewRating'], ['fecha' => 'datePublished']],
    ];

    public static function canonicalType(string $type): string
    {
        if ($type === 'LocalBusiness' || substr($type, -5) === 'Store' || substr($type, -8) === 'Business') {
            return 'LocalBusiness';
        }
        return $type;
    }

    private static function present(array $data, string $spec): bool
    {
        foreach (explode('|', $spec) as $k) {
            if (isset($data[$k]) && $data[$k] !== '' && $data[$k] !== []) {
                return true;
            }
        }
        return false;
    }

    /** @return array [missing required labels, missing recommended labels] */
    public static function check(string $type, array $data): array
    {
        $rule = self::RULES[self::canonicalType($type)] ?? null;
        if (!$rule) {
            return [[], []];
        }
        $miss = function (array $spec) use ($data) {
            return array_keys(array_filter($spec, function ($keys) use ($data) { return !self::present($data, $keys); }));
        };
        return [$miss($rule[0]), $miss($rule[1])];
    }

    private static function pretty(array $data): string
    {
        $j = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return mb_strlen($j) > self::MAX_JSON ? mb_substr($j, 0, self::MAX_JSON) . "\n… (recortado)" : $j;
    }

    /** Breadcrumb items without position or name. */
    private static function badBreadcrumb(array $data): bool
    {
        foreach ((array) ($data['itemListElement'] ?? []) as $li) {
            if (!is_array($li) || !isset($li['position']) || (empty($li['name']) && empty($li['item']['name'] ?? ''))) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array [pages => kind => [url, errors, microdata, nodes[]], findings => []]
     */
    public static function analyze(array $pages): array
    {
        $report = [];
        $acc = ['invalid' => [], 'dup' => [], 'mixed' => [], 'prod' => [], 'offer' => [], 'org' => [], 'bc' => [], 'local' => []];
        foreach ($pages as $kind => $p) {
            if (!empty($p['error']) || empty($p['facts']) || !isset(self::KIND_NAMES[$kind])) {
                continue;
            }
            $f = $p['facts'];
            $label = self::KIND_NAMES[$kind];
            $item = ['label' => $label . ' · ' . $p['url'], 'url' => $p['url']];
            $page = ['url' => $p['url'], 'label' => $label, 'errors' => (int) ($f['jsonld_errors'] ?? 0), 'microdata' => $f['microdata'] ?? [], 'nodes' => []];
            if ($page['errors'] > 0) {
                $acc['invalid'][] = $item;
            }
            $count = [];
            foreach ($f['jsonld'] ?? [] as $n) {
                $type = self::canonicalType((string) $n['type']);
                if (!isset(self::RULES[$type]) && empty($n['top'])) {
                    continue;
                }
                [$req, $rec] = self::check($n['type'], $n['data']);
                $page['nodes'][] = ['type' => (string) $n['type'], 'top' => !empty($n['top']), 'missing_required' => $req, 'missing_recommended' => $rec,
                    'known' => isset(self::RULES[$type]), 'json' => !empty($n['top']) ? self::pretty($n['data']) : ''];
                if (!empty($n['top']) && in_array($type, self::SINGLE, true)) {
                    $count[$type] = ($count[$type] ?? 0) + 1;
                }
                switch ($type) {
                    case 'Product':
                        if ($rec) {
                            $acc['prod'][] = ['label' => $label . ' · falta ' . implode(', ', $rec), 'url' => $p['url']];
                        }
                        break;
                    case 'Offer':
                        if ($rec) {
                            $acc['offer'][$kind] = ['label' => $label . ' · falta ' . implode(', ', $rec), 'url' => $p['url']];
                        }
                        break;
                    case 'Organization':
                        if (!empty($n['top']) && $rec) {
                            $acc['org'][] = ['label' => $label . ' · falta ' . implode(', ', $rec), 'url' => $p['url']];
                        }
                        break;
                    case 'BreadcrumbList':
                        if (self::badBreadcrumb($n['data'])) {
                            $acc['bc'][] = $item;
                        }
                        break;
                    case 'LocalBusiness':
                        if ($req || $rec) {
                            $acc['local'][] = ['label' => $label . ' · falta ' . implode(', ', array_merge($req, $rec)), 'url' => $p['url']];
                        }
                        break;
                }
            }
            $page['dups'] = array_filter($count, function ($c) { return $c > 1; });
            $page['mixed'] = in_array('Product', $f['microdata'] ?? [], true) && isset($count['Product']);
            foreach ($count as $type => $c) {
                if ($c > 1) {
                    $acc['dup'][] = ['label' => $label . ' · ' . $type . ' ×' . $c, 'url' => $p['url']];
                }
            }
            if (in_array('Product', $f['microdata'] ?? [], true) && isset($count['Product'])) {
                $acc['mixed'][] = $item;
            }
            $report[$kind] = $page;
        }
        return ['pages' => $report, 'findings' => self::findings($acc)];
    }

    private static function findings(array $a): array
    {
        $out = [];
        $add = function (string $code, string $sev, string $title, string $why, string $fix, array $items) use (&$out) {
            if ($items) {
                $out[] = SeoFinding::make($code, $sev, $title, $why, $fix, array_values($items), false);
            }
        };
        $add('sd_invalid_json', 'high', 'Datos estructurados con errores de sintaxis',
            'Un bloque JSON-LD mal formado se ignora por completo: Google no lee nada de lo que hay en él.',
            'Corrige el bloque (suele ser una coma o una comilla de más, a menudo en un módulo o en el tema) y valida la página con la prueba de resultados enriquecidos de Google.', $a['invalid']);
        $add('sd_duplicate_type', 'medium', 'Datos estructurados duplicados en la misma página',
            'Si el tema y un módulo añaden el mismo tipo (por ejemplo dos Product), Google puede ver datos contradictorios y no mostrar el resultado enriquecido.',
            'Deja solo una fuente: desactiva el marcado del módulo que sobra o el del tema.', $a['dup']);
        $add('sd_mixed_formats', 'low', 'Producto en JSON-LD y en microdatos a la vez',
            'Google lee los dos formatos y, si no coinciden en precio o disponibilidad, puede marcar conflictos.',
            'Mantén uno solo, preferiblemente JSON-LD.', $a['mixed']);
        $add('sd_product_recommended', 'low', 'Producto sin datos recomendados (marca, referencia, valoraciones…)',
            'Google los usa para identificar el producto y mostrar estrellas o incluirlo en Shopping gratuito.',
            'Completa marca y referencia (sku, mpn o gtin) en la ficha del producto. Para las estrellas necesitas un módulo de opiniones de clientes y que añada sus valoraciones reales.', $a['prod']);
        $add('sd_offer_recommended', 'low', 'Oferta sin envío ni política de devoluciones',
            'Para aparecer en los listados de comerciantes de Google conviene indicar los gastos de envío, el plazo y las devoluciones.',
            'Añade shippingDetails y hasMerchantReturnPolicy (o configúralos en Google Merchant Center).', $a['offer']);
        $add('sd_organization_recommended', 'low', 'Organización sin logotipo, redes sociales o contacto',
            'Ayudan a Google a reconocer la marca y a mostrar su logotipo y perfiles oficiales.',
            'Completa estos datos en la pestaña «Datos estructurados» de este módulo.', $a['org']);
        $add('sd_breadcrumb_invalid', 'medium', 'Ruta de navegación con elementos incompletos',
            'Cada elemento necesita nombre y posición; si falta alguno Google descarta la ruta.',
            'Revisa el BreadcrumbList del tema o módulo que lo genera.', $a['bc']);
        $add('sd_localbusiness_incomplete', 'medium', 'Negocio local con datos incompletos',
            'Sin dirección, teléfono u horario Google no puede mostrar la tienda en búsquedas locales ni en Maps.',
            'Completa la dirección, el teléfono y el horario en Parámetros de la tienda → Contacto → Tiendas.', $a['local']);
        return $out;
    }
}
