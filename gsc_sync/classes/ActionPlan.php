<?php
/** Turns the findings into a short ordered to-do list: what to do first, how long it takes and what it can bring. No PrestaShop dependencies. */
class ActionPlan
{
    /** Where in the panel each kind of finding is solved. */
    public static function tab(string $code): string
    {
        foreach (['sd_' => 'schema', 'gsc_' => 'gsc', 'idx_' => 'gsc', 'psi_' => 'speed', 'page_404' => '404', 'not_found' => '404'] as $prefix => $tab) {
            if (strpos($code, $prefix) === 0) {
                return $tab;
            }
        }
        return 'audit';
    }

    /** rapido: a text the module drafts; medio: some work in the back office; tecnico: needs a developer or the hosting. */
    public static function effort(string $code): string
    {
        if (FixAdvisor::editable($code) || in_array($code, ['product_no_images', 'struct_orphan_products', 'struct_empty_categories'], true) || strpos($code, 'page_404') === 0) {
            return 'rapido';
        }
        foreach (['psi_', 'idx_', 'robots_', 'filters_', 'noindex', 'page_unreachable', 'canonical_'] as $p) {
            if (strpos($code, $p) === 0) {
                return 'tecnico';
            }
        }
        return 'medio';
    }

    /** @return array tasks, best first: code, title, severity, count, gain (clicks in the period, estimate) or null, effort, tab, score */
    public static function build(array $findings, int $limit = 5): array
    {
        $tasks = [];
        foreach ($findings as $f) {
            if (!empty($f['auto'])) {
                continue; // the module already fixes these by itself
            }
            $gain = isset($f['gain']) ? (int) $f['gain'] : null;
            $count = (int) ($f['count'] ?? 0);
            $effort = self::effort($f['code']);
            $score = (SeoFinding::WEIGHT[$f['severity']] ?? 0) * 10 + min($count, 50) + min((int) $gain, 500) / 5
                + ['rapido' => 15, 'medio' => 5, 'tecnico' => 0][$effort]; // quick wins first when impact is similar
            $tasks[] = ['code' => $f['code'], 'title' => $f['title'], 'severity' => $f['severity'], 'count' => $count, 'gain' => $gain,
                'effort' => $effort, 'tab' => self::tab($f['code']), 'score' => round($score, 1)];
        }
        usort($tasks, function ($a, $b) { return $b['score'] <=> $a['score']; });
        return array_slice($tasks, 0, $limit);
    }
}
