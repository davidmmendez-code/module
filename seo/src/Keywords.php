<?php
namespace Seo;

/**
 * On-page keyword extraction. Finds the terms (1-3 words) a site targets, weighting where they appear:
 * title > H1 > H2/meta description > body. Terms are matched accent-insensitively.
 */
class Keywords
{
    private const WEIGHTS = ['title' => 5, 'h1' => 4, 'h2' => 2, 'desc' => 2, 'body' => 1];

    private const STOP = 'a al algo algunas algunos ante antes aqui asi aun aunque bajo bien cada como con contra cual cuales cuando de del desde donde dos el ella ellas ellos en entre era eres es esa esas ese eso esos esta estas este esto estos fue fueron ha hace hacer han hasta hay la las le les lo los mas me mi mis mucho muy nada ni no nos nuestra nuestro nuestros nuestras o os otra otro otros para pero poco por porque que quien se sea segun ser si sin sobre solo son su sus tal tambien tan te tener tiene tienen todo todos tras tu tus un una uno unos unas usted ya y yo vez ver puede pueden cual mejor nuevo nueva nuevos nuevas aqui alli este esta '
        . 'the and for with you your our are from this that was were will can all not but have has more out about into its it of to in on at by an or be as is '
        . 'inicio home menu carrito cesta cuenta login registro buscar busqueda envio envios gratis iva eur euros precio precios oferta ofertas comprar compra anadir ver leer mas pagina tienda online web politica privacidad cookies aviso legal contacto contactar telefono email condiciones devoluciones copyright derechos reservados categorias categoria productos producto blog articulos entradas siguiente anterior todos todas uso usos otra otras otro etc encuentra encontrar encuentras descubre oficial mejores innovacion calidad gama elegir actual original tipos modelos amplia amplio gran grandes grande variedad todo nuestra nuestras cantidad descripcion customer reviews review reviews valoraciones opiniones unidades disponible stock agotado sku referencia marca compartir whatsapp facebook instagram twitter pinterest youtube newsletter suscribete';

