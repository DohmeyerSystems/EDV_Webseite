<?php
/**
 * LicenseCrypto – RSA-2048 / SHA-256 signing & verification
 *
 * Private key: config/license_private.pem  (server-side only, never expose)
 * Public  key: config/license_public.pem   (can be shared / embedded in clients)
 *
 * Offline token format:  base64url(json_payload) . "." . base64url(signature)
 */
class LicenseCrypto
{
    private static string $privPath;
    private static string $pubPath;

    // ── Initialise key paths ──────────────────────────────────────────────────
    private static function init(): void
    {
        self::$privPath = __DIR__ . '/../config/license_private.pem';
        self::$pubPath  = __DIR__ . '/../config/license_public.pem';

        if (!file_exists(self::$privPath) || !file_exists(self::$pubPath)) {
            self::generateKeyPair();
        }
    }

    // ── Generate RSA-2048 keypair and persist ─────────────────────────────────
    public static function generateKeyPair(): void
    {
        self::$privPath = __DIR__ . '/../config/license_private.pem';
        self::$pubPath  = __DIR__ . '/../config/license_public.pem';

        $res = openssl_pkey_new([
            'digest_alg'       => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if ($res === false) {
            throw new RuntimeException('openssl_pkey_new failed: ' . openssl_error_string());
        }

        openssl_pkey_export($res, $privateKeyPem);
        $details      = openssl_pkey_get_details($res);
        $publicKeyPem = $details['key'];

        $dir = dirname(self::$privPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(self::$privPath, $privateKeyPem, LOCK_EX);
        chmod(self::$privPath, 0600); // read only by owner
        file_put_contents(self::$pubPath, $publicKeyPem, LOCK_EX);
    }

    // ── Sign a payload array and return an offline token ─────────────────────
    public static function sign(array $payload): string
    {
        self::init();

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $privKey = openssl_pkey_get_private(file_get_contents(self::$privPath));
        if ($privKey === false) {
            throw new RuntimeException('Cannot load private key');
        }

        openssl_sign($json, $rawSig, $privKey, OPENSSL_ALGO_SHA256);

        return self::b64url(base64_encode($json)) . '.' . self::b64url(base64_encode($rawSig));
    }

    // ── Verify an offline token and return the payload (or null) ─────────────
    public static function verify(string $token): ?array
    {
        self::init();

        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $json   = base64_decode(self::b64urlDecode($parts[0]));
        $rawSig = base64_decode(self::b64urlDecode($parts[1]));

        $pubKey = openssl_pkey_get_public(file_get_contents(self::$pubPath));
        if ($pubKey === false) {
            return null;
        }

        $result = openssl_verify($json, $rawSig, $pubKey, OPENSSL_ALGO_SHA256);
        if ($result !== 1) {
            return null;
        }

        return json_decode($json, true);
    }

    // ── Return the server's public key PEM (safe to share) ───────────────────
    public static function getPublicKeyPem(): string
    {
        self::init();
        return file_get_contents(self::$pubPath);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    private static function b64url(string $base64): string
    {
        return rtrim(strtr($base64, '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $b64url): string
    {
        $pad = strlen($b64url) % 4;
        if ($pad) {
            $b64url .= str_repeat('=', 4 - $pad);
        }
        return strtr($b64url, '-_', '+/');
    }
}