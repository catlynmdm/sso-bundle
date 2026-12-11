<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Settings;

use Catlyn\SsoBundle\Oidc\Discovery;
use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\SecretResolver;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Applies one wizard step's POST data to a provider and returns field errors.
 */
final class ProviderForm
{
    public const STEPS = [
        1 => 'Provider',
        2 => 'Connect',
        3 => 'Users & roles',
        4 => 'Test & go live',
    ];

    public function __construct(private readonly SecretResolver $secrets)
    {
    }

    /** @return array<string, string> field => message */
    public function apply(Provider $provider, int $step, InputBag $input, array $knownRoleIds): array
    {
        return match ($step) {
            1 => $this->stepProvider($provider, $input),
            2 => $this->stepConnect($provider, $input),
            3 => $this->stepUsers($provider, $input, $knownRoleIds),
            default => [],
        };
    }

    private function stepProvider(Provider $provider, InputBag $input): array
    {
        $errors = [];
        $name = trim((string) $input->get('name', ''));
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters, for example "Microsoft".';
        }
        $label = trim((string) $input->get('button_label', ''));
        if (mb_strlen($label) > 60) {
            $errors['button_label'] = 'Keep the button text under 60 characters.';
        }

        $provider->setName($name);
        $provider->setButtonLabel($label);

