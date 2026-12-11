<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

use Catlyn\SsoBundle\Oidc\OidcException;
use Catlyn\SsoBundle\Platform\UserGateway;
use Catlyn\SsoBundle\Provider\IdentityRepository;
use Catlyn\SsoBundle\Provider\Provider;

/**
 * Finds or creates the Catlyn user for a verified set of claims and applies the role mapping.
 * In dry-run mode (the wizard's test login) nothing is written.
 */
final class UserProvisioner
{
    public function __construct(
        private readonly UserGateway $users,
        private readonly IdentityRepository $identities,
        private readonly RoleMapper $mapper,
        private readonly GraphGroups $graphGroups,
    ) {
    }

    public function provision(Provider $provider, array $claims, ?string $accessToken = null, bool $dryRun = false): ProvisionResult
    {
        $subject = $this->subject($provider, $claims);
        $this->checkTenant($provider, $claims);

        $email = $this->email($provider, $claims);
        $this->checkDomain($provider, $email);

        $groupClaim = (string) $provider->get('claims.groups', '');
        $groups = ClaimReader::list($claims, $groupClaim);
        if ($provider->isEntra() && $provider->get('roles.graph_overage') && self::hasGroupOverage($claims) && $accessToken) {
            $groups = array_values(array_unique(array_merge($groups, $this->graphGroups->fetch($accessToken))));
        }

        $emailVerified = !$provider->get('provisioning.require_verified_email') || ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? null) === 'true';

        $userId = $provider->getId() ? $this->identities->findUserId($provider->getId(), $subject) : null;
        $how = 'linked';
        if ($userId !== null && $this->users->find($userId) === null) {
            $userId = null;
        }
        if ($userId === null && $email && $provider->get('provisioning.link_by_email') && $emailVerified) {
            $userId = $this->users->findIdByEmail($email);
            $how = 'matched_email';
        }

        $firstName = ClaimReader::string($claims, (string) $provider->get('claims.first_name', ''));
        $lastName = ClaimReader::string($claims, (string) $provider->get('claims.last_name', ''));
        $roleConfig = (array) $provider->get('roles', []);

        if ($userId !== null) {
            $user = $this->users->find($userId);
            if (!$user->active) {
                throw new OidcException('user_inactive', 'Your Catlyn account is disabled. Ask an administrator to activate it.', 'user ' . $user->username);
            }
            $mapping = $this->mapper->map($groups, $roleConfig, $user->roleIds, $user->admin);
            if ($mapping->denied) {
                throw new OidcException('no_role_match', 'Your account has no access to Catlyn yet. Ask an administrator to add you to an allowed group.', self::groupsDetail($groups));
            }

            $changes = ['role_ids' => $mapping->roleIds, 'admin' => $mapping->admin];
            if ($provider->get('provisioning.update_profile')) {
                $changes += ['email' => $email, 'first_name' => $firstName, 'last_name' => $lastName];
            }
            if (!$dryRun) {
                $user = $this->users->update($userId, $changes);
                $this->identities->link((int) $provider->getId(), $subject, $user->id, $email);
            }

            return new ProvisionResult($user->id, $user->username, $email, $how, $mapping, $groups, $subject);
        }

        if (!$provider->get('provisioning.jit')) {
            throw new OidcException('user_not_provisioned', 'There is no Catlyn account for you yet. Ask an administrator to create one.', $email);
        }

        $mapping = $this->mapper->map($groups, $roleConfig);
        if ($mapping->denied) {
            throw new OidcException('no_role_match', 'Your account has no access to Catlyn yet. Ask an administrator to add you to an allowed group.', self::groupsDetail($groups));
        }

        $username = $this->username($provider, $claims, $email, $subject);
        if ($dryRun) {
            return new ProvisionResult(null, $username, $email, 'created', $mapping, $groups, $subject);
        }

        $user = $this->users->create(
            $username,
            $email,
            $firstName,
            $lastName,
            (string) $provider->get('provisioning.language', 'en'),
            $mapping->admin,
            $mapping->roleIds,
        );
        $this->identities->link((int) $provider->getId(), $subject, $user->id, $email);

        return new ProvisionResult($user->id, $user->username, $email, 'created', $mapping, $groups, $subject);
    }

    public static function hasGroupOverage(array $claims): bool
    {
        return isset($claims['_claim_names']['groups']) || !empty($claims['hasgroups']);
    }

    private function subject(Provider $provider, array $claims): string
    {
        if ($provider->isEntra()) {
            $oid = ClaimReader::string($claims, 'oid');
            $tid = ClaimReader::string($claims, 'tid');
            if ($oid && $tid) {
                return $tid . ':' . $oid;
            }
        }
        $subject = ClaimReader::string($claims, (string) $provider->get('claims.subject', 'sub'))
            ?? ClaimReader::string($claims, 'sub');
        if ($subject === null) {
            throw new OidcException('claim_missing', 'The provider did not send a user identifier.', 'missing subject claim');
        }

        return mb_substr($subject, 0, 255);
    }

    private function checkTenant(Provider $provider, array $claims): void
    {
        if (!$provider->isMultiTenantEntra()) {
            return;
        }
        $allowed = array_map('strtolower', (array) $provider->get('allowed_tenants', []));
        $tid = strtolower((string) ($claims['tid'] ?? ''));
        if ($allowed === [] || !in_array($tid, $allowed, true)) {
            throw new OidcException('tenant_not_allowed', 'Your organization is not allowed to sign in here.', 'tid=' . $tid);
        }
    }

    private function email(Provider $provider, array $claims): ?string
    {
        $email = ClaimReader::string($claims, (string) $provider->get('claims.email', 'email'));
        if (!$email && ($fallback = (string) $provider->get('claims.email_fallback', ''))) {
            $email = ClaimReader::string($claims, $fallback);
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = null;
        }

        return $email ? mb_strtolower($email) : null;
    }

    private function checkDomain(Provider $provider, ?string $email): void
    {
        $domains = array_filter(array_map(static fn ($d) => ltrim(mb_strtolower(trim((string) $d)), '@'), (array) $provider->get('provisioning.allowed_domains', [])));
        if ($domains === []) {
            return;
        }
        $domain = $email ? substr((string) strrchr($email, '@'), 1) : '';
        if ($domain === '' || !in_array($domain, $domains, true)) {
            throw new OidcException('domain_not_allowed', 'Your email domain is not allowed to sign in here.', $email);
        }
    }

    private function username(Provider $provider, array $claims, ?string $email, string $subject): string
    {
        $raw = ClaimReader::string($claims, (string) $provider->get('claims.username', 'email')) ?? $email ?? $subject;
        $base = mb_substr((string) preg_replace('/[^A-Za-z0-9._@-]+/', '-', $raw), 0, 44);
        $base = trim($base, '-.') ?: 'sso-user';

        $name = $base;
        $i = 2;
        while ($this->users->usernameExists($name)) {
            $name = $base . '-' . $i++;
        }

        return $name;
    }

    private static function groupsDetail(array $groups): string
    {
        return $groups === [] ? 'no groups or roles in token' : 'groups: ' . mb_substr(implode(', ', $groups), 0, 300);
    }
}
