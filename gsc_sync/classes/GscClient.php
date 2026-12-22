<?php
require_once __DIR__ . '/GscAuth.php';

/**
 * Talks to Search Console (sitemaps.submit) and the list of properties.
 * The transport is injectable: fn(string $method, string $url, array $headers, string $body): array{0:int,1:string}
 */
class GscClient
{
    const SC_SCOPE = 'https://www.googleapis.com/auth/webmasters';

    private $key;
    private $transport;
    private $tokens = [];

    public function __construct(array $serviceAccountKey, ?callable $transport = null)
    {
        $this->key = $serviceAccountKey;
        $this->transport = $transport ?: [self::class, 'curlTransport'];
    }

    /** Resubmits the sitemap so Google re-reads it. $siteUrl: "https://x.com/" or "sc-domain:x.com". */
    public function submitSitemap(string $siteUrl, string $sitemapUrl): void
    {
        $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($siteUrl)
            . '/sitemaps/' . rawurlencode($sitemapUrl);
        $this->call('PUT', $url, self::SC_SCOPE, '');
    }

    /** Search Analytics query. Returns the rows (empty when Google has no data for the period). */
    public function searchAnalytics(string $siteUrl, array $body): array
    {
        $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($siteUrl) . '/searchAnalytics/query';
        $json = $this->call('POST', $url, self::SC_SCOPE, json_encode($body));
        return $json['rows'] ?? [];
    }

    /** Index status of one URL according to Google (URL Inspection API), reduced to what the audit uses. */
    public function inspectUrl(string $siteUrl, string $url): array
    {
        $json = $this->call('POST', 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', self::SC_SCOPE,
            json_encode(['inspectionUrl' => $url, 'siteUrl' => $siteUrl, 'languageCode' => 'es']));
        $r = $json['inspectionResult']['indexStatusResult'] ?? [];
        return [
            'verdict' => (string) ($r['verdict'] ?? ''), 'coverage' => (string) ($r['coverageState'] ?? ''),
            'robots' => (string) ($r['robotsTxtState'] ?? ''), 'indexing' => (string) ($r['indexingState'] ?? ''),
            'last_crawl' => (string) ($r['lastCrawlTime'] ?? ''), 'google_canonical' => (string) ($r['googleCanonical'] ?? ''),
            'user_canonical' => (string) ($r['userCanonical'] ?? ''),
        ];
    }

    /** Properties the service account can see, as [siteUrl => permissionLevel]. Used to test the connection. */
    public function listSites(): array
    {
        $json = $this->call('GET', 'https://www.googleapis.com/webmasters/v3/sites', self::SC_SCOPE, '');
        $out = [];
        foreach ($json['siteEntry'] ?? [] as $e) {
            $out[$e['siteUrl']] = $e['permissionLevel'] ?? '';
        }
        return $out;
    }

    private function token(string $scope): string
    {
        if (isset($this->tokens[$scope])) {
            return $this->tokens[$scope];
        }
        $body = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => GscAuth::assertion($this->key, $scope, time()),
        ]);
        [$code, $resp] = ($this->transport)('POST', GscAuth::TOKEN_URL,
            ['Content-Type: application/x-www-form-urlencoded'], $body);
        $json = json_decode($resp, true);
        if ($code !== 200 || empty($json['access_token'])) {
            throw new RuntimeException('OAuth failed (' . $code . '): ' . self::errorText($resp));
        }
        return $this->tokens[$scope] = $json['access_token'];
    }

    private function call(string $method, string $url, string $scope, string $body): array
    {
        $headers = ['Authorization: Bearer ' . $this->token($scope)];
        if ($body !== '') {
            $headers[] = 'Content-Type: application/json';
        } else {
            $headers[] = 'Content-Length: 0';
        }
        [$code, $resp] = ($this->transport)($method, $url, $headers, $body);
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('Google API ' . $code . ': ' . self::errorText($resp));
        }
        return json_decode($resp, true) ?: [];
    }

    public static function errorText(string $resp): string
    {
        $j = json_decode($resp, true);
        $msg = $j['error']['message'] ?? ($j['error_description'] ?? ($j['error'] ?? $resp));
        return mb_substr(is_string($msg) ? $msg : json_encode($msg), 0, 200);
    }

    public static function curlTransport(string $method, string $url, array $headers, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($resp === false) {
            throw new RuntimeException('Network error: ' . $err);
        }
        return [$code, (string) $resp];
    }
}
