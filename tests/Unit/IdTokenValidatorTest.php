<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Oidc\IdTokenValidator;
use Catlyn\SsoBundle\Oidc\OidcException;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

final class IdTokenValidatorTest extends TestCase
{
    private const ISSUER = 'https://idp.example.com';
    private const CLIENT = 'catlyn-client';

    private static \OpenSSLAsymmetricKey $key;
    private static array $jwks;

    public static function setUpBeforeClass(): void
    {
        self::$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details(self::$key)['rsa'];
        $b64 = static fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        self::$jwks = ['keys' => [['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => 'k1', 'n' => $b64($details['n']), 'e' => $b64($details['e'])]]];
    }

    private function token(array $override = [], string $kid = 'k1', string $alg = 'RS256'): string
    {
        $claims = $override + [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT,
            'sub' => 'user-1',
            'nonce' => 'n-123',
            'iat' => time(),
            'exp' => time() + 300,
        ];

        return JWT::encode($claims, self::$key, $alg, $kid);
    }

    private function validate(string $jwt, string $issuer = self::ISSUER, ?callable $loader = null): array
    {
        return (new IdTokenValidator())->validate($jwt, $loader ?? fn () => self::$jwks, $issuer, self::CLIENT, 'n-123');
    }

    public function testAcceptsValidToken(): void
    {
        self::assertSame('user-1', $this->validate($this->token())['sub']);
    }

    public function testRefetchesKeysWhenKidIsUnknown(): void
    {
        $calls = [];
        $loader = function (bool $fresh) use (&$calls) {
            $calls[] = $fresh;

            return $fresh ? self::$jwks : ['keys' => []];
        };

        self::assertSame('user-1', $this->validate($this->token(), self::ISSUER, $loader)['sub']);
        self::assertSame([false, true], $calls);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rejected')]
    public function testRejectsBadTokens(array $claims, string $reason): void
    {
        try {
            $this->validate($this->token($claims));
            self::fail('Token should be rejected');
        } catch (OidcException $e) {
            self::assertSame($reason, $e->getReason());
        }
    }

    public static function rejected(): iterable
    {
        yield 'expired' => [['exp' => time() - 3600], 'token_invalid'];
        yield 'wrong issuer' => [['iss' => 'https://evil.example'], 'token_issuer'];
        yield 'wrong audience' => [['aud' => 'other-app'], 'token_audience'];
        yield 'nonce replay' => [['nonce' => 'other'], 'nonce_mismatch'];
        yield 'multi aud without azp' => [['aud' => [self::CLIENT, 'other']], 'token_audience'];
    }

    public function testRejectsForgedSignature(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $jwt = JWT::encode(['iss' => self::ISSUER, 'aud' => self::CLIENT, 'nonce' => 'n-123', 'exp' => time() + 60], $other, 'RS256', 'k1');

        $this->expectException(OidcException::class);
        $this->validate($jwt);
    }

    public function testRejectsSymmetricAlgorithms(): void
    {
        $jwt = JWT::encode(['iss' => self::ISSUER, 'aud' => self::CLIENT, 'nonce' => 'n-123', 'exp' => time() + 60], str_repeat('k', 32), 'HS256', 'k1');

        try {
            $this->validate($jwt);
            self::fail('HS256 should be rejected');
        } catch (OidcException $e) {
            self::assertSame('token_alg', $e->getReason());
        }
    }

    public function testEntraTenantIssuerTemplate(): void
    {
        $tid = '72f988bf-86f1-41af-91ab-2d7cd011db47';
        $jwt = $this->token(['iss' => "https://login.microsoftonline.com/$tid/v2.0", 'tid' => $tid]);

        self::assertSame($tid, $this->validate($jwt, 'https://login.microsoftonline.com/{tenantid}/v2.0')['tid']);
    }
}