        return $errors;
    }

    private function stepConnect(Provider $provider, InputBag $input): array
    {
        $errors = [];
        $s = static fn (string $key): string => trim((string) $input->get($key, ''));

        if ($provider->isEntra()) {
            $tenant = $s('tenant');
            $provider->set('tenant', $tenant);
            if ($tenant === '' || !preg_match('/^([0-9a-f-]{36}|[a-z0-9.-]+\.[a-z]{2,}|common|organizations|consumers)$/i', $tenant)) {
                $errors['tenant'] = 'Enter the Directory (tenant) ID from the app\'s Overview page, or your domain such as contoso.com.';
            }
            $host = $s('cloud_host') ?: 'login.microsoftonline.com';
            if (!in_array($host, ['login.microsoftonline.com', 'login.microsoftonline.us', 'login.partner.microsoftonline.cn'], true)) {
                $errors['cloud_host'] = 'Pick one of the listed Microsoft clouds.';
            }
            $provider->set('cloud_host', $host);

            $tenants = self::lines($input->get('allowed_tenants', ''));
            $provider->set('allowed_tenants', $tenants);
            if ($provider->isMultiTenantEntra() && $tenants === []) {
                $errors['allowed_tenants'] = 'A shared tenant like "organizations" lets any company sign in. List the tenant IDs that may use Catlyn, or enter your own tenant ID above.';
            }
            foreach ($tenants as $t) {
                if (!preg_match('/^[0-9a-f-]{36}$/i', $t)) {
                    $errors['allowed_tenants'] = sprintf('"%s" is not a tenant ID. Tenant IDs look like 72f988bf-86f1-41af-91ab-2d7cd011db47.', $t);
                    break;
                }
            }
        } else {
            $url = Discovery::normalizeDiscoveryUrl($s('discovery_url'));
            $provider->set('discovery_url', $url);
            if ($url === '' || str_contains($url, 'YOUR-')) {
                $errors['discovery_url'] = 'Paste the issuer or discovery URL from your identity provider.';
            } else {
                try {
                    Discovery::assertSecureUrl($url);
                } catch (\Throwable $e) {
                    $errors['discovery_url'] = $e->getMessage();
                }
            }
        }

        $clientId = $s('client_id');
        $provider->set('client_id', $clientId);
        if ($clientId === '' || mb_strlen($clientId) > 255) {
            $errors['client_id'] = $provider->isEntra()
                ? 'Enter the Application (client) ID from the app\'s Overview page.'
                : 'Enter the client ID your identity provider gave you.';
        }

        $source = $s('secret_source') === 'env' ? 'env' : 'stored';
        $provider->set('secret_source', $source);
        if ($source === 'env') {
            $env = strtoupper($s('secret_env'));
            $provider->set('secret_env', $env);
            if (!SecretResolver::isValidEnvName($env)) {
                $errors['secret_env'] = 'Use capital letters, digits and underscores, for example CATLYN_SSO_ENTRA_SECRET.';
            }
        } else {
            $secret = (string) $input->get('client_secret', '');
            if ($secret !== '') {
                $this->secrets->store($provider, $secret);
            } elseif (!$provider->hasStoredSecret()) {
                $errors['client_secret'] = 'Enter the client secret value (not the secret ID).';
            }
        }

        // advanced
        $provider->set('scopes', $s('scopes') ?: Provider::defaults($provider->getType())['scopes']);
        $method = $s('token_auth_method');
        $provider->set('token_auth_method', in_array($method, ['auto', 'client_secret_basic', 'client_secret_post'], true) ? $method : 'auto');
        $prompt = $s('prompt');
        $provider->set('prompt', in_array($prompt, ['', 'login', 'select_account', 'consent'], true) ? $prompt : '');
        $provider->set('use_pkce', $input->getBoolean('use_pkce'));
        $provider->set('use_userinfo', $input->getBoolean('use_userinfo'));
        $provider->set('idp_logout', $input->getBoolean('idp_logout'));

        $path = $s('after_login_path');
        if ($path !== '' && (!str_starts_with($path, '/') || str_starts_with($path, '//'))) {
            $errors['after_login_path'] = 'Use a path on this site that starts with "/", for example /pim.';
        }
        $provider->set('after_login_path', $path);

        return $errors;
    }

    private function stepUsers(Provider $provider, InputBag $input, array $knownRoleIds): array
    {
        $errors = [];
        $s = static fn (string $key): string => trim((string) $input->get($key, ''));

        $provider->set('provisioning.jit', $input->getBoolean('jit'));
        $provider->set('provisioning.update_profile', $input->getBoolean('update_profile'));
        $provider->set('provisioning.link_by_email', $input->getBoolean('link_by_email'));
        $provider->set('provisioning.require_verified_email', $input->getBoolean('require_verified_email'));
        $provider->set('provisioning.language', preg_match('/^[a-z]{2}(_[A-Za-z]{2,4})?$/', $s('language')) ? $s('language') : 'en');

        $domains = array_map(static fn ($d) => ltrim(mb_strtolower($d), '@'), self::lines($input->get('allowed_domains', '')));
        foreach ($domains as $d) {
            if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)) {
                $errors['allowed_domains'] = sprintf('"%s" is not a domain. Use a format like contoso.com.', $d);
                break;
            }
        }
        $provider->set('provisioning.allowed_domains', $domains);

        foreach (['subject', 'email', 'email_fallback', 'username', 'first_name', 'last_name', 'groups'] as $claim) {
            $value = $s('claim_' . $claim);
            if ($value !== '' && !preg_match('/^[A-Za-z0-9_.:\/-]{1,120}$/', $value)) {
                $errors['claim_' . $claim] = 'Claim names may use letters, digits and _ . : / - only.';
                continue;
            }
            if ($value !== '' || in_array($claim, ['email_fallback', 'first_name', 'last_name'], true)) {
                $provider->set('claims.' . $claim, $value);
            }
        }

        $values = (array) $input->all('rule_value');
        $roles = (array) $input->all('rule_role');
        $rules = [];
        foreach ($values as $i => $value) {
            $value = trim((string) $value);
            $roleId = (int) ($roles[$i] ?? 0);
            if ($value === '' && $roleId === 0) {
                continue;
            }
            if ($value === '') {
                $errors['rules'] = 'Each mapping row needs a group or role value.';
                continue;
            }
            if (!in_array($roleId, $knownRoleIds, true)) {
                $errors['rules'] = sprintf('Pick a Catlyn role for "%s".', $value);
                continue;
            }
            $rules[] = ['value' => mb_substr($value, 0, 255), 'role_id' => $roleId];
        }
        $provider->set('roles.rules', $rules);
        $provider->set('roles.admin_values', self::lines($input->get('admin_values', '')));

        $default = (int) $input->get('default_role_id', 0);
        if ($default !== 0 && !in_array($default, $knownRoleIds, true)) {
            $errors['default_role_id'] = 'Pick a role from the list.';
            $default = 0;
        }
        $provider->set('roles.default_role_id', $default ?: null);
        $provider->set('roles.deny_without_match', $input->getBoolean('deny_without_match'));
        $provider->set('roles.mode', $s('role_mode') === 'add' ? 'add' : 'sync');
        $provider->set('roles.graph_overage', $input->getBoolean('graph_overage'));

        if ($rules === [] && $provider->get('roles.admin_values') === [] && !$default && $provider->get('roles.deny_without_match')) {
            $errors['rules'] = 'Nobody could sign in with these settings. Add a mapping row, pick a default role, or allow sign-in without a match.';
        }

        return $errors;
    }

    /** @return string[] */
    private static function lines(mixed $text): array
    {
        $items = preg_split('/[\r\n,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items), static fn ($v) => $v !== '')));
    }
}
