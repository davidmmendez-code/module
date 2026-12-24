<?php
/** Encrypts the service-account JSON before it goes into the database. No PrestaShop dependencies. */
class GscSecret
{
    const PREFIX = 'enc1:';

    private static function key(string $secret): string
    {
        return hash('sha256', 'gsc_sync|' . $secret, true);
    }

    public static function encrypt(string $plain, string $secret): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key($secret), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) {
            throw new RuntimeException('Cannot encrypt the key');
        }
        return self::PREFIX . base64_encode($iv . $tag . $ct);
    }

    /** Returns '' when the value is empty or cannot be decrypted (wrong secret, corrupted). */
    public static function decrypt(string $stored, string $secret): string
    {
        if (strpos($stored, self::PREFIX) !== 0) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($secret), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }
}
