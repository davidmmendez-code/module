<?php
/** Score and clicks of every audit, to see whether the shop is improving. No PrestaShop dependencies. */
class AuditHistory
{
    const MAX = 26; // about half a year of weekly audits

    public static function parse(string $json): array
    {
        $d = json_decode($json, true);
        return is_array($d) ? array_values(array_filter($d, function ($e) { return is_array($e) && isset($e['t'], $e['score']); })) : [];
    }

    /** Entry for a report: time, score, problems by priority and, if Search Console answered, clicks and impressions of the last 28 days. */
    public static function entry(array $report, int $solved = 0): array
    {
        $n = ['high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($report['findings'] ?? [] as $f) {
            if (isset($n[$f['severity']])) {
                $n[$f['severity']]++;
            }
        }
        $cur = $report['gsc']['cur'] ?? null;
        return ['t' => (int) strtotime((string) ($report['generated'] ?? 'now')), 'score' => (int) ($report['score'] ?? 0), 'high' => $n['high'], 'medium' => $n['medium'], 'low' => $n['low'],
            'clicks' => $cur ? (int) $cur['clicks'] : null, 'impr' => $cur ? (int) $cur['impressions'] : null, 'solved' => $solved];
    }

    /** Adds an entry; two audits in the same minute replace each other. */
    public static function append(array $hist, array $entry): array
    {
        if ($hist && abs($hist[count($hist) - 1]['t'] - $entry['t']) < 60) {
            array_pop($hist);
        }
        $hist[] = $entry;
        return array_slice($hist, -self::MAX);
    }

    /** Sentence comparing the last audit with the previous one. */
    public static function summary(array $hist): string
    {
        $n = count($hist);
        if ($n < 2) {
            return 'Cuando hagas otro análisis verás aquí si la tienda mejora.';
        }
        [$a, $b] = [$hist[$n - 2], $hist[$n - 1]];
        $d = $b['score'] - $a['score'];
        $out = $d > 0 ? 'La puntuación ha subido ' . $d . ' punto' . ($d === 1 ? '' : 's') . ' desde el análisis anterior.'
            : ($d < 0 ? 'La puntuación ha bajado ' . abs($d) . ' punto' . (abs($d) === 1 ? '' : 's') . ' desde el análisis anterior.' : 'La puntuación sigue igual que en el análisis anterior.');
        if (!empty($b['solved'])) {
            $out .= ' Has resuelto ' . $b['solved'] . ' problema' . ($b['solved'] === 1 ? '' : 's') . '.';
        }
        if ($a['clicks'] !== null && $b['clicks'] !== null && $a['clicks'] > 0) {
            $p = round(($b['clicks'] - $a['clicks']) / $a['clicks'] * 100);
            $out .= ' Clics en Google: ' . ($p >= 0 ? '+' : '') . $p . ' %.';
        }
        return $out;
    }
}
