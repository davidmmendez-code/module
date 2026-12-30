<?php
/** JSON-LD and Open Graph builders. Only real data goes in: no ratings or reviews are invented. */
class StructuredData
{
    const CONTEXT = 'https://schema.org';

    public static function script(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return '<script type="application/ld+json" data-seorganic="1">' . str_replace('</', '<\/', $json) . '</script>';
    }

    /** $d: name, url, image?, description?, sku?, ean13?, brand?, price, currency, in_stock */
    public static function product(array $d): array
    {
        $p = ['@context' => self::CONTEXT, '@type' => 'Product', 'name' => $d['name'], 'url' => $d['url']];
        foreach (['image', 'description', 'sku'] as $k) {
            if (!empty($d[$k])) {
                $p[$k] = $d[$k];
            }
        }
        if (!empty($d['ean13']) && preg_match('/^\d{13}$/', $d['ean13'])) {
            $p['gtin13'] = $d['ean13'];
        }
        if (!empty($d['brand'])) {
            $p['brand'] = ['@type' => 'Brand', 'name' => $d['brand']];
        }
        $p['offers'] = [
            '@type' => 'Offer', 'url' => $d['url'],
            'price' => number_format((float) $d['price'], 2, '.', ''), 'priceCurrency' => $d['currency'],
            'availability' => 'https://schema.org/' . (!empty($d['in_stock']) ? 'InStock' : 'OutOfStock'),
        ];
        return $p;
    }

    /** $items: [[name, url], ...] from the home page down to the current page. */
    public static function breadcrumb(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $i => $it) {
            $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $it[0], 'item' => $it[1]];
        }
        return ['@context' => self::CONTEXT, '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }

    /** $extra: sameas (list of profile URLs), phone, email. Only what the shop owner entered goes in. */
    public static function organization(string $name, string $url, ?string $logo, array $extra = []): array
    {
        $o = ['@context' => self::CONTEXT, '@type' => 'Organization', 'name' => $name, 'url' => $url];
        if ($logo) {
            $o['logo'] = $logo;
        }
        $same = array_values(array_filter((array) ($extra['sameas'] ?? []), function ($u) { return preg_match('~^https?://~i', (string) $u); }));
        if ($same) {
            $o['sameAs'] = $same;
        }
        $phone = trim((string) ($extra['phone'] ?? ''));
        $email = trim((string) ($extra['email'] ?? ''));
        if ($phone !== '' || $email !== '') {
            $c = ['@type' => 'ContactPoint', 'contactType' => 'customer service'];
            if ($phone !== '') {
                $c['telephone'] = $phone;
            }
            if ($email !== '') {
                $c['email'] = $email;
            }
            $o['contactPoint'] = $c;
        }
        return $o;
    }

    public static function website(string $name, string $url): array
    {
        return ['@context' => self::CONTEXT, '@type' => 'WebSite', 'name' => $name, 'url' => $url];
    }

    /** $s: name, url, street, city, postcode, country (ISO), phone?, lat?, lng?, hours? (see StoreHours) */
    public static function localBusiness(array $s): array
    {
        $b = ['@context' => self::CONTEXT, '@type' => 'Store', 'name' => $s['name'], 'url' => $s['url'],
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => $s['street'], 'addressLocality' => $s['city'],
                'postalCode' => $s['postcode'], 'addressCountry' => $s['country']]];
        if (!empty($s['phone'])) {
            $b['telephone'] = $s['phone'];
        }
        if (!empty($s['lat']) && !empty($s['lng'])) {
            $b['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float) $s['lat'], 'longitude' => (float) $s['lng']];
        }
        if (!empty($s['hours'])) {
            $b['openingHoursSpecification'] = $s['hours'];
        }
        return $b;
    }

    /**
     * Open Graph tags that the page does not have yet.
     * $og: property => content; $present: properties the page already outputs.
     */
    public static function openGraph(array $og, array $present): string
    {
        $html = '';
        foreach ($og as $prop => $content) {
            if ($content === '' || $content === null || in_array($prop, $present, true)) {
                continue;
            }
            $html .= '<meta property="' . htmlspecialchars($prop, ENT_QUOTES, 'UTF-8') . '" content="'
                . htmlspecialchars((string) $content, ENT_QUOTES, 'UTF-8') . '">' . "\n";
        }
        return $html;
    }
}