    private static ?array $stop = null;

    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'ï' => 'i', 'ç' => 'c']);
        return $s; // ñ is kept: it changes meaning (año/ano)
    }

    /**
     * Matching key for a term: light Spanish singularisation per word, so
     * "máquinas de coser" and "máquina de coser" count as the same topic.
     */
    public static function key(string $term): string
    {
        return implode(' ', array_map(function (string $w) {
            if (mb_strlen($w) > 5 && preg_match('/[^aeiou]es$/u', $w) && !preg_match('/(ces|ses)$/u', $w)) {
                return mb_substr($w, 0, -2); // industriales → industrial
            }
            if (mb_strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss')) {
                return mb_substr($w, 0, -1); // máquinas → máquina
            }
            return $w;
        }, explode(' ', $term)));
    }

    /** @return string[] word tokens */
    public static function tokens(string $text): array
    {
        preg_match_all('/[\p{L}][\p{L}\p{N}]*(?:-[\p{L}\p{N}]+)*|\p{N}+[\p{L}]+/u', self::normalize($text), $m);
        return $m[0];
    }

    /** All 1-3 word n-grams whose first and last words are not stop words. */
    public static function ngrams(string $text, int $max = 3): array
    {
        self::$stop ??= array_flip(explode(' ', self::STOP));
        $tok = self::tokens($text);
        $out = [];
        $n = count($tok);
        for ($i = 0; $i < $n; $i++) {
            for ($len = 1; $len <= $max && $i + $len <= $n; $len++) {
                $first = $tok[$i];
                $last = $tok[$i + $len - 1];
                if (isset(self::$stop[$first]) || isset(self::$stop[$last]) || mb_strlen($first) < 3 || mb_strlen($last) < 3 || is_numeric($last)) {
                    continue;
                }
                $words = array_slice($tok, $i, $len);
                if (count(array_unique($words)) < $len) {
                    continue; // "singer singer"
                }
                $out[] = implode(' ', $words);
            }
        }
        return $out;
    }

    /**
     * Site-level keyword profile.
     *
     * @return array<string,array{term:string,score:float,pages:int,in_title:int,in_h1:int,top_url:string}>
     */
    public static function profile(array $pages): array
    {
        $terms = [];
        $surface = [];
        foreach ($pages as $p) {
            if (!$p['is_html'] || $p['status'] !== 200 || $p['redirects'] || Auditor::isNoindex($p)) {
                continue;
            }
            $zones = [
                'title' => (string) $p['title'],
                'h1' => implode(' . ', $p['h1']),
                'h2' => implode(' . ', array_slice($p['h2'], 0, 20)),
                'desc' => (string) $p['meta_description'],
                'body' => mb_substr($p['text'], 0, 8000),
            ];
            $pageScore = [];
            $flags = [];
            foreach ($zones as $zone => $text) {
                $grams = self::ngrams($text);
                $counts = [];
                foreach ($grams as $g) {
                    $k = self::key($g);
                    $counts[$k] = ($counts[$k] ?? 0) + 1;
                    $surface[$k][$g] = ($surface[$k][$g] ?? 0) + 1;
                }
                foreach ($counts as $g => $c) {
                    // Body counts saturate: repeating a word 50 times is not 50× more relevant.
                    $w = self::WEIGHTS[$zone] * ($zone === 'body' ? min(3, log(1 + $c, 2)) : 1);
                    $w *= 1 + 0.3 * (substr_count($g, ' ')); // phrases are more specific
                    $pageScore[$g] = ($pageScore[$g] ?? 0) + $w;
                    if ($zone === 'title' || $zone === 'h1') {
                        $flags[$g][$zone] = true;
                    }
                }
            }
            foreach ($pageScore as $g => $sc) {
                $t = &$terms[$g];
                $t ??= ['term' => $g, 'score' => 0.0, 'pages' => 0, 'in_title' => 0, 'in_h1' => 0, 'top_url' => '', 'top' => 0];
                $t['score'] += $sc;
                $t['pages']++;
                $t['in_title'] += isset($flags[$g]['title']) ? 1 : 0;
                $t['in_h1'] += isset($flags[$g]['h1']) ? 1 : 0;
                if ($sc > $t['top']) {
                    $t['top'] = $sc;
                    $t['top_url'] = $p['url'];
                }
                unset($t);
            }
        }
        // Show the most common written form of each key.
        foreach ($terms as $k => &$t) {
            arsort($surface[$k]);
            $t['term'] = array_key_first($surface[$k]);
        }
        unset($t);
        $n = max(1, count($pages));
        foreach ($terms as $g => &$t) {
            // Boilerplate (menu/footer words on almost every page) is not a topic.
            $headed = $t['in_title'] + $t['in_h1'];
            if ($n >= 5 && $t['pages'] / $n >= 0.6 && $t['in_title'] < $t['pages'] * 0.3) {
                unset($terms[$g]);
                continue;
            }
            // Repeated body-only phrases (legal notes, banners, widgets) are template text.
            if ($n >= 5 && $headed === 0 && str_contains($g, ' ') && $t['pages'] / $n >= 0.3) {
                unset($terms[$g]);
                continue;
            }
            if ($t['in_title'] + $t['in_h1'] === 0 && $t['pages'] < 2) {
                unset($terms[$g]);
                continue;
            }
            $t['score'] = round($t['score'], 1);
            unset($t['top']);
        }
        unset($t);
        uasort($terms, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice(self::dedupe($terms), 0, 300, true);
    }

    /** Drops terms that only appear as part of a longer phrase with a similar score. */
    private static function dedupe(array $terms): array
    {
        $keys = array_keys($terms);
        $phrases = array_filter($keys, fn($t) => str_contains($t, ' '));
        foreach ($keys as $g) {
            $t = $terms[$g];
            foreach ($phrases as $ph) {
                if ($ph === $g || !isset($terms[$ph]) || substr_count($ph, ' ') <= substr_count($g, ' ')) {
                    continue;
                }
                if ($terms[$ph]['pages'] >= $t['pages'] * 0.9 && str_contains(" $ph ", " $g ")) {
                    unset($terms[$g]);
                    break;
                }
            }
        }
        return $terms;
    }
}
