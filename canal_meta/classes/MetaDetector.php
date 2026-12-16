<?php
/**
 * Decides whether a request comes from Meta ads and extracts its UTM parameters.
 * Pure logic, no PrestaShop dependencies, so it can be tested on its own.
 */
class MetaDetector
{
    /** Stored text fields are cut to this length: the cookie has a small size budget. */
    const MAX_LENGTH = 80;

    /**
     * @return array|null  null when the request is not from Meta
     */
    public static function fromRequest(array $get): ?array
    {
        $source = self::clean($get['utm_source'] ?? '');
        $fbclid = !empty($get['fbclid']);

        if (!$fbclid && !self::isMetaSource($source)) {
            return null;
        }

        $medium = self::clean($get['utm_medium'] ?? '');
        if ($source === '') {
            $source = 'facebook'; // fbclid without utm_source
        }
        if ($medium === '' && $fbclid) {
            $medium = 'cpc';
        }

        return [
            'source' => self::cut($source),
            'medium' => self::cut($medium),
            'campaign' => self::cut(self::clean($get['utm_campaign'] ?? '')),
            // Ad set and ad names keep their case, so they read as you wrote them.
            'content' => self::cut(trim((string) ($get['utm_content'] ?? ''))),
            'term' => self::cut(trim((string) ($get['utm_term'] ?? ''))),
            'fbclid' => $fbclid ? 1 : 0,
        ];
    }

    /**
     * Channel label for a non-Meta visit, used only to show the journey (never stored in the database).
     * Returns null when the visit has no recognisable source.
     */
    public static function channelOf(array $get, string $referrer): ?string
    {
        $source = self::clean($get['utm_source'] ?? '');
        $medium = self::clean($get['utm_medium'] ?? '');
        if (!empty($get['gclid']) || !empty($get['gbraid']) || !empty($get['wbraid'])
            || ($source === 'google' && in_array($medium, ['cpc', 'ppc', 'paid', 'paidsearch'], true))) {
            return 'google_ads';
        }
        $host = (string) parse_url($referrer, PHP_URL_HOST);
        if ($host !== '' && preg_match('/(^|\.)(google|bing)\./', $host)) {
            return 'search';
        }
        return null;
    }

    public static function isMetaSource(string $source): bool
    {
        if (in_array($source, ['fb', 'meta', 'ig'], true)) {
            return true;
        }
        return strpos($source, 'facebook') !== false || strpos($source, 'instagram') !== false;
    }

    private static function clean(string $value): string
    {
        return strtolower(trim($value));
    }

    private static function cut(string $value): string
    {
        return substr($value, 0, self::MAX_LENGTH);
    }
}
