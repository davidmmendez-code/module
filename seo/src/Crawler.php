<?php
namespace Seo;

/**
 * Breadth-first crawler restricted to one site. Respects robots.txt, seeds from sitemaps,
 * and returns one record per page with its parsed data.
 */
class Crawler
{
    public int $maxPages = 100;
    public int $maxDepth = 6;
    public int $delayMs = 200;
    /** @var callable|null fn(int $done, int $max, string $url) */
    public $onProgress = null;

    public function __construct(private Fetcher $fetcher = new Fetcher()) {}

    public function crawl(string $startUrl): array
    {
        $startUrl = Url::normalize($startUrl) ?? throw new \InvalidArgumentException("URL no válida: $startUrl");

        // Resolve the canonical host first (http → https, apex → www…).
        $home = $this->fetcher->get($startUrl);
        $origin = $this->origin($home['final_url'] ?: $startUrl);

        $robotsRes = $this->fetcher->get($origin . '/robots.txt');
        $robotsOk = $robotsRes['status'] === 200 && !str_contains(strtolower($robotsRes['headers']['content-type'] ?? 'text/plain'), 'html');
        $robots = new RobotsTxt($robotsOk ? $robotsRes['body'] : '', $robotsOk);

        $sitemapUrls = $robots->sitemaps ?: [$origin . '/sitemap.xml'];
        $sitemap = (new Sitemap($this->fetcher))->collect($sitemapUrls, 5000);

        $queue = [[$home['final_url'] ?: $startUrl, 0, null]];
        foreach (array_slice($sitemap['urls'], 0, $this->maxPages) as $u) {
            if (Url::sameSite($u, $origin)) {
                $queue[] = [$u, 1, 'sitemap'];
            }
        }

        $seen = [];
        $pages = [];
        $inlinks = [];
        $blocked = [];
        $prefetched = [($home['final_url'] ?: $startUrl) => $home, $startUrl => $home];

        while ($queue && count($pages) < $this->maxPages) {
            [$url, $depth, $from] = array_shift($queue);
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            if (!$robots->isAllowed($url)) {
                $blocked[] = $url;
                continue;
            }
            if (!isset($prefetched[$url]) && $pages) {
                usleep($this->delayMs * 1000);
            }
            $res = $prefetched[$url] ?? $this->fetcher->get($url);
            unset($prefetched[$url]);
            if ($this->onProgress) {
                ($this->onProgress)(count($pages) + 1, $this->maxPages, $url);
            }

            $type = strtolower($res['headers']['content-type'] ?? '');
            $isHtml = $res['status'] === 200 && ($type === '' || str_contains($type, 'html'));
            $parsed = $isHtml ? PageParser::parse($res['body'], $res['final_url']) : PageParser::parse('', $url);

            $page = [
                'url' => $url,
                'final_url' => $res['final_url'],
                'status' => $res['status'],
                'error' => $res['error'],
                'redirects' => $res['redirects'],
                'time_ms' => $res['time_ms'],
                'bytes' => $res['bytes'],
                'depth' => $depth,
                'in_sitemap' => in_array($url, $sitemap['urls'], true),
                'is_html' => $isHtml,
                'x_robots' => strtolower($res['headers']['x-robots-tag'] ?? ''),
                'hsts' => isset($res['headers']['strict-transport-security']),
                'content_hash' => $isHtml ? md5(mb_strtolower($parsed['text'])) : null,
            ] + $parsed;
            $pages[$url] = $page;

            // Follow redirect targets as their own page so their status is checked too.
            if ($res['redirects'] && $res['final_url'] !== $url && Url::sameSite($res['final_url'], $origin)) {
                $queue[] = [$res['final_url'], $depth, $url];
            }
            if ($depth >= $this->maxDepth || !$isHtml) {
                continue;
            }
            $noFollowPage = str_contains($parsed['meta_robots'], 'nofollow');
            foreach ($parsed['internal_links'] as $link) {
                $inlinks[$link['url']] = ($inlinks[$link['url']] ?? 0) + 1;
                if (!$noFollowPage && !$link['nofollow'] && !isset($seen[$link['url']]) && !$this->isAsset($link['url'])) {
                    $queue[] = [$link['url'], $depth + 1, $url];
                }
            }
        }

        foreach ($pages as $u => &$p) {
            $p['inlinks'] = $inlinks[$u] ?? 0;
        }
        unset($p);

        return [
            'start_url' => $startUrl,
            'origin' => $origin,
            'site' => Url::site($origin),
            'crawled_at' => date('c'),
            'robots' => ['exists' => $robots->exists, 'blocks_all' => $robots->blocksEverything(), 'sitemaps' => $robots->sitemaps, 'blocked_urls' => $blocked],
            'sitemap' => ['found' => $sitemap['found'], 'url_count' => count($sitemap['urls']), 'errors' => $sitemap['errors']],
            'pages' => array_values($pages),
            'uncrawled_queue' => count(array_filter($queue, fn($q) => !isset($seen[$q[0]]))),
        ];
    }

    private function origin(string $url): string
    {
        $p = parse_url($url);
        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    private function isAsset(string $url): bool
    {
        return (bool) preg_match('#\.(jpe?g|png|gif|webp|avif|svg|ico|pdf|zip|rar|mp4|mp3|webm|css|js|woff2?|ttf|xml|json|docx?|xlsx?)(\?|$)#i', $url);
    }
}
