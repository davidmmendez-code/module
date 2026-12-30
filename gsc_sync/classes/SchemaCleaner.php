<?php
/**
 * Removes from a rendered page the JSON-LD entities of some types that the theme or another module publishes,
 * so the module can publish a complete version instead. Never touches the module's own blocks (data-seorganic).
 * No PrestaShop dependencies.
 */
class SchemaCleaner
{
    const MARK = 'data-seorganic';

    /** Top level entities of a decoded JSON-LD block: [index path => entity]. */
    private static function entityKeys(array $data): array
    {
        if (isset($data['@type'])) {
            return ['' => $data];
        }
        $out = [];
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            foreach ($data['@graph'] as $i => $e) {
                if (is_array($e) && isset($e['@type'])) {
                    $out['g' . $i] = $e;
                }
            }
            return $out;
        }
        foreach ($data as $i => $e) {
            if (is_int($i) && is_array($e) && isset($e['@type'])) {
                $out['l' . $i] = $e;
            }
        }
        return $out;
    }

    private static function matches(array $entity, array $types): bool
    {
        foreach ((array) $entity['@type'] as $t) {
            if (in_array((string) $t, $types, true)) {
                return true;
            }
        }
        return false;
    }

    public static function strip(string $html, array $types): string
    {
        if ($types === [] || stripos($html, 'application/ld+json') === false) {
            return $html;
        }
        return (string) preg_replace_callback('~<script\b([^>]*)type=["\']application/ld\+json["\']([^>]*)>(.*?)</script>~is', function ($m) use ($types) {
            if (stripos($m[1] . $m[2], self::MARK) !== false) {
                return $m[0]; // ours
            }
            $data = json_decode(trim($m[3]), true);
            if (!is_array($data)) {
                return $m[0]; // broken blocks are left alone: the audit reports them
            }
            $entities = self::entityKeys($data);
            if (!$entities) {
                return $m[0];
            }
            $drop = array_filter($entities, function ($e) use ($types) { return self::matches($e, $types); });
            if (!$drop) {
                return $m[0];
            }
            if (count($drop) === count($entities)) {
                return '';
            }
            // a block that mixes entities keeps the others
            if (isset($data['@graph'])) {
                $data['@graph'] = array_values(array_filter($data['@graph'], function ($e) use ($types) { return !(is_array($e) && isset($e['@type']) && self::matches($e, $types)); }));
            } else {
                $data = array_values(array_filter($data, function ($e) use ($types) { return !(is_array($e) && isset($e['@type']) && self::matches($e, $types)); }));
            }
            return '<script' . $m[1] . 'type="application/ld+json"' . $m[2] . '>' . str_replace('</', '<\/', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</script>';
        }, $html);
    }
}
