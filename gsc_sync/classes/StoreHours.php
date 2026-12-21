<?php
/** Turns PrestaShop store hours (7 days, Monday first, each a list of "09:00 - 13:00") into schema.org specs. */
class StoreHours
{
    const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** Accepts the stored value (JSON or serialized) or an already decoded array. Returns [] if unreadable. */
    public static function decode($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $raw = (string) $raw;
        $j = json_decode($raw, true);
        if (is_array($j)) {
            return $j;
        }
        $u = @unserialize($raw, ['allowed_classes' => false]);
        return is_array($u) ? $u : [];
    }

    public static function specs($raw): array
    {
        $out = [];
        foreach (array_values(self::decode($raw)) as $i => $day) {
            if ($i > 6) {
                break;
            }
            foreach ((array) $day as $slot) {
                if (preg_match('/(\d{1,2})\s*[:h.]\s*(\d{2})\s*[-–a]+\s*(\d{1,2})\s*[:h.]\s*(\d{2})/u', (string) $slot, $m)) {
                    $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => self::DAYS[$i],
                        'opens' => sprintf('%02d:%02d', $m[1], $m[2]), 'closes' => sprintf('%02d:%02d', $m[3], $m[4])];
                }
            }
        }
        return $out;
    }
}
