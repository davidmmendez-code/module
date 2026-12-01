<?php
namespace Seo;

/**
 * Compares the main site against competitors: key metrics side by side and an on-page
 * content gap (topics competitors target in titles/H1 that the main site does not cover).
 */
class Competitors
{
    /** Per-site metrics used in the comparison table. */
    public static function metrics(array $crawl, array $audit): array
    {
        $html = array_filter($crawl['pages'], fn($p) => $p['is_html'] && $p['status'] === 200 && !$p['redirects']);
        $indexable = array_filter($html, fn($p) => !Auditor::isNoindex($p));
        $n = max(1, count($html));
        $avg = fn(string $k) => $html ? round(array_sum(array_column($html, $k)) / count($html)) : 0;
        $schema = [];
        foreach ($html as $p) {
            foreach ($p['schema_types'] as $t) {
                $schema[$t] = ($schema[$t] ?? 0) + 1;
            }
        }
        arsort($schema);
        $pct = fn(callable $f) => (int) round(100 * count(array_filter($html, $f)) / $n);

        return [
            'site' => $crawl['site'],
            'health' => $audit['health'],
            'errors' => $audit['counts']['error'],
            'warnings' => $audit['counts']['warning'],
            'pages_crawled' => count($crawl['pages']),
            'pages_indexable' => count($indexable),
            'sitemap_urls' => $crawl['sitemap']['url_count'],
            'avg_words' => $avg('word_count'),
            'avg_response_ms' => $avg('time_ms'),
            'avg_internal_links' => $html ? round(array_sum(array_map(fn($p) => count($p['internal_links']), $html)) / count($html)) : 0,
            'pct_with_schema' => $pct(fn($p) => (bool) $p['schema_types']),
            'pct_with_description' => $pct(fn($p) => (bool) $p['meta_description']),
            'pct_thin' => $pct(fn($p) => $p['word_count'] < 250),
            'pct_images_alt' => ($imgs = array_sum(array_column($html, 'images'))) ? (int) round(100 * (1 - array_sum(array_column($html, 'images_without_alt')) / $imgs)) : 100,
            'schema_types' => array_slice(array_keys($schema), 0, 8),
            'https' => str_starts_with($crawl['origin'], 'https://'),
            'cms' => self::detectCms($crawl),
        ];
    }

    /**
     * @param array $main      keyword profile of the main site (Keywords::profile)
     * @param array $rivals    site => keyword profile
     */
    public static function keywordGap(array $main, array $rivals, int $limit = 60): array
    {
        $mainKeys = [];
        foreach ($main as $g => $t) {
            $mainKeys[$g] = $t;
        }
        $candidates = [];
        foreach ($rivals as $site => $profile) {
            $brand = self::brandTokens($site, $profile, $main, array_diff_key($rivals, [$site => true]));
            $rank = 0;
            foreach ($profile as $g => $t) {
                if (++$rank > 150) {
                    break;
                }
                if (array_intersect(explode(' ', $g), $brand)) {
                    continue; // the competitor's own brand name is not a topic
                }
                // Only topics the competitor actually targets (title/H1), not passing mentions.
                if ($t['in_title'] + $t['in_h1'] === 0) {
                    continue;
                }
                $c = &$candidates[$g];
                $c ??= ['term' => $g, 'sites' => [], 'score' => 0.0];
                $c['sites'][$site] = ['score' => $t['score'], 'pages' => $t['pages'], 'url' => $t['top_url']];
                $c['score'] += $t['score'];
                unset($c);
            }
        }
        $missing = $weak = $shared = [];
        foreach ($candidates as $g => $c) {
            $c['competitors'] = count($c['sites']);
            $mine = $mainKeys[$g] ?? self::containing($g, $mainKeys);
            $c['main_score'] = $mine['score'] ?? 0;
            $c['main_url'] = $mine['top_url'] ?? null;
            $c['main_targeted'] = $mine && ($mine['in_title'] + $mine['in_h1']) > 0;
            $best = max(array_column($c['sites'], 'score'));
            if (!$mine) {
                $missing[] = $c;
            } elseif (!$c['main_targeted'] || $mine['score'] < $best * 0.35) {
                $weak[] = $c;
            } else {
                $shared[] = $c;
            }
        }
        $sort = fn(array &$list) => usort($list, fn($a, $b) => [$b['competitors'], $b['score']] <=> [$a['competitors'], $a['score']]);
        $sort($missing);
        $sort($weak);
        $sort($shared);

        // Strengths: what the main site targets that no competitor covers.
        $rivalTerms = [];
        foreach ($rivals as $profile) {
            $rivalTerms += $profile;
        }
        $unique = [];
        foreach ($main as $g => $t) {
            if (($t['in_title'] + $t['in_h1']) > 0 && !isset($rivalTerms[$g])) {
                $unique[] = $t;
            }
        }

        return [
            'missing' => array_slice($missing, 0, $limit),
            'weak' => array_slice($weak, 0, $limit),
            'shared' => array_slice($shared, 0, $limit),
            'unique' => array_slice($unique, 0, $limit),
        ];
    }

    /** Best main-site term whose phrase contains $g ("coser" ⊂ "maquina de coser"). */
    private static function containing(string $g, array $mainKeys): ?array
    {
        $best = null;
        foreach ($mainKeys as $k => $t) {
            if (str_contains(" $k ", " $g ") && (!$best || $t['score'] > $best['score'])) {
                $best = $t;
            }
        }
        return $best;
    }

    /**
     * Words of a competitor's domain that only that competitor uses (its brand),
     * e.g. "dioni" for maquinasdecoserdioni.com. Shared words like "coser" are kept.
     */
    private static function brandTokens(string $site, array $profile, array $main, array $others): array
    {
        $label = preg_replace('/[^a-z0-9]/', '', explode('.', preg_replace('/^www\./', '', $site))[0]);
        $elsewhere = [];
        foreach (array_merge([$main], array_values($others)) as $p) {
            foreach (array_keys($p) as $k) {
                foreach (explode(' ', $k) as $w) {
                    $elsewhere[$w] = true;
                }
            }
        }
        $brand = [];
        foreach (array_keys($profile) as $k) {
            foreach (explode(' ', $k) as $w) {
                if (mb_strlen($w) >= 4 && str_contains($label, $w) && !isset($elsewhere[$w])) {
                    $brand[$w] = true;
                }
            }
        }
        return array_keys($brand);
    }

    private static function detectCms(array $crawl): string
    {
        foreach ($crawl['pages'] as $p) {
            if (!empty($p['cms'])) {
                return $p['cms'];
            }
        }
        return '—';
    }
}
