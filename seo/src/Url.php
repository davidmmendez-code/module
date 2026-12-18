<?php
namespace Seo;

final class Url
{
    /** Resolves a (possibly relative) href against a base URL. Returns null for non-http links. */
    public static function resolve(string $base, string $href): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
        if ($href === '' || preg_match('#^(mailto|tel|javascript|data|ftp|whatsapp|sms):#i', $href)) {
            return null;
        }
        if ($href[0] === '#') {
            return self::normalize($base);
        }
        if (preg_match('#^https?://#i', $href)) {
            return self::normalize($href);
        }
        $b = parse_url($base);
        if (!$b || empty($b['host'])) {
            return null;
        }
        $scheme = $b['scheme'] ?? 'https';
        if (str_starts_with($href, '//')) {
            return self::normalize($scheme . ':' . $href);
        }
        $origin = $scheme . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if ($href[0] === '/') {
            return self::normalize($origin . $href);
        }
        if ($href[0] === '?') {
            return self::normalize($origin . ($b['path'] ?? '/') . $href);
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
        return self::normalize($origin . $dir . $href);
    }

    /** Lowercases scheme/host, drops the fragment, resolves dot segments. */
    public static function normalize(string $url): ?string
    {
        $p = parse_url($url);
        if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }
        $path = $p['path'] ?? '/';
        $segments = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') {
                array_pop($segments);
            } elseif ($seg !== '.') {
                $segments[] = $seg;
            }
        }
        $path = implode('/', $segments);
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        $query = isset($p['query']) && $p['query'] !== '' ? '?' . $p['query'] : '';
        return strtolower($p['scheme']) . '://' . strtolower($p['host']) . $port . $path . $query;
    }

    public static function host(string $url): string
    {
        return strtolower(parse_url($url, PHP_URL_HOST) ?: '');
    }

    /** Host without a leading "www." – used to treat www and apex as the same site. */
    public static function site(string $url): string
    {
        return preg_replace('/^www\./', '', self::host($url));
    }

    public static function sameSite(string $a, string $b): bool
    {
        return self::site($a) !== '' && self::site($a) === self::site($b);
    }

    /** Accepts "example.com" or a full URL and returns a URL with scheme. */
    public static function fromInput(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $input)) {
            $input = 'https://' . $input;
        }
        return self::normalize($input);
    }
}
