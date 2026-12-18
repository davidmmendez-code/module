<?php
namespace Seo;

/**
 * Extracts SEO-relevant data from an HTML document.
 */
class PageParser
{
    public static function parse(string $html, string $url): array
    {
        $data = [
            'title' => null, 'meta_description' => null, 'meta_robots' => '', 'canonical' => null,
            'lang' => null, 'viewport' => false, 'charset' => false,
            'h1' => [], 'h2' => [], 'h3' => [],
            'word_count' => 0, 'text' => '',
            'internal_links' => [], 'external_links' => [], 'nofollow_links' => 0,
            'images' => 0, 'images_without_alt' => 0, 'images_without_dimensions' => 0,
            'hreflang' => [], 'schema_types' => [], 'og' => [], 'twitter_card' => false,
            'scripts' => 0, 'stylesheets' => 0, 'inline_bytes' => 0, 'mixed_content' => 0, 'cms' => null,
        ];
        if (trim($html) === '') {
            return $data;
        }

        $data['cms'] = self::detectCms($html);

        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        // Force UTF-8 unless the document already declares a charset.
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new \DOMXPath($doc);

        $text = fn(?\DOMNode $n) => $n ? self::clean($n->textContent) : null;

        $title = $xp->query('//head/title|//title')->item(0);
        $data['title'] = $text($title);

        foreach ($xp->query('//meta') as $m) {
            /** @var \DOMElement $m */
            $name = strtolower($m->getAttribute('name') ?: $m->getAttribute('property'));
            $content = self::clean($m->getAttribute('content'));
            if ($m->hasAttribute('charset')) {
                $data['charset'] = true;
            }
            switch (true) {
                case $name === 'description':
                    $data['meta_description'] = $content;
                    break;
                case $name === 'robots' || $name === 'googlebot':
                    $data['meta_robots'] = trim($data['meta_robots'] . ',' . strtolower($content), ',');
                    break;
                case $name === 'viewport':
                    $data['viewport'] = true;
                    break;
                case str_starts_with($name, 'og:'):
                    $data['og'][$name] = $content;
                    break;
                case $name === 'twitter:card':
                    $data['twitter_card'] = true;
                    break;
            }
            if (strtolower($m->getAttribute('http-equiv')) === 'content-type') {
                $data['charset'] = true;
            }
        }

        $html_el = $xp->query('//html')->item(0);
        if ($html_el instanceof \DOMElement && $html_el->getAttribute('lang') !== '') {
            $data['lang'] = $html_el->getAttribute('lang');
        }

        foreach ($xp->query('//link') as $l) {
            /** @var \DOMElement $l */
            $rel = strtolower($l->getAttribute('rel'));
            $href = $l->getAttribute('href');
            if ($rel === 'canonical' && $data['canonical'] === null) {
                $data['canonical'] = Url::resolve($url, $href);
            } elseif ($rel === 'alternate' && $l->hasAttribute('hreflang')) {
                $data['hreflang'][strtolower($l->getAttribute('hreflang'))] = Url::resolve($url, $href);
            } elseif ($rel === 'stylesheet') {
                $data['stylesheets']++;
            }
        }

        foreach (['h1', 'h2', 'h3'] as $h) {
            foreach ($xp->query('//body//' . $h) as $node) {
                $t = $text($node);
                if ($t !== '') {
                    $data[$h][] = $t;
                }
            }
        }

        foreach ($xp->query('//script[@type="application/ld+json"]') as $s) {
            $json = json_decode(trim($s->textContent), true);
            if (is_array($json)) {
                foreach (self::schemaTypes($json) as $type) {
                    $data['schema_types'][$type] = true;
                }
            }
        }
        foreach ($xp->query('//*[@itemtype]') as $el) {
            $data['schema_types'][basename($el->getAttribute('itemtype'))] = true;
        }
        $data['schema_types'] = array_keys($data['schema_types']);

        $data['scripts'] = $xp->query('//script[@src]')->length;
        foreach ($xp->query('//script[not(@src)]|//style') as $s) {
            $data['inline_bytes'] += strlen($s->textContent);
        }

        $isHttps = str_starts_with($url, 'https://');
        foreach ($xp->query('//img') as $img) {
            /** @var \DOMElement $img */
            $data['images']++;
            if (!$img->hasAttribute('alt')) {
                $data['images_without_alt']++;
            }
            if (!$img->hasAttribute('width') || !$img->hasAttribute('height')) {
                $data['images_without_dimensions']++;
            }
            if ($isHttps && str_starts_with(strtolower($img->getAttribute('src')), 'http://')) {
                $data['mixed_content']++;
            }
        }

        $base = $url;
        $baseEl = $xp->query('//base[@href]')->item(0);
        if ($baseEl instanceof \DOMElement) {
            $base = Url::resolve($url, $baseEl->getAttribute('href')) ?? $url;
        }
        $internal = $external = [];
        foreach ($xp->query('//a[@href]') as $a) {
            /** @var \DOMElement $a */
            $target = Url::resolve($base, $a->getAttribute('href'));
            if ($target === null) {
                continue;
            }
            $nofollow = str_contains(strtolower($a->getAttribute('rel')), 'nofollow');
            if ($nofollow) {
                $data['nofollow_links']++;
            }
            $anchor = mb_substr($text($a) ?: self::imgAlt($a), 0, 120);
            if (Url::sameSite($target, $url)) {
                $internal[$target] ??= ['url' => $target, 'anchor' => $anchor, 'nofollow' => $nofollow];
            } else {
                $external[$target] ??= ['url' => $target, 'anchor' => $anchor, 'nofollow' => $nofollow];
            }
        }
        $data['internal_links'] = array_values($internal);
        $data['external_links'] = array_values($external);

        // Visible text: drop non-content elements and site chrome (menus, footer, cookie banners)
        // so the text reflects what the page is about.
        $chrome = '//script|//style|//noscript|//template|//svg|//iframe|//header[not(.//h1)]|//nav|//footer|//aside|//form[not(.//h1)]'
            . '|//*[@role="navigation" or @role="banner" or @role="contentinfo" or @role="dialog" or @aria-modal="true"]';
        $tokens = ['cookie', 'consent', 'gdpr', 'rgpd', 'cmp-', 'newsletter', 'modal', 'popup'];
        $chrome .= '|//*[' . implode(' or ', array_map(fn($t) => "contains(translate(@id,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz'),'$t') or contains(translate(@class,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz'),'$t')", $tokens)) . ']';
        $remove = [];
        foreach ($xp->query($chrome) as $n) {
            $remove[] = $n;
        }
        foreach ($remove as $n) {
            if ($n->nodeName !== 'body' && $n->nodeName !== 'html') {
                $n->parentNode?->removeChild($n);
            }
        }
        $body = $xp->query('//body')->item(0);
        $bodyText = $body ? self::clean($body->textContent) : '';
        $data['text'] = mb_substr($bodyText, 0, 60000);
        $data['word_count'] = $bodyText === '' ? 0 : count(preg_split('/\s+/u', $bodyText));

        return $data;
    }

