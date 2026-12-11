<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Security;

/**
 * Encrypts client secrets at rest with libsodium.
 * Uses CATLYN_SSO_ENCRYPTION_KEY when set, otherwise a key derived from the app secret.
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    private string $key;

    public function __construct(?string $encryptionKey, string $appSecret)
    {
        $encryptionKey = trim((string) $encryptionKey);
        if ($encryptionKey !== '') {
            $raw = base64_decode($encryptionKey, true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new \InvalidArgumentException('CATLYN_SSO_ENCRYPTION_KEY must be a base64 encoded 32 byte key. Run bin/console catlyn:sso:generate-key.');
            }
            $this->key = $raw;
        } else {
            if ($appSecret === '') {
                throw new \InvalidArgumentException('No encryption key available: set CATLYN_SSO_ENCRYPTION_KEY or kernel.secret.');
            }
            $this->key = sodium_crypto_generichash('catlyn-sso-secretbox|' . $appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        }
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    public function decrypt(string $encrypted): string
    {
        if (!str_starts_with($encrypted, self::PREFIX)) {
            throw new \RuntimeException('Unknown secret format.');
        }
        $raw = base64_decode(substr($encrypted, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Stored secret is corrupted.');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key
        );
        if ($plain === false) {
            throw new \RuntimeException('Stored secret could not be decrypted. Was the encryption key changed?');
        }

        return $plain;
    }
}
