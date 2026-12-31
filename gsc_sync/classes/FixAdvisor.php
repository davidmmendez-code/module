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
        // No shop name: it spends characters and most themes already add it to the title.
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
        // the description should say what the page is: start with the name when the text does not mention it
        $head = implode(' ', array_slice(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY), 0, 2));
        if ($head !== '' && $text !== '' && mb_stripos($d, $head) === false && mb_strlen($name . ': ' . $d) <= self::DESC_MAX - 20) {
            $d = $name . ': ' . lcfirst_mb($d);
        }
        if ($query !== '' && GscRules::missingTokens($query, $d . ' ' . $name)) {
            $d = self::upperFirst($query) . ': ' . $d;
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
        if (trim($title) === '') { // an empty title would show «(sin título)» in the preview: propose one (deleting it keeps Google using the page name)
            $title = self::title($row, $shop, $query);
            $why[] = 'Esta página no tiene título SEO propio y Google usa su nombre: te propongo uno (si no lo quieres, bórralo y se seguirá usando el nombre).';
        }
        return ['meta_title' => $title, 'meta_description' => $desc, 'why' => implode(' ', $why), 'tips' => self::tips($code, $row, $title, $desc, $shop, $query)];
    }

    /**
     * Checklist for the person editing: what a good text needs, and whether the draft already does it.
     * @return array [[bool done, string text]]
     */
    public static function tips(string $code, array $row, string $title, string $desc, string $shop = '', string $query = ''): array
    {
        $name = self::clean((string) $row['name']);
        $head = implode(' ', array_slice(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY), 0, 2));
        $has = function (string $text) use ($head) { return $head !== '' && mb_stripos($text, $head) !== false; };
        $out = [];
        if ($query !== '') {
            $both = $title . ' ' . $desc;
            $out[] = [!GscRules::missingTokens($query, $both), 'Incluye la búsqueda real «' . $query . '»: Google resalta en negrita lo que coincide con lo que escribió el usuario y eso sube los clics.'];
        }
        if (in_array($code, self::DESC_CODES, true)) {
            $n = mb_strlen($desc);
            $out[] = [$n >= self::DESC_MIN && $n <= self::DESC_MAX, 'Entre ' . self::DESC_MIN . ' y ' . self::DESC_MAX . ' caracteres (ahora ' . $n . '): más corta desaprovecha el espacio, más larga Google la corta.'];
            $out[] = [$has($desc), 'Di qué es la página («' . $head . '…»): quien busca confirma que es lo que quería y Google la relaciona mejor con esa búsqueda.'];
            $out[] = [(bool) preg_match('/\d/', $desc), 'Un dato concreto (modelo, medida, cantidad, precio desde…) destaca entre resultados parecidos y atrae más clics.'];
            $out[] = [false, 'Un beneficio real que puedas cumplir (envío, garantía, asesoramiento) mejora el porcentaje de clics. Solo si es cierto: aquí no puedo saberlo.'];
            $out[] = [(bool) preg_match('/(descubre|compra|consulta|pide|elige|ver|conoce)/iu', $desc), 'Una llamada a la acción (descubre, compra, consulta…) anima a pulsar: más clics con la misma posición.'];
        }
        if (in_array($code, self::TITLE_CODES, true) || trim($title) !== '') {
            $n = mb_strlen($title);
            $out[] = [$n >= 20 && $n <= self::TITLE_MAX, 'Título de 20 a ' . self::TITLE_MAX . ' caracteres (ahora ' . $n . '): si pasa de ' . self::TITLE_MAX . ' Google lo corta.'];
            $out[] = [$has($title), 'La palabra que más buscan, al principio: Google da más peso al inicio del título y es lo último que corta.'];
            if ($code === 'title_duplicate') {
                $out[] = [false, 'Debe diferenciarse del de las otras páginas: añade tamaño, color, referencia o capacidad.'];
            }
        }
        return $out;
    }
}

/** First letter in lower case, multibyte safe (the description continues after «Name: »). */
function lcfirst_mb(string $s): string
{
    return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}
