<?php
/**
 * PageSpeed Insights API v5. Transport is injectable: fn(string $method, string $url, array $headers, string $body): array{0:int,1:string}.
 * No PrestaShop dependencies.
 */
class PsiClient
{
    const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    private $key;
    private $transport;

    public function __construct(string $apiKey = '', ?callable $transport = null)
    {
        $this->key = $apiKey;
        $this->transport = $transport ?: [self::class, 'curlTransport'];
    }

    /** Measures one URL. Throws a RuntimeException with a readable message on failure. */
    public function run(string $url, string $strategy = 'mobile'): array
    {
        $q = http_build_query(['url' => $url, 'strategy' => $strategy, 'category' => 'performance', 'locale' => 'es'])
            . ($this->key !== '' ? '&key=' . rawurlencode($this->key) : '');
        [$code, $body] = ($this->transport)('GET', self::ENDPOINT . '?' . $q, [], '');
        $json = json_decode($body, true);
        if ($code !== 200 || !is_array($json)) {
            throw new RuntimeException(self::explain($code, (string) $body));
        }
        return self::parse($json);
    }

    public static function explain(int $code, string $body): string
    {
        $j = json_decode($body, true);
        $msg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        if ($code === 429 || stripos($msg, 'quota') !== false) {
            return 'Google ha limitado las peticiones de PageSpeed. Añade una clave de API gratuita o espera unos minutos.';
        }
        if (stripos($msg, 'FAILED_DOCUMENT_REQUEST') !== false || stripos($msg, 'Lighthouse returned error') !== false) {
            return 'Google no pudo abrir la página (¿la tienda es pública y responde?). ' . mb_substr($msg, 0, 120);
        }
        return 'PageSpeed ' . $code . ': ' . mb_substr($msg !== '' ? $msg : $body, 0, 160);
    }

    /**
     * Reduces the API response to what the audit needs.
     * For each Core Web Vital it prefers real-user data (page, then whole site) and falls back to the lab test.
     */
    public static function parse(array $j): array
    {
        $audits = $j['lighthouseResult']['audits'] ?? [];
        $lab = function (string $id) use ($audits) {
            return isset($audits[$id]['numericValue']) ? (float) $audits[$id]['numericValue'] : null;
        };
        $field = function (string $metric) use ($j) {
            foreach (['loadingExperience' => 'page', 'originLoadingExperience' => 'site'] as $k => $src) {
                $m = $j[$k]['metrics'][$metric]['percentile'] ?? null;
                if ($m !== null) {
                    return [(float) $m, $src];
                }
            }
            return null;
        };

        $out = ['score' => null, 'fcp' => $lab('first-contentful-paint')];
        if (isset($j['lighthouseResult']['categories']['performance']['score'])) {
            $out['score'] = (int) round($j['lighthouseResult']['categories']['performance']['score'] * 100);
        }

        $f = $field('LARGEST_CONTENTFUL_PAINT_MS');
        $out['lcp'] = $f ? ['value' => $f[0], 'source' => $f[1]] : (($v = $lab('largest-contentful-paint')) !== null ? ['value' => $v, 'source' => 'lab'] : null);

        $f = $field('CUMULATIVE_LAYOUT_SHIFT_SCORE'); // the API reports it multiplied by 100
        $out['cls'] = $f ? ['value' => $f[0] / 100, 'source' => $f[1]] : (($v = $lab('cumulative-layout-shift')) !== null ? ['value' => $v, 'source' => 'lab'] : null);

        $f = $field('INTERACTION_TO_NEXT_PAINT');
        $out['inp'] = $f ? ['value' => $f[0], 'source' => $f[1], 'metric' => 'INP']
            : (($v = $lab('total-blocking-time')) !== null ? ['value' => $v, 'source' => 'lab', 'metric' => 'TBT'] : null);

        // Savings the test estimates: classic "opportunity" audits and the newer "insight" audits.
        $opps = [];
        foreach ($audits as $id => $a) {
            if (isset($a['score']) && $a['score'] !== null && $a['score'] >= 0.9) {
                continue;
            }
            $ms = (float) ($a['details']['overallSavingsMs'] ?? 0);
            if (!$ms && !empty($a['metricSavings']) && is_array($a['metricSavings'])) {
                $ms = (float) max(array_map('floatval', $a['metricSavings']));
            }
            if ($ms >= 300) {
                $opps[] = ['id' => (string) $id, 'title' => (string) ($a['title'] ?? $id), 'savings_ms' => (int) round($ms)];
            }
        }
        usort($opps, function ($a, $b) { return $b['savings_ms'] <=> $a['savings_ms']; });
        $out['opportunities'] = array_slice($opps, 0, 5);
        return $out;
    }

    public static function curlTransport(string $method, string $url, array $headers, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 100, CURLOPT_CONNECTTIMEOUT => 8]); // a Lighthouse run takes 10-60 s
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($resp === false) {
            throw new RuntimeException('Network error: ' . $err);
        }
        return [$code, (string) $resp];
    }
}
