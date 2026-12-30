<?php
/** Weekly snapshots of the position of the queries that bring most clicks, to see who is climbing or falling. No PrestaShop dependencies. */
class PositionTracker
{
    const TRACKED = 25;
    const KEEP = 10;

    public static function parse(string $json): array
    {
        $d = json_decode($json, true);
        return is_array($d) ? array_values(array_filter($d, function ($e) { return is_array($e) && isset($e['t'], $e['q']) && is_array($e['q']); })) : [];
    }

    /** @param array $tracked list of [query, clicks, impressions, position] */
    public static function append(array $snaps, array $tracked, int $t): array
    {
        $q = [];
        foreach (array_slice($tracked, 0, self::TRACKED) as $r) {
            if ($r['position'] > 0) {
                $q[mb_substr((string) $r['query'], 0, 80)] = [round((float) $r['position'], 1), (int) $r['clicks']];
            }
        }
        if (!$q) {
            return $snaps;
        }
        if ($snaps && abs($snaps[count($snaps) - 1]['t'] - $t) < 3600) {
            array_pop($snaps);
        }
        $snaps[] = ['t' => $t, 'q' => $q];
        return array_slice($snaps, -self::KEEP);
    }

    /**
     * Latest snapshot compared with the previous one.
     * @return array [['query','pos','prev','change'(positive = climbed),'clicks','state'(up|down|same|new)]] biggest movers first among those with clicks
     */
    public static function compare(array $snaps): array
    {
        $n = count($snaps);
        if (!$n) {
            return [];
        }
        $cur = $snaps[$n - 1]['q'];
        $prev = $n > 1 ? $snaps[$n - 2]['q'] : [];
        $out = [];
        foreach ($cur as $query => [$pos, $clicks]) {
            $p = $prev[$query][0] ?? null;
            $change = $p === null ? 0.0 : round($p - $pos, 1);
            $out[] = ['query' => (string) $query, 'pos' => $pos, 'prev' => $p, 'change' => $change, 'clicks' => $clicks,
                'state' => $p === null ? 'new' : ($change >= 1 ? 'up' : ($change <= -1 ? 'down' : 'same'))];
        }
        usort($out, function ($a, $b) { return [$b['clicks'], abs($b['change'])] <=> [$a['clicks'], abs($a['change'])]; });
        return $out;
    }
}
