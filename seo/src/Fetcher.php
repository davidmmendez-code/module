<?php
namespace Seo;

/**
 * HTTP client built on cURL. Follows redirects and records the chain, status, timing and size.
 *
 * Because the tool can be pointed at any URL, every request (and every redirect hop) is checked
 * so it cannot reach private or internal addresses (SSRF): only ports 80/443 and public IPs.
 * Set SEO_ALLOW_PRIVATE=1 to disable the check (local development and tests).
 */
class Fetcher
{
    public string $userAgent = 'SeoAnalyzerBot/0.1 (+site audit)';
    public int $timeout = 15;
    public int $maxBytes = 5_000_000;
    public bool $allowPrivate;

    public function __construct()
    {
        $this->allowPrivate = Config::get('SEO_ALLOW_PRIVATE') === '1';
    }

    /** @return array{url:string,final_url:string,status:int,headers:array<string,string>,body:string,time_ms:int,bytes:int,redirects:array<int,string>,error:?string} */
    public function get(string $url): array
    {
        $redirects = [];
        $current = $url;
        for ($hop = 0; $hop <= 5; $hop++) {
            $res = $this->request($current);
            if ($res['status'] >= 300 && $res['status'] < 400 && isset($res['headers']['location'])) {
                $redirects[] = $current;
                $current = Url::resolve($current, $res['headers']['location']) ?? $current;
                continue;
            }
            $res['url'] = $url;
            $res['final_url'] = $current;
            $res['redirects'] = $redirects;
            return $res;
        }
        $res['url'] = $url;
        $res['final_url'] = $current;
        $res['redirects'] = $redirects;
        $res['error'] = 'Too many redirects';
        return $res;
    }

    public static function isPublicIp(string $ip): bool
    {
        $ip = strtolower($ip);
        if (str_starts_with($ip, '::ffff:') && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7); // IPv4-mapped IPv6 address
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255')) {
                return false; // carrier-grade NAT, often reaches internal networks
            }
        } elseif (preg_match('/^(fc|fd|fe[89ab])/', $ip)) {
            return false; // unique-local and link-local IPv6
        }
        return true;
    }

    /**
     * @return array{error:?string,resolve:string[]} error text when the URL must not be fetched;
     *         resolve = cURL "host:port:ip" pin so the IP we checked is the one we connect to.
     */
    private function guard(string $url): array
    {
        if ($this->allowPrivate) {
            return ['error' => null, 'resolve' => []];
        }
        $p = parse_url($url);
        $host = trim($p['host'] ?? '', '[]');
        $port = $p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80);
        if ($host === '' || !in_array($port, [80, 443], true)) {
            return ['error' => 'Dirección no permitida (solo puertos 80 y 443)', 'resolve' => []];
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if (!$ips) {
            // Behind an egress proxy the proxy resolves names itself and enforces its own rules.
            return self::proxyConfigured()
                ? ['error' => null, 'resolve' => []]
                : ['error' => 'No se pudo resolver el dominio', 'resolve' => []];
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return ['error' => 'Dirección no permitida (red interna)', 'resolve' => []];
            }
        }
        $pin = self::proxyConfigured() || filter_var($host, FILTER_VALIDATE_IP) ? [] : ["$host:$port:" . $ips[0]];
        return ['error' => null, 'resolve' => $pin];
    }

    /** @return string[] */
    private static function resolve(string $host): array
    {
        $ips = @gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        return $ips;
    }

    private static function proxyConfigured(): bool
    {
        foreach (['HTTPS_PROXY', 'https_proxy', 'HTTP_PROXY', 'http_proxy', 'ALL_PROXY', 'all_proxy'] as $v) {
            if (getenv($v)) {
                return true;
            }
        }
        return false;
    }

    private function request(string $url): array
    {
        $guard = $this->guard($url);
        if ($guard['error']) {
            return ['status' => 0, 'headers' => [], 'body' => '', 'time_ms' => 0, 'bytes' => 0, 'error' => $guard['error']];
        }
        $headers = [];
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_ENCODING => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: es,en;q=0.8'],
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($body) > $this->maxBytes ? 0 : strlen($chunk);
            },
        ]);
        if ($guard['resolve']) {
            curl_setopt($ch, CURLOPT_RESOLVE, $guard['resolve']);
        }
        $start = microtime(true);
        $ok = curl_exec($ch);
        $time = (int) round((microtime(true) - $start) * 1000);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $ok === false && strlen($body) <= $this->maxBytes ? curl_error($ch) : null;
        curl_close($ch);

        return [
            'status' => $status,
            'headers' => $headers,
            'body' => $body,
            'time_ms' => $time,
            'bytes' => strlen($body),
            'error' => $error ?: null,
        ];
    }
}
