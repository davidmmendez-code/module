<?php
require_once __DIR__ . '/SeoFinding.php';

/**
 * Blog ideas from real searches: informational queries (how to, what is, which is better…) that already show the shop in Google
 * but where it does not rank well. Each idea comes with the title to use and the related searches it should also answer.
 * Rows: query, page, clicks, impressions, position. No PrestaShop dependencies.
 */
class BlogIdeas
{
    const MIN_IMP = 10;
    const MIN_POSITION = 6.0;   // better than this: the shop already owns the search
    const MAX_IDEAS = 20;

    const STARTS = ['como', 'cómo', 'que', 'qué', 'cual', 'cuál', 'cuales', 'cuáles', 'por que', 'por qué', 'para que', 'para qué', 'cuando', 'cuándo', 'donde', 'dónde', 'cuanto', 'cuánto', 'se puede', 'puedo', 'es mejor', 'mejor', 'mejores', 'tipos de', 'diferencia', 'diferencias', 'guia', 'guía', 'tutorial', 'consejos', 'trucos'];
    const CONTAINS = [' vs ', ' versus ', 'diferencia entre', 'para qué sirve', 'para que sirve', 'qué es ', 'que es ', 'cómo ', 'como se ', 'cómo se ', 'cuál es', 'cual es', 'paso a paso', 'ideas para', 'tipos de'];
    const STOP = ['de', 'la', 'el', 'los', 'las', 'un', 'una', 'y', 'o', 'en', 'para', 'por', 'con', 'se', 'que', 'qué', 'a', 'del', 'al', 'es', 'como', 'cómo'];

    public static function isInformational(string $q): bool
    {
        $q = mb_strtolower(trim($q)) . ' ';
        foreach (self::STARTS as $s) {
            if (strpos($q, $s . ' ') === 0) {
                return true;
            }
        }
        foreach (self::CONTAINS as $c) {
            if (strpos(' ' . $q, $c) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Words that carry the meaning, without small words, sorted: two phrasings of the same search have the same key. */
    private static function tokens(string $q): array
    {
        $w = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        $w = array_values(array_unique(array_filter($w, function ($x) { return mb_strlen($x) > 2 && !in_array($x, self::STOP, true); })));
        sort($w);
        return $w;
    }

    /** Title for the article: a question when the search is one, otherwise a guide. */
    public static function title(string $q): string
    {
        $q = trim(preg_replace('/\s+/', ' ', mb_strtolower($q)));
        $up = mb_strtoupper(mb_substr($q, 0, 1)) . mb_substr($q, 1);
        if (preg_match('/^(como|cómo|que|qué|cual|cuál|cuales|cuáles|por qué|por que|para qué|para que|cuando|cuándo|donde|dónde|cuanto|cuánto)\b/u', $q)) {
            $first = mb_substr($up, 0, 1);
            $accent = ['Como' => 'Cómo', 'Que' => 'Qué', 'Cual' => 'Cuál', 'Cuales' => 'Cuáles', 'Cuando' => 'Cuándo', 'Donde' => 'Dónde', 'Cuanto' => 'Cuánto'];
            $parts = explode(' ', $up, 2);
            $parts[0] = $accent[$parts[0]] ?? $parts[0];
            return '¿' . implode(' ', $parts) . '?';
        }
        return $up . ': guía completa';
    }

    public static function find(array $rows): ?array
    {
        $by = [];
        foreach ($rows as $r) {
            $q = trim((string) $r['query']);
            $by[$q] = $by[$q] ?? ['query' => $q, 'impressions' => 0, 'clicks' => 0, 'posw' => 0, 'page' => (string) $r['page'], 'top' => 0];
            $by[$q]['impressions'] += (int) $r['impressions'];
            $by[$q]['clicks'] += (int) $r['clicks'];
            $by[$q]['posw'] += $r['position'] * $r['impressions'];
            if ($r['impressions'] > $by[$q]['top']) {
                $by[$q]['top'] = $r['impressions'];
                $by[$q]['page'] = (string) $r['page'];
            }
        }
        $all = [];
        foreach ($by as $q) {
            $q['position'] = $q['impressions'] ? $q['posw'] / $q['impressions'] : 0;
            $all[] = $q;
        }
        $cands = array_filter($all, function ($q) {
            return $q['impressions'] >= self::MIN_IMP && $q['position'] > self::MIN_POSITION && self::isInformational($q['query']);
        });
        usort($cands, function ($a, $b) { return $b['impressions'] <=> $a['impressions']; });
        $items = [];
        $seen = [];
        foreach ($cands as $c) {
            $mine = self::tokens($c['query']);
            $same = false;
            foreach ($seen as $other) { // another phrasing of an idea already listed: it goes in «responde también»
                $shared = count(array_intersect($mine, $other));
                if ($shared >= 2 && $shared / min(count($mine), count($other)) >= 0.66) {
                    $same = true;
                    break;
                }
            }
            if (!$mine || $same) {
                continue;
            }
            $seen[] = $mine;
            $related = [];
            foreach ($all as $o) {
                if ($o['query'] !== $c['query'] && count(array_intersect($mine, self::tokens($o['query']))) >= 2 && $o['impressions'] >= 3) {
                    $related[$o['query']] = $o['impressions'];
                }
            }
            arsort($related);
            $related = array_slice(array_keys($related), 0, 3);
            $path = (string) parse_url($c['page'], PHP_URL_PATH);
            $items[] = ['label' => self::title($c['query']), 'url' => $c['page'], 'page_label' => self::title($c['query']),
                'detail' => '«' . $c['query'] . '» · ' . $c['impressions'] . ' impresiones · posición ' . number_format($c['position'], 1, ',', '') . ' · hoy te muestra: ' . ($path !== '' ? $path : $c['page'])
                    . ($related ? ' · responde también: ' . implode(' · ', $related) : '')];
            if (count($items) >= self::MAX_IDEAS) {
                break;
            }
        }
        if (!$items) {
            return null;
        }
        $f = SeoFinding::make('gsc_blog_ideas', 'low', 'Ideas para el blog: lo que la gente pregunta y ya te encuentra',
            'Son preguntas y guías que Google ya relaciona con tu tienda (tienes impresiones), pero sin una página que las responda bien. Un artículo propio para cada una capta ese tráfico y acerca al cliente a la compra.',
            'Escribe un artículo por idea con el título propuesto, respondiendo la pregunta en los primeros párrafos y también las búsquedas relacionadas, con fotos propias. Termina enlazando a la categoría o producto que resuelve esa necesidad. Escríbelo con tu experiencia real: esto es lo que Google valora.',
            $items, false);
        return $f;
    }
}
