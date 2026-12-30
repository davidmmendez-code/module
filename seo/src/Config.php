<?php
namespace Seo;

/**
 * Settings come from environment variables first, then from seo/config.php (copy config.example.php).
 * The file option exists for shared hosting, where setting environment variables is awkward.
 */
final class Config
{
    private static ?array $file = null;

    public static function get(string $key, string $default = ''): string
    {
        $v = getenv($key);
        if ($v !== false && $v !== '') {
            return $v;
        }
        if (self::$file === null) {
            $f = dirname(__DIR__) . '/config.php';
            self::$file = is_file($f) ? (array) require $f : [];
        }
        return (string) (self::$file[$key] ?? $default);
    }

    public static function int(string $key, int $default): int
    {
        $v = self::get($key);
        return $v !== '' && ctype_digit($v) ? (int) $v : $default;
    }
}
