<?php
/**
 * Drafts the SEO title and meta description for a page from what the shop already has (name, descriptions)
 * and, when it comes from Search Console, the search to cover. Rule based: a draft to review, never a final text.
 * No PrestaShop dependencies.
 */
class FixAdvisor
{
    const TITLE_MAX = 60;
    const DESC_MIN = 70;
    const DESC_MAX = 155;
    const TITLE_FIELD_MAX = 255;
    const DESC_FIELD_MAX = 512;

    const TITLE_CODES = ['title_length', 'title_duplicate', 'gsc_query_not_in_title', 'gsc_low_ctr', 'gsc_striking_distance'];
    const DESC_CODES = ['meta_description_missing', 'meta_description_length', 'description_duplicate', 'gsc_low_ctr', 'gsc_striking_distance'];

    public static function editable(string $code): bool
    {
        return in_array($code, self::TITLE_CODES, true) || in_array($code, self::DESC_CODES, true);
    }

    /** Plain text: no tags, entities decoded, single spaces, without the characters PrestaShop rejects in meta fields. */
    public static function clean(string $s): string
    {
        $s = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</li>', '</h1>', '</h2>', '</h3>', '</div>'], ' ', $s);
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8');
        $s = str_replace(['<', '>', ';', '=', '#', '{', '}'], ' ', $s);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** What is saved: cleaned and cut to the size of the database field. */
    public static function sanitize(string $s, int $max): string
    {
        return mb_substr(self::clean($s), 0, $max);
    }

    /** Cut at the end of a sentence if there is one in the second half, otherwise at a word. */
    public static function clip(string $s, int $max): string
    {
        $s = trim($s);
        if (mb_strlen($s) <= $max) {
            return $s;
        }
        $cut = mb_substr($s, 0, $max);
        if (preg_match('/^(.{' . (int) ($max / 2) . ',})[.!?](?=\s|$)/us', $cut, $m)) {
            return $m[1] . mb_substr($cut, mb_strlen($m[1]), 1);
        }
        $cut = preg_replace('/\s+\S*$/u', '', $cut);
        return rtrim($cut, " ,;:-–—") . '.';
    }

    private static function upperFirst(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    public static function title(array $row, string $shop, string $query = ''): string
    {
        $base = self::clean((string) $row['name']);
        if ($query !== '') {
            $missing = GscRules::missingTokens($query, $base);
            if ($missing) {
                $base = self::upperFirst(implode(' ', $missing)) . ' ' . $base;
            }
        }
        $suffix = $shop !== '' ? ' | ' . $shop : '';
        if (mb_strlen($base . $suffix) <= self::TITLE_MAX) {
            return $base . $suffix;
        }
        if (mb_strlen($base) <= self::TITLE_MAX) {
            return $base;
        }
        return rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($base, 0, self::TITLE_MAX + 1)), " ,;:-–—|");
    }

    public static function description(array $row, string $shop, string $query = ''): string
    {
        $name = self::clean((string) $row['name']);
        $text = self::clean((string) ($row['short'] ?? ''));
        if ($text === '') {
            $text = self::clean((string) ($row['long'] ?? ''));
        }
        $d = $text !== '' ? self::clip($text, 100) : $name;
        if (!preg_match('/[.!?]$/u', $d)) {
            $d .= '.';
        }
        if ($query !== '' && GscRules::missingTokens($query, $d . ' ' . $name)) {
            $d = self::upperFirst($query) . ': ' . $d;
        }
        $cta = $shop !== '' ? ' Descúbrelo en ' . $shop . '.' : '';
        if ($cta !== '' && mb_strlen($d . $cta) <= self::DESC_MAX) {
            $d .= $cta;
        }
        if (mb_strlen($d) < self::DESC_MIN && mb_strlen($d . ' Consulta características y precio.') <= self::DESC_MAX) {
            $d .= ' Consulta características y precio.';
        }
        return self::clip($d, self::DESC_MAX);
    }

    /**
     * @param array $row  name, meta_title, meta_description, short, long (current values)
     * @param array $ctx  shop (name), query (search to cover, optional)
     * @return array|null meta_title, meta_description (the draft; untouched fields keep their current value), why (what and why)
     */
    public static function propose(string $code, array $row, array $ctx): ?array
    {
        if (!self::editable($code)) {
            return null;
        }
        $shop = (string) ($ctx['shop'] ?? '');
        $query = trim((string) ($ctx['query'] ?? ''));
        $title = (string) $row['meta_title'];
        $desc = (string) $row['meta_description'];
        $why = [];
        if (in_array($code, self::TITLE_CODES, true)) {
            $title = self::title($row, $shop, $query);
            $why[] = $query !== '' && GscRules::missingTokens($query, (string) $row['name'])
                ? 'El título ahora incluye «' . $query . '», la búsqueda por la que Google ya te muestra.'
                : 'Título de 20 a 60 caracteres, con el nombre al principio para que no se corte.';
            if ($code === 'title_duplicate') {
                $why[] = 'Otra página tiene el mismo título: añade el modelo, la referencia o una característica que las distinga.';
            }
        }
        if (in_array($code, self::DESC_CODES, true)) {
            $desc = self::description($row, $shop, $query);
            $why[] = 'Descripción de 70 a 155 caracteres basada en el texto de la propia página' . ($query !== '' ? ' y la búsqueda «' . $query . '»' : '') . '. Revísala: añade un beneficio real (envío, garantía, modelo) si lo tienes.';
        }
        return ['meta_title' => $title, 'meta_description' => $desc, 'why' => implode(' ', $why)];
    }
}
