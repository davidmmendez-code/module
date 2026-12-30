<?php
/** Alternative text for product images, built from the product name. No PrestaShop dependencies. */
class AltText
{
    const MAX = 128; // size of the legend field in PrestaShop

    /** First image: the name. Following ones: name + «vista N». Without invented adjectives. */
    public static function legend(string $name, int $position): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8')));
        $name = trim((string) preg_replace('/[<>;=#{}]/', '', $name));
        if ($name === '') {
            return '';
        }
        $suffix = $position > 1 ? ' - vista ' . $position : '';
        $room = self::MAX - mb_strlen($suffix);
        if (mb_strlen($name) > $room) {
            $name = rtrim(mb_substr($name, 0, $room - 1), " \t-–·,.") . '…';
        }
        return $name . $suffix;
    }
}
