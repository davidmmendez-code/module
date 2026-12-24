<?php
/** Builds sitemap XML with a reliable lastmod. No PrestaShop dependencies. */
class SitemapBuilder
{
    const MAX_URLS = 50000; // sitemap protocol limit

    /** @param array<int,array{loc:string,lastmod?:?string}> $entries lastmod: "Y-m-d H:i:s" or null */
    public static function build(array $entries): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $seen = [];
        $n = 0;
        foreach ($entries as $e) {
            $loc = (string) ($e['loc'] ?? '');
            if (!preg_match('#^https?://#i', $loc) || isset($seen[$loc])) {
                continue;
            }
            $seen[$loc] = true;
            $xml .= '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            $mod = self::lastmod($e['lastmod'] ?? null);
            if ($mod !== '') {
                $xml .= '<lastmod>' . $mod . '</lastmod>';
            }
            $xml .= "</url>\n";
            if (++$n >= self::MAX_URLS) {
                break;
            }
        }
        return $xml . '</urlset>' . "\n";
    }

    /** Empty when the date is missing or invalid, so Google never sees a fake date. */
    public static function lastmod(?string $date): string
    {
        if ($date === null || $date === '' || strpos($date, '0000') === 0) {
            return '';
        }
        $ts = strtotime($date);
        return $ts === false || $ts > time() + 86400 ? '' : date('c', $ts);
    }
}
