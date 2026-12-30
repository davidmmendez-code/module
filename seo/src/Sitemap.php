<?php
namespace Seo;

/** Reads XML sitemaps and sitemap indexes (gzip supported). */
class Sitemap
{
    public function __construct(private Fetcher $fetcher) {}

    /** @return array{found:bool,urls:string[],errors:string[]} */
    public function collect(array $sitemapUrls, int $limit = 5000): array
    {
        $urls = [];
        $errors = [];
        $found = false;
        $queue = $sitemapUrls;
        $visited = 0;
        while ($queue && count($urls) < $limit && $visited < 50) {
            $sm = array_shift($queue);
            $visited++;
            $res = $this->fetcher->get($sm);
            if ($res['status'] !== 200) {
                $errors[] = "$sm → HTTP {$res['status']}";
                continue;
            }
            $body = $res['body'];
            if (str_starts_with($body, "\x1f\x8b")) {
                $body = @gzdecode($body) ?: '';
            }
            $prev = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET);
            libxml_use_internal_errors($prev);
            if ($xml === false) {
                $errors[] = "$sm → XML no válido";
                continue;
            }
            $found = true;
            $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
            $locs = $xml->xpath('//s:sitemap/s:loc') ?: $xml->xpath('//sitemap/loc') ?: [];
            foreach ($locs as $loc) {
                $queue[] = trim((string) $loc);
            }
            $locs = $xml->xpath('//s:url/s:loc') ?: $xml->xpath('//url/loc') ?: [];
            foreach ($locs as $loc) {
                if ($u = Url::normalize(trim((string) $loc))) {
                    $urls[$u] = true;
                }
            }
        }
        return ['found' => $found, 'urls' => array_slice(array_keys($urls), 0, $limit), 'errors' => $errors];
    }
}
