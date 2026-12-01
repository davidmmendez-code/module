<?php
namespace Seo;

/**
 * HTTP client built on cURL. Follows redirects and records the chain, status, timing and size.
 */
class Fetcher
{
    public string $userAgent = 'SeoAnalyzerBot/0.1 (+site audit)';
    public int $timeout = 15;
    public int $maxBytes = 5_000_000;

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

    private function request(string $url): array
    {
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
