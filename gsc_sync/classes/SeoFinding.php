<?php
/** One audit result: what is wrong, why it matters, how to fix it, and which pages are affected. */
class SeoFinding
{
    const WEIGHT = ['high' => 12, 'medium' => 5, 'low' => 1];
    const MAX_ITEMS = 200; // items kept per finding in the saved report (the real number is in 'count')

    public static function make(string $code, string $severity, string $title, string $why, string $fix, array $items, bool $auto): array
    {
        return [
            'code' => $code, 'severity' => $severity, 'title' => $title, 'why' => $why, 'fix' => $fix,
            'count' => count($items), 'items' => array_slice(array_values($items), 0, self::MAX_ITEMS),
            'auto' => $auto, // true when the module fixes it by itself
        ];
    }

    /** 100 minus 12 per high, 5 per medium and 1 per low finding (each kind of problem counts once). */
    public static function score(array $findings): int
    {
        $s = 100;
        foreach ($findings as $f) {
            $s -= self::WEIGHT[$f['severity']] ?? 0;
        }
        return max(0, $s);
    }

    /** Most severe first, then the ones that affect more pages. */
    public static function sort(array $findings): array
    {
        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($findings, function ($a, $b) use ($rank) {
            return [$rank[$a['severity']], -$a['count']] <=> [$rank[$b['severity']], -$b['count']];
        });
        return $findings;
    }
}
