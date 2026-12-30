<?php
/**
 * Draft of the descriptive text of a category, built only from facts of the shop (name, number of products, brands, subcategories).
 * It never invents claims: what only the owner knows is left as «[COMPLETAR: …]» and the text cannot be saved until those marks are replaced.
 * No PrestaShop dependencies.
 */
class CategoryText
{
    const MARK = '[COMPLETAR';
    const MAX_LEN = 8000;
    const ALLOWED = '<p><h2><h3><ul><ol><li><strong><em><br>';

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function lower(string $s): string
    {
        return mb_strtolower($s);
    }

    private static function listOf(array $items): string
    {
        $items = array_values($items);
        $n = count($items);
        if ($n <= 1) {
            return $items[0] ?? '';
        }
        return implode(', ', array_slice($items, 0, $n - 1)) . ' y ' . $items[$n - 1];
    }

    /**
     * @param array $facts name, shop, count (active products), brands[] (most frequent first), subcategories[]
     * @return string HTML
     */
    public static function draft(array $facts): string
    {
        $name = trim((string) $facts['name']);
        $shop = trim((string) ($facts['shop'] ?? ''));
        $count = (int) ($facts['count'] ?? 0);
        $brands = array_slice(array_values(array_filter((array) ($facts['brands'] ?? []))), 0, 5);
        $subs = array_slice(array_values(array_filter((array) ($facts['subcategories'] ?? []))), 0, 6);

        $intro = ($shop !== '' ? 'En ' . self::h($shop) . ' ' : '') . ($count > 0 ? 'encontrarás ' . $count . ' producto' . ($count === 1 ? '' : 's') : 'encontrarás productos')
            . ' de <strong>' . self::h(self::lower($name)) . '</strong>'
            . ($brands ? ' de marcas como ' . self::h(self::listOf($brands)) : '') . '.';
        $html = '<p>' . $intro . ' ' . self::MARK . ': una frase sobre para quién es esta categoría y qué problema resuelve]</p>';
        if ($subs) {
            $html .= '<p>Explora por tipo: ' . self::h(self::listOf($subs)) . '.</p>';
        }
        $html .= '<h2>Cómo elegir ' . self::h(self::lower($name)) . '</h2><ul>'
            . '<li>' . self::MARK . ': primer criterio de compra (por ejemplo uso, tamaño o potencia)]</li>'
            . '<li>' . self::MARK . ': segundo criterio]</li>'
            . '<li>' . self::MARK . ': tercer criterio]</li></ul>';
        $html .= '<p>' . self::MARK . ': envío, garantía, asesoramiento o lo que os diferencia, solo si es cierto]</p>';
        return $html;
    }

    /** Keeps a small set of tags without attributes. Returns the cleaned HTML. */
    public static function sanitize(string $html): string
    {
        $html = strip_tags($html, self::ALLOWED);
        $html = (string) preg_replace('~<(p|h2|h3|ul|ol|li|strong|em|br)\b[^>]*>~i', '<$1>', $html); // attributes (onclick, style, href…) are dropped
        $html = (string) preg_replace('~<br>~i', '<br />', $html);
        return mb_substr(trim($html), 0, self::MAX_LEN);
    }

    /** True while the owner has not replaced the «[COMPLETAR …]» marks. */
    public static function hasPlaceholders(string $html): bool
    {
        return stripos($html, self::MARK) !== false;
    }

    /** Words of the visible text. */
    public static function words(string $html): int
    {
        $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8')));
        return $t === '' ? 0 : count(explode(' ', $t));
    }
}
