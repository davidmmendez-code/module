<?php
require_once __DIR__ . "/PositionTracker.php";
require_once __DIR__ . "/BlogIdeas.php";
/**
 * Turns Search Console data (clicks, impressions, CTR, position) into content recommendations.
 * Rows: [query, page, clicks, impressions, ctr (0-1), position]. No PrestaShop dependencies.
 */
class GscRules
{
    const MIN_IMP_CTR = 50;       // impressions needed to judge a low CTR
    const MIN_IMP_STRIKING = 30;
    const MIN_IMP_TITLE = 30;
    const MIN_IMP_CANNIBAL = 20;
    const DROP_PERCENT = 25;      // clicks drop that triggers an alert
    const DROP_MIN_CLICKS = 50;   // previous clicks needed for the drop to mean anything
    const EXPECTED_CTR = [1 => 0.28, 2 => 0.15, 3 => 0.10, 4 => 0.07, 5 => 0.05, 6 => 0.04, 7 => 0.03, 8 => 0.025, 9 => 0.02, 10 => 0.018];
    const STOPWORDS = ['de', 'del', 'la', 'las', 'el', 'los', 'para', 'con', 'por', 'una', 'uno', 'que', 'en', 'y', 'a', 'al'];

    public static function normalizeUrl(string $u): string
    {
        $p = parse_url(trim($u));
        $host = strtolower(preg_replace('/^www\./i', '', (string) ($p['host'] ?? '')));
        return $host . rtrim(strtolower((string) ($p['path'] ?? '')), '/');
    }

