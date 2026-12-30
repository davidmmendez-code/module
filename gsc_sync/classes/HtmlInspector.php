<?php
/** Extracts the SEO-relevant facts from a rendered page. No PrestaShop dependencies. */
class HtmlInspector
{
    public static function inspect(string $html): array
    {
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $x = new DOMXPath($dom);

        $first = function (string $q, string $attr = '') use ($x): string {
            $n = $x->query($q)->item(0);
            if (!$n) {
                return '';
            }
            return trim($attr !== '' ? (string) $n->getAttribute($attr) : (string) $n->textContent);
        };

        $og = [];
        foreach ($x->query('//meta[starts-with(@property,"og:") or starts-with(@property,"product:")]') as $m) {
            $v = trim((string) $m->getAttribute('content'));
            if ($v !== '') {
                $og[strtolower($m->getAttribute('property'))] = $v;
            }
        }

        $nodes = [];
        $jsonErrors = 0;
        foreach ($x->query('//script[@type="application/ld+json"]') as $s) {
            $data = json_decode(trim($s->textContent), true);
            if (is_array($data)) {
                self::collect($data, $nodes, true);
            } else {
                $jsonErrors++;
            }
        }
        $micro = [];
        foreach ($x->query('//*[@itemtype]') as $n) {
            $micro[] = basename(parse_url($n->getAttribute('itemtype'), PHP_URL_PATH) ?: $n->getAttribute('itemtype'));
        }

        $h1 = [];
        foreach ($x->query('//h1') as $n) {
            $h1[] = trim($n->textContent);
        }
        $imgNoAlt = 0;
        $imgs = $x->query('//img');
        foreach ($imgs as $i) {
            if (trim((string) $i->getAttribute('alt')) === '') {
                $imgNoAlt++;
            }
        }

        return [
            'title' => $first('//title'),
            'description' => $first('//meta[@name="description"]', 'content'),
            'robots' => strtolower($first('//meta[@name="robots"]', 'content')),
            'canonical' => $first('//link[@rel="canonical"]', 'href'),
            'h1' => $h1,
            'og' => $og,
            'jsonld' => $nodes,
            'jsonld_errors' => $jsonErrors,
            'microdata' => array_values(array_unique($micro)),
            'images' => $imgs->length,
            'images_no_alt' => $imgNoAlt,
        ];
    }

    /** Flattens JSON-LD (lists, @graph, nested objects) into [{type, keys, data, top}]. top = not nested inside another entity. */
    private static function collect(array $data, array &$out, bool $top = false): void
    {
        $isEntity = isset($data['@type']);
        if ($isEntity) {
            foreach ((array) $data['@type'] as $t) {
                $out[] = ['type' => (string) $t, 'keys' => array_keys($data), 'data' => $data, 'top' => $top];
            }
        }
        foreach ($data as $k => $v) {
            if (is_array($v) && $k !== '@context') {
                // lists and @graph keep the level of their container; a property of an entity is nested
                self::collect($v, $out, $top && !$isEntity);
            }
        }
    }

    /** Types present, from JSON-LD and microdata. */
    public static function types(array $facts): array
    {
        $t = array_map(function ($n) { return $n['type']; }, $facts['jsonld'] ?? []);
        return array_values(array_unique(array_merge($t, $facts['microdata'] ?? [])));
    }
}
