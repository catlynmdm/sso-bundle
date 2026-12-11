<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Oidc;

use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\SecretResolver;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Authorization code flow (with PKCE) against any OpenID Connect provider, Entra ID included.
 */
final class OidcClient
{
    public function __construct(
        private readonly Discovery $discovery,
        private readonly IdTokenValidator $validator,
        private readonly SecretResolver $secrets,
        private readonly HttpClientInterface $httpClient,
        private readonly int $timeout = 10,
    ) {
    }

    public function authorizationUrl(Provider $provider, array $flow, string $redirectUri, ?string $loginHint = null): string
    {
        $meta = $this->discovery->metadata($provider->getDiscoveryUrl());

        $params = [
            'response_type' => 'code',
            'client_id' => $provider->getClientId(),
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', $provider->getScopes()),
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
        ];
        if ($provider->get('use_pkce', true)) {
            $params['code_challenge'] = FlowStore::codeChallenge($flow['verifier']);
            $params['code_challenge_method'] = 'S256';
        }
        if ($prompt = trim((string) $provider->get('prompt', ''))) {
            $params['prompt'] = $prompt;
        }
        if ($loginHint) {
            $params['login_hint'] = $loginHint;
        }
        if ($provider->getPreset() === 'google' && ($domains = $provider->get('provisioning.allowed_domains', [])) && count($domains) === 1) {
            $params['hd'] = $domains[0];
        }

        $endpoint = $meta['authorization_endpoint'];

        return $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges the code and returns ['claims' => verified ID token claims merged with userinfo, 'id_token' => ..., 'access_token' => ...].
     */
    public function handleCallback(Provider $provider, string $code, array $flow, string $redirectUri): array
    {
        $meta = $this->discovery->metadata($provider->getDiscoveryUrl());
        $tokens = $this->exchangeCode($provider, $meta, $code, $flow, $redirectUri);

        if (empty($tokens['id_token'])) {
            throw new OidcException('token_missing', 'The provider did not return an ID token. Make sure the "openid" scope is allowed.');
        }

        $claims = $this->validator->validate(
            $tokens['id_token'],
            fn (bool $fresh) => $this->discovery->jwks($meta['jwks_uri'], $fresh),
            $meta['issuer'],
            $provider->getClientId(),
            $flow['nonce'],
        );

        if ($provider->get('use_userinfo') && !empty($meta['userinfo_endpoint']) && !empty($tokens['access_token'])) {
            $userinfo = $this->userinfo($meta['userinfo_endpoint'], $tokens['access_token']);
            // userinfo must describe the same person as the ID token
            if (($userinfo['sub'] ?? null) === ($claims['sub'] ?? null)) {
                $claims = array_replace($userinfo, $claims);
            }
        }

        return [
            'claims' => $claims,
            'id_token' => $tokens['id_token'],
            'access_token' => $tokens['access_token'] ?? null,
            'end_session_endpoint' => $meta['end_session_endpoint'] ?? null,
        ];
    }

    public function endSessionEndpoint(Provider $provider): ?string
    {
        try {
            return $this->discovery->metadata($provider->getDiscoveryUrl())['end_session_endpoint'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function exchangeCode(Provider $provider, array $meta, string $code, array $flow, string $redirectUri): array
    {
        $clientSecret = $this->secrets->clientSecret($provider);
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ];
        if ($provider->get('use_pkce', true)) {
            $body['code_verifier'] = $flow['verifier'];
        }

        $headers = ['Accept' => 'application/json'];
        if ($this->authMethod($provider, $meta) === 'client_secret_basic') {
            $headers['Authorization'] = 'Basic ' . base64_encode(rawurlencode($provider->getClientId()) . ':' . rawurlencode($clientSecret));
        } else {
            $body['client_id'] = $provider->getClientId();
            $body['client_secret'] = $clientSecret;
        }

        try {
            $response = $this->httpClient->request('POST', $meta['token_endpoint'], [
                'timeout' => $this->timeout,
                'headers' => $headers,
                'body' => $body,
            ]);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (\Throwable $e) {
            throw new OidcException('token_endpoint_unreachable', 'Could not reach the provider to finish sign-in. Please try again.', $e->getMessage(), $e);
        }

        if ($status !== 200 || isset($data['error'])) {
            $error = (string) ($data['error'] ?? 'http_' . $status);
            $message = match ($error) {
                'invalid_client', 'unauthorized_client' => 'The provider rejected the client ID or secret. Check them in the SSO settings, and whether the secret has expired.',
                'invalid_grant' => 'The sign-in code expired or was already used. Please try again.',
                default => 'The provider refused to finish sign-in.',
            };
            $detail = trim($error . ' ' . substr((string) ($data['error_description'] ?? ''), 0, 300));

            throw new OidcException('token_' . preg_replace('/[^a-z0-9_]/', '', strtolower($error)), $message, $detail);
        }

        return $data;
    }

    private function authMethod(Provider $provider, array $meta): string
    {
        $configured = (string) $provider->get('token_auth_method', 'auto');
        if (in_array($configured, ['client_secret_basic', 'client_secret_post'], true)) {
            return $configured;
        }
        $supported = $meta['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'];

        return in_array('client_secret_basic', $supported, true) && !$provider->isEntra() ? 'client_secret_basic' : 'client_secret_post';
    }

    private function userinfo(string $endpoint, string $accessToken): array
    {
        try {
            $response = $this->httpClient->request('GET', $endpoint, [
                'timeout' => $this->timeout,
                'auth_bearer' => $accessToken,
                'headers' => ['Accept' => 'application/json'],
            ]);

            return $response->getStatusCode() === 200 ? $response->toArray(false) : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
