<?php
require_once __DIR__ . '/SeoFinding.php';

/**
 * Internal link opportunities: a page's text mentions the name of a category but does not link to it.
 * Rows: type, id, name, long (html), url. Only categories are targets. No PrestaShop dependencies.
 */
class LinkSuggester
{
    const MIN_NAME = 5;
    const PER_PAGE = 3;

    private static function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8')));
    }

    private static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    public static function analyze(array $rows): ?array
    {
        $targets = array_values(array_filter($rows, function ($r) { return $r['type'] === 'category' && mb_strlen(trim($r['name'])) >= self::MIN_NAME && $r['url'] !== ''; }));
        // longer names first, so «máquinas de coser industriales» wins over «máquinas de coser»
        usort($targets, function ($a, $b) { return mb_strlen($b['name']) <=> mb_strlen($a['name']); });
        $items = [];
        foreach ($rows as $src) {
            if (trim((string) $src['long']) === '') {
                continue;
            }
            $plain = self::text((string) $src['long']);
            $found = 0;
            $taken = mb_strtolower($plain);
            foreach ($targets as $t) {
                if ($found >= self::PER_PAGE) {
                    break;
                }
                if ($src['type'] === 'category' && (int) $src['id'] === (int) $t['id']) {
                    continue;
                }
                $name = mb_strtolower(trim($t['name']));
                if (!preg_match('/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u', $taken)) {
                    continue;
                }
                $p = self::path($t['url']);
                if ($p !== '' && stripos((string) $src['long'], $p) !== false) {
                    continue; // already linked
                }
                $taken = str_replace($name, str_repeat('·', mb_strlen($name)), $taken); // a mention counts once and shorter names inside it do not repeat it
                $found++;
                $items[] = ['label' => '#' . $src['id'] . ' ' . $src['name'], 'url' => $src['url'], 'type' => $src['type'], 'id' => (int) $src['id'],
                    'detail' => 'Menciona «' . $t['name'] . '» sin enlazarla → ' . $t['url']];
            }
        }
        if (!$items) {
            return null;
        }
        return SeoFinding::make('internal_links_missing', 'low', 'Textos que mencionan una categoría sin enlazarla',
            'Los enlaces internos reparten la autoridad de tu web y ayudan a Google a descubrir y entender tus categorías. Un texto que habla de «máquinas de coser» sin enlazar a esa categoría desperdicia esa señal.',
            'Edita el texto de cada página y convierte esa mención en un enlace a la categoría indicada (en PrestaShop: seleccionar la palabra → botón de enlace). Enlaza solo la primera mención y solo donde resulte natural.',
            $items, false);
    }
}
