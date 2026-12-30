<?php
/** Service-account OAuth (JWT bearer). No PrestaShop dependencies. */
class GscAuth
{
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** Builds the signed JWT assertion for the given scope. Throws on a bad key. */
    public static function assertion(array $key, string $scope, int $now): string
    {
        foreach (['client_email', 'private_key'] as $f) {
            if (empty($key[$f])) {
                throw new InvalidArgumentException("Service account JSON is missing $f");
            }
        }
        $head = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = self::b64(json_encode([
            'iss' => $key['client_email'], 'scope' => $scope,
            'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ]));
        $data = $head . '.' . $claims;
        if (!openssl_sign($data, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Cannot sign with the private key');
        }
        return $data . '.' . self::b64($sig);
    }
}
