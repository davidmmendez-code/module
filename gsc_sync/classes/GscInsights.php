<?php
require_once __DIR__ . '/GscClient.php';
require_once __DIR__ . '/GscRules.php';

/** Downloads 28 days of Search Console data (and the 28 before) and turns it into findings. */
class GscInsights
{
    const ROW_LIMIT = 5000;

    private $client;
    private $site;
    private $now;

    public function __construct(GscClient $client, string $siteUrl, ?int $now = null)
    {
        $this->client = $client;
        $this->site = $siteUrl;
        $this->now = $now ?: time();
    }

    /** @param array $catalogRows rows from the audit (type, id, name, meta_title, url) */
    public function analyze(array $catalogRows): array
    {
        $end = gmdate('Y-m-d', $this->now - 3 * 86400); // Search Console data lags about 2-3 days
        $start = gmdate('Y-m-d', strtotime($end . ' -27 days'));
        $pEnd = gmdate('Y-m-d', strtotime($start . ' -1 day'));
        $pStart = gmdate('Y-m-d', strtotime($pEnd . ' -27 days'));

        $raw = $this->client->searchAnalytics($this->site, ['startDate' => $start, 'endDate' => $end,
            'dimensions' => ['query', 'page'], 'rowLimit' => self::ROW_LIMIT]);
        $rows = array_map(function ($r) {
            return ['query' => (string) $r['keys'][0], 'page' => (string) $r['keys'][1], 'clicks' => (int) $r['clicks'],
                'impressions' => (int) $r['impressions'], 'ctr' => (float) $r['ctr'], 'position' => (float) $r['position']];
        }, $raw);
        $cur = $this->totals($start, $end);
        $prev = $this->totals($pStart, $pEnd);

        $catalog = [];
        foreach ($catalogRows as $c) {
            $catalog[GscRules::normalizeUrl($c['url'])] = ['label' => '#' . $c['id'] . ' ' . $c['name'], 'url' => $c['url'], 'type' => $c['type'], 'id' => (int) $c['id'],
                'text' => trim(($c['meta_title'] !== '' ? $c['meta_title'] : '') . ' ' . $c['name'])];
        }
        $summary = GscRules::summary($rows, $cur, $prev, "$start – $end");
        $summary['truncated'] = count($rows) >= self::ROW_LIMIT;
        return ['findings' => GscRules::analyze($rows, $catalog, $cur, $prev), 'summary' => $summary];
    }

    private function totals(string $start, string $end): array
    {
        $r = $this->client->searchAnalytics($this->site, ['startDate' => $start, 'endDate' => $end])[0] ?? null;
        return $r ? ['clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'],
            'ctr' => (float) $r['ctr'], 'position' => (float) $r['position']] : ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0];
    }
}