    public static function detectCms(string $html): ?string
    {
        $sample = substr($html, 0, 300000);
        return match (true) {
            str_contains($sample, 'cdn.shopify.com') || str_contains($sample, 'Shopify.theme') => 'Shopify',
            (bool) preg_match('/prestashop|\/modules\/ps_|var prestashop/i', $sample) => 'PrestaShop',
            str_contains($sample, 'woocommerce') => 'WordPress + WooCommerce',
            str_contains($sample, '/wp-content/') || str_contains($sample, '/wp-includes/') => 'WordPress',
            str_contains($sample, 'Magento_') || str_contains($sample, 'data-mage-init') => 'Magento',
            (bool) preg_match('/<meta[^>]+generator[^>]+content="([^"]+)"/i', $sample, $m) => $m[1],
            default => null,
        };
    }

    private static function imgAlt(\DOMElement $a): string
    {
        foreach ($a->getElementsByTagName('img') as $img) {
            return '[img] ' . self::clean($img->getAttribute('alt'));
        }
        return '';
    }

    private static function schemaTypes(array $json): array
    {
        $types = [];
        if (isset($json['@type'])) {
            foreach ((array) $json['@type'] as $t) {
                if (is_string($t)) {
                    $types[] = $t;
                }
            }
        }
        foreach ($json as $k => $v) {
            if (is_array($v)) {
                $types = array_merge($types, self::schemaTypes($v));
            }
        }
        return array_unique($types);
    }

    public static function clean(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
