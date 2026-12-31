<?php
/** Path handling, noise filtering, redirect validation and the audit finding for 404 URLs. No PrestaShop dependencies. */
class Rules404
{
    const MIN_HITS = 3;       // a 404 seen fewer times is probably a typo
    const MAX_PATH = 500;
    const CODES = [301, 302, 410];

    /** Lowercased path without query, duplicate slashes or trailing slash. Null if unusable. */
    public static function normalizePath(string $uri): ?string
    {
        // "//a/b" would be read by parse_url as host "a": collapse leading slashes first.
        $path = parse_url(preg_replace('#^/{2,}#', '/', $uri), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }
        $path = rawurldecode($path);
        if (preg_match('/[\x00-\x1f\x7f]/', $path)) { // checked after decoding, so %0A is caught too
            return null;
        }
        $path = strtolower(preg_replace('#/{2,}#', '/', $path));
        $path = rtrim($path, '/');
        $path = $path === '' ? '/' : $path;
        return strlen($path) > self::MAX_PATH ? null : $path;
    }

    /** Bot probes, admin, data files and static files: nobody to win back, not worth logging or reporting. */
    public static function isNoise(string $path): bool
    {
        return (bool) preg_match('#(^|/)(wp-|xmlrpc|\.env|\.git|phpmyadmin|cgi-bin|vendor/|administrator|\.well-known|favicon|apple-touch-icon|graphql|api(/|$)|rest/|actuator|swagger|backup|admin(/|$))#', $path)
            || (bool) preg_match('#\.(php\d?|asp|aspx|jsp|cgi|sql|bak|zip|tar|gz|ini|log|jpe?g|png|gif|webp|svg|ico|css|js|map|woff2?|ttf|eot|json|ya?ml|toml|txt|xml|csv|md|lock|pdf)$#', $path)
            || (bool) preg_match('#^/[a-z]?[0-9a-f]{24,}$#', $path)                    // hashes and tokens
            || strpbrk($path, "<>\"'`{}|^\\") !== false || strpos($path, '..') !== false  // garbage characters, traversal attempts
            || (bool) preg_match('#^/(search|buscar|s)$#', $path);                    // internal search without a query
    }

    /** A safe redirect target: a path on this shop or an http(s) URL on the same host. Returns it trimmed, or null. */
    public static function validateTarget(string $target, string $shopHost): ?string
    {
        $target = trim($target);
        if ($target === '' || preg_match('/[\x00-\x20\\\\]/', $target)) {
            return null;
        }
        if ($target[0] === '/' && substr($target, 0, 2) !== '//') {
            return $target;
        }
        $p = parse_url($target);
        $strip = function ($h) { return preg_replace('/^www\./', '', strtolower((string) $h)); };
        if ($p && in_array($p['scheme'] ?? '', ['http', 'https'], true) && isset($p['host']) && $strip($p['host']) === $strip($shopHost)) {
            return $target;
        }
        return null;
    }

    /** True if the referer comes from another site. */
    public static function isExternalReferer(string $referer, string $shopHost): bool
    {
        $h = parse_url($referer, PHP_URL_HOST);
        return is_string($h) && preg_replace('/^www\./', '', strtolower($h)) !== preg_replace('/^www\./', '', strtolower($shopHost));
    }

    /** @param array $rows pending 404s: path, hits, referer, external_ref */
    public static function finding(array $rows, string $baseUrl): ?array
    {
        $rows = array_values(array_filter($rows, function ($r) { return (int) $r['hits'] >= self::MIN_HITS && !self::isNoise((string) $r['path']); }));
        if (!$rows) {
            return null;
        }
        $external = count(array_filter($rows, function ($r) { return !empty($r['external_ref']); }));
        $items = array_map(function ($r) use ($baseUrl) {
            $label = $r['path'] . ' · ' . (int) $r['hits'] . ' visitas';
            if (!empty($r['external_ref']) && $r['referer'] !== '') {
                $label .= ' · enlace desde ' . (parse_url($r['referer'], PHP_URL_HOST) ?: $r['referer']);
            }
            return ['label' => $label, 'url' => rtrim($baseUrl, '/') . $r['path'], 'r404' => (int) ($r['id_404'] ?? 0)];
        }, $rows);
        $f = SeoFinding::make('404_pending', $external ? 'high' : 'medium', 'Páginas que dan error 404 y reciben visitas',
            'Cada visita a una página inexistente es un cliente que se va, y si otra web enlaza a esa URL pierdes el posicionamiento que ese enlace te daba.'
            . ($external ? ' ' . $external . ' de ellas tienen enlaces desde otras webs.' : ''),
            'En «Monitor de 404» redirige cada una (301) a la página equivalente. Si el producto ya no existe y no hay sustituto, márcala como eliminada (410).',
            $items, false);
        $f['count'] = count($rows);
        return $f;
    }
}
