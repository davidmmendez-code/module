<?php
/** Suggests where an old URL should redirect, by comparing its words with the slugs of live products and categories. */
class RedirectSuggester
{
    const MIN_SCORE = 0.5;

    private static function tokens(string $s): array
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $t = preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_filter($t, function ($x) { return !ctype_digit($x) && strlen($x) > 1; })));
    }

    /** Words of the last path segment: drops ids ("12-"), extension and numbers ("/12-singer-4423.html" => singer). */
    public static function pathTokens(string $path): array
    {
        $seg = basename($path);
        $seg = preg_replace('/\.[a-z0-9]{2,5}$/i', '', $seg);
        $seg = preg_replace('/^\d+(-\d+)?-/', '', $seg);
        return self::tokens($seg);
    }

    /**
     * @param array $candidates [['type' => product|category, 'id' => int, 'slug' => string], ...]
     * @return array|null the best candidate plus 'score', or null if nothing is close enough
     */
    public static function suggest(string $path, array $candidates): ?array
    {
        $a = self::pathTokens($path);
        if (!$a) {
            return null;
        }
        $best = null;
        $bestKey = [0, 0];
        foreach ($candidates as $c) {
            $b = self::tokens($c['slug']);
            $inter = count(array_intersect($a, $b));
            if ($inter === 0) {
                continue;
            }
            $score = $inter / count(array_unique(array_merge($a, $b)));
            $key = [$score, $inter];
            if ($score >= self::MIN_SCORE && $key > $bestKey) {
                $bestKey = $key;
                $best = $c + ['score' => round($score, 2)];
            }
        }
        return $best;
    }
}
