<?php
/**
 * State of each audit problem chosen by the user: resolved («ya lo he arreglado») or ignored.
 * A resolved problem stays hidden until the next audit; if that audit still finds it, it comes back marked as reopened.
 * An ignored one stays hidden until the user brings it back. No PrestaShop dependencies.
 */
class FindingState
{
    const MAX = 200;

    /** @return array code => ['s' => 'resolved'|'ignored', 't' => unix time] */
    public static function parse(string $json): array
    {
        $d = json_decode($json, true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $code => $v) {
            if (is_string($code) && is_array($v) && in_array($v['s'] ?? '', ['resolved', 'ignored'], true)) {
                $out[$code] = ['s' => $v['s'], 't' => (int) ($v['t'] ?? 0)];
            }
        }
        return $out;
    }

    /** $status: resolved, ignored or open (removes the mark). Unknown values are refused (returns the states unchanged). */
    public static function set(array $states, string $code, string $status, int $now): array
    {
        if (!preg_match('/^[a-z0-9_]{1,60}$/', $code)) {
            return $states;
        }
        if ($status === 'open') {
            unset($states[$code]);
        } elseif (in_array($status, ['resolved', 'ignored'], true)) {
            $states[$code] = ['s' => $status, 't' => $now];
        }
        return array_slice($states, -self::MAX, null, true);
    }

    /**
     * @param array $findings findings of the report
     * @param int   $reportTime when the report was generated (unix)
     * @return array open (to work on; reopened ones carry 'reopened' => true), resolved, ignored
     */
    public static function split(array $findings, array $states, int $reportTime): array
    {
        $out = ['open' => [], 'resolved' => [], 'ignored' => []];
        foreach ($findings as $f) {
            $st = $states[$f['code']] ?? null;
            if (!$st) {
                $out['open'][] = $f;
            } elseif ($st['s'] === 'ignored') {
                $out['ignored'][] = $f;
            } elseif ($reportTime > $st['t']) { // analysed again after it was marked as fixed, and it is still there
                $f['reopened'] = true;
                $out['open'][] = $f;
            } else {
                $out['resolved'][] = $f;
            }
        }
        return $out;
    }

    /** Resolved marks whose problem no longer appears in a newer report are cleaned up; returns [states, number of problems solved]. */
    public static function reconcile(array $states, array $findings, int $reportTime): array
    {
        $present = array_flip(array_column($findings, 'code'));
        $solved = 0;
        foreach ($states as $code => $st) {
            if ($st['s'] === 'resolved' && $reportTime > $st['t'] && !isset($present[$code])) {
                unset($states[$code]);
                $solved++;
            }
        }
        return [$states, $solved];
    }
}