    private static function plain(string $s): string
    {
        $s = mb_strtolower($s);
        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    /** The meaningful words of the query (as typed, lower case) that the text does not contain. */
    public static function missingTokens(string $query, string $text): array
    {
        $plainText = self::plain($text);
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) as $w) {
            if (mb_strlen($w) >= 3 && !in_array(self::plain($w), self::STOPWORDS, true) && strpos($plainText, self::plain($w)) === false && !in_array($w, $out, true)) {
                $out[] = $w;
            }
        }
        return $out;
    }

    /** True if the page text does not contain every meaningful word of the query. */
    public static function titleMisses(string $query, string $text): bool
    {
        $text = self::plain($text);
        $tokens = array_filter(preg_split('/[^\p{L}\p{N}]+/u', self::plain($query)), function ($t) {
            return mb_strlen($t) >= 3 && !in_array($t, self::STOPWORDS, true);
        });
        foreach ($tokens as $t) {
            if (strpos($text, $t) === false) {
                return true;
            }
        }
        return false;
    }

    /** One query on one page. 'page_label' names the page (group title) and 'detail' is the line shown under it. */
    /** Extra clicks in the period if this query reached 60% of the usual CTR for its position (a deliberately modest target). */
    public static function gainLowCtr(array $r): float
    {
        $pos = (int) round($r['position']);
        return isset(self::EXPECTED_CTR[$pos]) ? max(0, $r['impressions'] * self::EXPECTED_CTR[$pos] * 0.6 - $r['impressions'] * $r['ctr']) : 0;
    }

    /** Extra clicks if a query in positions 9-20 reached position 8 with half of that position's usual CTR. */
    public static function gainStriking(array $r): float
    {
        return max(0, $r['impressions'] * self::EXPECTED_CTR[8] * 0.5 - $r['impressions'] * $r['ctr']);
    }

    private static function item(array $r, string $label = '', array $catalog = [], float $gain = 0): array
    {
        $detail = sprintf('«%s» · pos %s · %d imp · CTR %s%%',
            $r['query'], number_format($r['position'], 1, ',', ''), $r['impressions'], number_format($r['ctr'] * 100, 1, ',', ''));
        $known = $catalog[self::normalizeUrl($r['page'])]['label'] ?? '';
        $path = (string) parse_url($r['page'], PHP_URL_PATH);
        $entry = $catalog[self::normalizeUrl($r['page'])] ?? null;
        return ['label' => ($label !== '' ? $label . ' · ' : '') . $detail, 'url' => $r['page'], 'weight' => $r['impressions'],
            'detail' => $detail, 'query' => $r['query'], 'gain' => round($gain, 1),
            'type' => $entry['type'] ?? null, 'id' => isset($entry['id']) ? (int) $entry['id'] : null, 'page_label' => $label !== '' ? $label : ($known !== '' ? $known : ($path !== '' ? $path : $r['page']))];
    }

    private static function make(string $code, string $sev, string $title, string $why, string $fix, array $items): ?array
    {
        if (!$items) {
            return null;
        }
        usort($items, function ($a, $b) { return $b['weight'] <=> $a['weight']; });
        $total = array_sum(array_column($items, 'weight'));
        $f = SeoFinding::make($code, $sev, $title, $why, $fix, array_map(function ($i) {
            return array_diff_key($i, ['weight' => 1]);
        }, $items), false);
        $f['count'] = count($items);
        $f['impressions'] = $total;
        $gain = array_sum(array_column($items, 'gain'));
        if ($gain > 0) {
            $f['gain'] = (int) round($gain);
        }
        return $f;
    }

    /**
     * @param array $rows    query/page rows of the current period
     * @param array $catalog normalizedUrl => ['label', 'text', 'type', 'url'] (shop pages with their title text)
     * @param array $cur     totals of the current period (clicks, impressions, ...), or []
     * @param array $prev    totals of the previous period, or []
     */
    public static function analyze(array $rows, array $catalog, array $cur, array $prev): array
    {
        $out = [];

        // 1. Ranking on page one but few clicks: the snippet is not convincing.
        $low = [];
        foreach ($rows as $r) {
            $pos = (int) round($r['position']);
            if ($r['impressions'] >= self::MIN_IMP_CTR && $pos >= 1 && $pos <= 10 && $r['ctr'] < self::EXPECTED_CTR[$pos] * 0.5) {
                $low[] = self::item($r, '', $catalog, self::gainLowCtr($r));
            }
        }
        $out[] = self::make('gsc_low_ctr', array_sum(array_column($low, 'weight')) >= 2000 ? 'high' : 'medium',
            'Salen en la primera página pero reciben pocos clics',
            'Google te muestra, pero el título y la descripción no convencen: el CTR es menos de la mitad de lo normal para esa posición. Es la mejora más rápida porque ya tienes las impresiones.',
            'Reescribe el título y la meta descripción incluyendo la búsqueda exacta, un beneficio claro (envío, garantía, modelo) y una llamada a la acción.', $low);

        // 2. Close to page one.
        $near = [];
        foreach ($rows as $r) {
            if ($r['impressions'] >= self::MIN_IMP_STRIKING && $r['position'] > 8 && $r['position'] <= 20) {
                $near[] = self::item($r, '', $catalog, self::gainStriking($r));
            }
        }
        $out[] = self::make('gsc_striking_distance', 'medium', 'Búsquedas a un paso de la primera página',
            'Estás en las posiciones 9 a 20: con un pequeño empujón pasarías a la primera página, donde llegan casi todos los clics.',
            'Incluye la búsqueda en el título, el H1 y el primer párrafo, amplía el texto con lo que responde a esa búsqueda y enlaza a la página desde otras páginas de la tienda.', $near);

        // 3. The best query of a page is not in its title/name.
        $best = [];
        foreach ($rows as $r) {
            $k = self::normalizeUrl($r['page']);
            if (isset($catalog[$k]) && $r['impressions'] >= self::MIN_IMP_TITLE && $r['position'] <= 30
                && (!isset($best[$k]) || $r['impressions'] > $best[$k]['impressions'])) {
                $best[$k] = $r;
            }
        }
        $miss = [];
        foreach ($best as $k => $r) {
            if (self::titleMisses($r['query'], $catalog[$k]['text'])) {
                $miss[] = self::item($r, $catalog[$k]["label"], $catalog);
            }
        }
        $out[] = self::make('gsc_query_not_in_title', 'medium', 'La búsqueda principal no aparece en el título de la página',
            'Google ya relaciona la página con esa búsqueda, pero el título no la menciona, y eso limita la posición y los clics.',
            'Añade las palabras de la búsqueda al título SEO y al nombre o H1 de la página, sin forzar el texto.', $miss);

        // 4. Several pages compete for the same query.
        $byQuery = [];
        foreach ($rows as $r) {
            if ($r['impressions'] >= self::MIN_IMP_CANNIBAL && $r['position'] <= 30) {
                $byQuery[$r['query']][self::normalizeUrl($r['page'])] = $r;
            }
        }
        $cannibal = [];
        foreach ($byQuery as $q => $pages) {
            if (count($pages) > 1) {
                $imp = array_sum(array_column($pages, 'impressions'));
                $cannibal[] = ['label' => sprintf('«%s» · %d páginas compiten · %d imp', $q, count($pages), $imp),
                    'url' => reset($pages)['page'], 'weight' => $imp];
            }
        }
        $out[] = self::make('gsc_cannibalization', 'medium', 'Varias páginas compiten por la misma búsqueda',
            'Cuando dos páginas de tu tienda responden a la misma búsqueda, Google alterna entre ellas y ninguna sube.',
            'Decide cuál es la principal, diferencia el texto de las demás, enlaza hacia la principal y, si son casi iguales, fusiónalas con una redirección 301.', $cannibal);

        // 5. Shop pages Google never showed.
        if (($cur['impressions'] ?? 0) >= 100) {
            $seen = [];
            foreach ($rows as $r) {
                $seen[self::normalizeUrl($r['page'])] = true;
            }
            $none = [];
            foreach ($catalog as $k => $c) {
                if (in_array($c['type'], ['product', 'category'], true) && !isset($seen[$k])) {
                    $none[] = ['label' => $c['label'], 'url' => $c['url'], 'weight' => 0];
                }
            }
            $out[] = self::make('gsc_no_impressions', 'low', 'Páginas de la tienda que Google no ha mostrado nunca',
                'No aparecen en ningún resultado (en los datos disponibles): puede que no estén indexadas, que casi nadie las busque o que estén enterradas.',
                'En Search Console, inspecciona la URL y mira si está indexada. Si lo está, mejora su texto y enlázala desde la portada o categorías.', $none);
        }

        // 6. Traffic drop.
        if (($prev['clicks'] ?? 0) >= self::DROP_MIN_CLICKS) {
            $change = ($cur['clicks'] ?? 0) / $prev['clicks'] - 1;
            if ($change * 100 <= -self::DROP_PERCENT) {
                $f = SeoFinding::make('gsc_clicks_drop', 'high', 'Los clics desde Google han caído',
                    sprintf('Clics de los últimos 28 días: %d, frente a %d del periodo anterior (%s%%).', $cur['clicks'] ?? 0, $prev['clicks'], number_format($change * 100, 0, ',', '')),
                    'Revisa si hubo cambios recientes (tema, URLs, plantilla), páginas con error 404 o noindex, y si hay avisos en Search Console → Indexación. Después mira qué páginas y búsquedas han perdido más.', [], false);
                $f['count'] = 1;
                array_unshift($out, $f);
            }
        }
        $out[] = BlogIdeas::find($rows);
        return array_values(array_filter($out));
    }

    /** Totals with change versus the previous period, plus the top queries and pages. */
    public static function summary(array $rows, array $cur, array $prev, string $period): array
    {
        $agg = function (string $key) use ($rows) {
            $a = [];
            foreach ($rows as $r) {
                $k = $r[$key];
                $a[$k] = $a[$k] ?? ['name' => $k, 'clicks' => 0, 'impressions' => 0, 'posw' => 0];
                $a[$k]['clicks'] += $r['clicks'];
                $a[$k]['impressions'] += $r['impressions'];
                $a[$k]['posw'] += $r['position'] * $r['impressions'];
            }
            usort($a, function ($x, $y) { return [$y['clicks'], $y['impressions']] <=> [$x['clicks'], $x['impressions']]; });
            return array_map(function ($x) {
                return ['name' => $x['name'], 'clicks' => $x['clicks'], 'impressions' => $x['impressions'],
                    'position' => $x['impressions'] ? $x['posw'] / $x['impressions'] : 0];
            }, array_slice($a, 0, 10));
        };
        $tracked = [];
        foreach (array_slice(self::byQuery($rows), 0, PositionTracker::TRACKED) as $q) {
            $tracked[] = $q;
        }
        return ['period' => $period, 'cur' => $cur, 'prev' => $prev, 'top_queries' => $agg('query'), 'top_pages' => $agg('page'), 'tracked' => $tracked];
    }

    /** Queries with their clicks, impressions and average position (weighted by impressions), most clicks first. */
    public static function byQuery(array $rows): array
    {
        $a = [];
        foreach ($rows as $r) {
            $k = $r['query'];
            $a[$k] = $a[$k] ?? ['query' => $k, 'clicks' => 0, 'impressions' => 0, 'posw' => 0];
            $a[$k]['clicks'] += $r['clicks'];
            $a[$k]['impressions'] += $r['impressions'];
            $a[$k]['posw'] += $r['position'] * $r['impressions'];
        }
        usort($a, function ($x, $y) { return [$y['clicks'], $y['impressions']] <=> [$x['clicks'], $x['impressions']]; });
        return array_map(function ($x) {
            return ['query' => $x['query'], 'clicks' => $x['clicks'], 'impressions' => $x['impressions'], 'position' => $x['impressions'] ? round($x['posw'] / $x['impressions'], 1) : 0];
        }, $a);
    }
}
