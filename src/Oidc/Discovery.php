<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Oidc;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads OpenID provider metadata and signing keys, with caching.
 */
final class Discovery
{
    private const REQUIRED = ['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly int $timeout = 10,
        private readonly int $cacheTtl = 3600,
    ) {
    }

    public function metadata(string $discoveryUrl, bool $fresh = false): array
    {
        $key = 'catlyn_sso_meta_' . sha1($discoveryUrl);
        if ($fresh) {
            $this->cache->delete($key);
        }

        return $this->cache->get($key, function (ItemInterface $item) use ($discoveryUrl) {
            $item->expiresAfter($this->cacheTtl);

            return $this->fetchMetadata($discoveryUrl);
        });
    }

    public function jwks(string $jwksUri, bool $fresh = false): array
    {
        $key = 'catlyn_sso_jwks_' . sha1($jwksUri);
        if ($fresh) {
            $this->cache->delete($key);
        }

        return $this->cache->get($key, function (ItemInterface $item) use ($jwksUri) {
            $item->expiresAfter($this->cacheTtl);
            $data = $this->getJson($jwksUri, 'jwks_unreachable', 'Could not load the provider\'s signing keys.');
            if (!isset($data['keys']) || !is_array($data['keys']) || $data['keys'] === []) {
                throw new OidcException('jwks_invalid', 'The provider returned no signing keys.');
            }

            return $data;
        });
    }

    public function fetchMetadata(string $discoveryUrl): array
    {
        self::assertSecureUrl($discoveryUrl);
        $data = $this->getJson($discoveryUrl, 'discovery_unreachable', 'Could not reach the discovery URL. Check the address and that this server can reach it.');

        foreach (self::REQUIRED as $field) {
            if (empty($data[$field]) || !is_string($data[$field])) {
                throw new OidcException('discovery_invalid', sprintf('The discovery document is missing "%s". Is this an OpenID Connect discovery URL?', $field));
            }
        }
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $field) {
            self::assertSecureUrl($data[$field]);
        }

        return $data;
    }

    public static function normalizeDiscoveryUrl(string $input): string
    {
        $input = trim($input);
        if ($input === '' || str_contains($input, '/.well-known/')) {
            return $input;
        }

        return rtrim($input, '/') . '/.well-known/openid-configuration';
    }

    public static function assertSecureUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost');

        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $local))) {
            throw new OidcException('insecure_url', sprintf('"%s" must be an https:// address.', $url));
        }
    }

    private function getJson(string $url, string $reason, string $message): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => $this->timeout,
                'headers' => ['Accept' => 'application/json'],
                'max_redirects' => 3,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new OidcException($reason, $message, sprintf('HTTP %d from %s', $status, $url));
            }

            return $response->toArray(false);
        } catch (OidcException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new OidcException($reason, $message, $e->getMessage(), $e);
        }
    }
}
