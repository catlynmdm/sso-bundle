<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Oidc;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Verifies the ID token signature against the provider's JWKS and checks the standard claims.
 */
final class IdTokenValidator
{
    private const ALLOWED_ALGS = ['RS256', 'RS384', 'RS512', 'PS256', 'PS384', 'PS512', 'ES256', 'ES384'];

    public function __construct(private readonly int $leeway = 120)
    {
    }

    /**
     * @param callable(bool $fresh): array $jwksLoader returns the JWKS, refetched when $fresh is true
     */
    public function validate(
        string $idToken,
        callable $jwksLoader,
        string $expectedIssuer,
        string $clientId,
        string $expectedNonce,
    ): array {
        $header = $this->decodeHeader($idToken);
        $alg = (string) ($header['alg'] ?? '');
        if (!in_array($alg, self::ALLOWED_ALGS, true)) {
            throw new OidcException('token_alg', 'The sign-in token uses an unsupported signature type.', 'alg=' . $alg);
        }

        $keys = $this->buildKeys($jwksLoader(false), $alg);
        $kid = $header['kid'] ?? null;
        if ($kid !== null && !isset($keys[$kid])) {
            // keys rotated since we cached them
            $keys = $this->buildKeys($jwksLoader(true), $alg);
        }
        $keyOrKeys = $kid === null && count($keys) === 1 ? reset($keys) : $keys;
        if ($keys === [] || ($kid === null && count($keys) !== 1)) {
            throw new OidcException('token_key', 'No matching signing key was found for the sign-in token.');
        }

        $previousLeeway = JWT::$leeway;
        JWT::$leeway = $this->leeway;
        try {
            $claims = (array) json_decode(json_encode(JWT::decode($idToken, $keyOrKeys), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new OidcException('token_invalid', 'The sign-in token could not be verified.', $e->getMessage(), $e);
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        self::checkClaims($claims, $expectedIssuer, $clientId, $expectedNonce);

        return $claims;
    }

    public static function checkClaims(array $claims, string $expectedIssuer, string $clientId, string $expectedNonce): void
    {
        $issuer = $expectedIssuer;
        if (str_contains($issuer, '{tenantid}')) {
            $issuer = str_replace('{tenantid}', (string) ($claims['tid'] ?? ''), $issuer);
        }
        if (($claims['iss'] ?? null) !== $issuer) {
            throw new OidcException('token_issuer', 'The sign-in token came from an unexpected issuer.', sprintf('expected %s, got %s', $issuer, (string) ($claims['iss'] ?? '')));
        }

        $aud = $claims['aud'] ?? [];
        $aud = is_array($aud) ? $aud : [$aud];
        if (!in_array($clientId, $aud, true)) {
            throw new OidcException('token_audience', 'The sign-in token was issued for a different application.');
        }
        if (count($aud) > 1 && ($claims['azp'] ?? null) !== $clientId) {
            throw new OidcException('token_audience', 'The sign-in token was issued for a different application.', 'azp mismatch');
        }

        if (!isset($claims['exp'])) {
            throw new OidcException('token_invalid', 'The sign-in token has no expiry.');
        }

        if (!hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
            throw new OidcException('nonce_mismatch', 'The sign-in response did not match this browser session. Please try again.');
        }
    }

    private function decodeHeader(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new OidcException('token_invalid', 'The provider did not return a valid sign-in token.');
        }
        $header = json_decode((string) JWT::urlsafeB64Decode($parts[0]), true);

        return is_array($header) ? $header : [];
    }

    /** @return array<string, Key> */
    private function buildKeys(array $jwks, string $tokenAlg): array
    {
        $keys = [];
        foreach ($jwks['keys'] ?? [] as $i => $jwk) {
            if (!is_array($jwk) || (($jwk['use'] ?? 'sig') !== 'sig')) {
                continue;
            }
            $alg = $jwk['alg'] ?? $tokenAlg;
            if ($alg !== $tokenAlg) {
                continue;
            }
            try {
                $key = JWK::parseKey($jwk, $alg);
            } catch (\Throwable) {
                continue;
            }
            if ($key !== null) {
                $keys[(string) ($jwk['kid'] ?? 'key' . $i)] = $key;
            }
        }

        return $keys;
    }
}
