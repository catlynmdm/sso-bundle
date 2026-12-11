<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provider;

/**
 * One configured identity provider. Settings live in a JSON column, the client secret is stored encrypted.
 */
final class Provider
{
    public const PRESETS = ['entra', 'google', 'okta', 'keycloak', 'auth0', 'generic'];

    private array $config;

    public function __construct(
        private ?int $id,
        private string $slug,
        private ProviderType $type,
        private string $preset,
        private string $name,
        private string $buttonLabel,
        private bool $enabled = false,
        array $config = [],
        private ?string $encryptedSecret = null,
        private int $sortOrder = 0,
        private int $wizardStep = 1,
        private ?\DateTimeImmutable $lastTestedAt = null,
        private ?\DateTimeImmutable $createdAt = null,
        private ?\DateTimeImmutable $updatedAt = null,
    ) {
        $this->config = array_replace_recursive(self::defaults($type, $preset), $config);
    }

    public static function defaults(ProviderType $type, string $preset = 'generic'): array
    {
        $isEntra = $type === ProviderType::Entra;

        return [
            'tenant' => $isEntra ? '' : null,
            'cloud_host' => 'login.microsoftonline.com',
            'allowed_tenants' => [],
            'discovery_url' => self::presetDiscoveryHint($preset),
            'client_id' => '',
            'secret_source' => 'stored',
            'secret_env' => '',
            'scopes' => $isEntra ? 'openid profile email offline_access' : 'openid profile email',
            'token_auth_method' => 'auto',
            'use_pkce' => true,
            'prompt' => $isEntra ? 'select_account' : '',
            'use_userinfo' => !$isEntra,
            'idp_logout' => false,
            'after_login_path' => '',
            'claims' => [
                'subject' => $isEntra ? 'oid' : 'sub',
                'email' => 'email',
                'email_fallback' => $isEntra ? 'preferred_username' : '',
                'username' => $isEntra ? 'preferred_username' : 'email',
                'first_name' => 'given_name',
                'last_name' => 'family_name',
                'groups' => $isEntra ? 'roles' : 'groups',
            ],
            'provisioning' => [
                'jit' => true,
                'update_profile' => true,
                'link_by_email' => true,
                'require_verified_email' => !$isEntra,
                'allowed_domains' => [],
                'language' => 'en',
            ],
            'roles' => [
                'mode' => 'sync',
                'rules' => [],
                'admin_values' => [],
                'default_role_id' => null,
                'deny_without_match' => true,
                'graph_overage' => false,
            ],
        ];
    }

    public static function presetDiscoveryHint(string $preset): string
    {
        return match ($preset) {
            'google' => 'https://accounts.google.com/.well-known/openid-configuration',
            'okta' => 'https://YOUR-ORG.okta.com/.well-known/openid-configuration',
            'keycloak' => 'https://YOUR-HOST/realms/YOUR-REALM/.well-known/openid-configuration',
            'auth0' => 'https://YOUR-TENANT.auth0.com/.well-known/openid-configuration',
            default => '',
        };
    }

    public static function presetLabel(string $preset): string
    {
        return match ($preset) {
            'entra' => 'Microsoft Entra ID',
            'google' => 'Google Workspace',
            'okta' => 'Okta',
            'keycloak' => 'Keycloak',
            'auth0' => 'Auth0',
            default => 'OpenID Connect',
        };
    }

    public function getId(): ?int { return $this->id; }
    public function setId(int $id): void { $this->id = $id; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): void { $this->slug = $slug; }
    public function getType(): ProviderType { return $this->type; }
    public function isEntra(): bool { return $this->type === ProviderType::Entra; }
    public function getPreset(): string { return $this->preset; }
    public function getPresetLabel(): string { return self::presetLabel($this->preset); }
    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getButtonLabel(): string { return $this->buttonLabel !== '' ? $this->buttonLabel : 'Sign in with ' . $this->name; }
    public function getRawButtonLabel(): string { return $this->buttonLabel; }
    public function setButtonLabel(string $label): void { $this->buttonLabel = $label; }
    public function isEnabled(): bool { return $this->enabled; }
    public function setEnabled(bool $enabled): void { $this->enabled = $enabled; }
    public function getEncryptedSecret(): ?string { return $this->encryptedSecret; }
    public function setEncryptedSecret(?string $secret): void { $this->encryptedSecret = $secret; }
    public function hasStoredSecret(): bool { return $this->encryptedSecret !== null && $this->encryptedSecret !== ''; }
    public function getSortOrder(): int { return $this->sortOrder; }
    public function setSortOrder(int $sortOrder): void { $this->sortOrder = $sortOrder; }
    public function getWizardStep(): int { return $this->wizardStep; }
    public function setWizardStep(int $step): void { $this->wizardStep = max($this->wizardStep, $step); }
    public function getLastTestedAt(): ?\DateTimeImmutable { return $this->lastTestedAt; }
    public function markTested(): void { $this->lastTestedAt = new \DateTimeImmutable(); }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }

    public function getConfig(): array { return $this->config; }

    public function get(string $path, mixed $default = null): mixed
    {
        $value = $this->config;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }

        return $value;
    }

    public function set(string $path, mixed $value): void
    {
        $ref = &$this->config;
        foreach (explode('.', $path) as $key) {
            if (!isset($ref[$key]) || !is_array($ref[$key])) {
                $ref[$key] = $ref[$key] ?? [];
            }
            $ref = &$ref[$key];
        }
        $ref = $value;
    }

    public function getClientId(): string { return (string) $this->get('client_id', ''); }

    public function getScopes(): array
    {
        $scopes = preg_split('/[\s,]+/', (string) $this->get('scopes', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!in_array('openid', $scopes, true)) {
            array_unshift($scopes, 'openid');
        }

        return array_values(array_unique($scopes));
    }

    /**
     * Entra tenants that can't be pinned to one directory need an allow-list, otherwise any Microsoft account could sign in.
     */
    public function isMultiTenantEntra(): bool
    {
        return $this->isEntra() && in_array(strtolower((string) $this->get('tenant')), ['common', 'organizations', 'consumers'], true);
    }

    public function getDiscoveryUrl(): string
    {
        if ($this->isEntra()) {
            $host = trim((string) $this->get('cloud_host', 'login.microsoftonline.com')) ?: 'login.microsoftonline.com';
            $tenant = rawurlencode(trim((string) $this->get('tenant')));

            return sprintf('https://%s/%s/v2.0/.well-known/openid-configuration', $host, $tenant);
        }

        return trim((string) $this->get('discovery_url', ''));
    }

    public function isReadyForTest(): bool
    {
        $endpointOk = $this->isEntra()
            ? trim((string) $this->get('tenant')) !== ''
            : ($this->getDiscoveryUrl() !== '' && !str_contains($this->getDiscoveryUrl(), 'YOUR-'));

        return $this->getClientId() !== ''
            && $endpointOk
            && ($this->hasStoredSecret() || ($this->get('secret_source') === 'env' && $this->get('secret_env') !== ''));
    }
}
