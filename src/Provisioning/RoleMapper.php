<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

/**
 * Turns IdP group/role values into Catlyn role ids and the admin flag. Pure, so it is easy to test.
 */
final class RoleMapper
{
    /**
     * @param string[] $claimValues
     * @param array{mode?: string, rules?: array<array{value: string, role_id: int|string}>, admin_values?: string[], default_role_id?: int|string|null, deny_without_match?: bool} $config
     * @param int[] $currentRoleIds
     */
    public function map(array $claimValues, array $config, array $currentRoleIds = [], bool $currentAdmin = false): MappingResult
    {
        $values = array_map(static fn ($v) => mb_strtolower(trim((string) $v)), $claimValues);
        $values = array_flip($values);

        $roleIds = [];
        $matched = [];
        foreach ($config['rules'] ?? [] as $rule) {
            $value = mb_strtolower(trim((string) ($rule['value'] ?? '')));
            $roleId = (int) ($rule['role_id'] ?? 0);
            if ($value !== '' && $roleId > 0 && isset($values[$value])) {
                $roleIds[] = $roleId;
                $matched[] = (string) $rule['value'];
            }
        }

        $adminValues = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $config['admin_values'] ?? [])));
        $isAdmin = false;
        foreach ($adminValues as $adminValue) {
            if (isset($values[mb_strtolower($adminValue)])) {
                $isAdmin = true;
                $matched[] = $adminValue;
            }
        }

        $usedDefault = false;
        if ($roleIds === [] && !$isAdmin) {
            $default = (int) ($config['default_role_id'] ?? 0);
            if ($default > 0) {
                $roleIds[] = $default;
                $usedDefault = true;
            } elseif ($config['deny_without_match'] ?? true) {
                return new MappingResult([], false, [], denied: true);
            }
        }

        $mode = $config['mode'] ?? 'sync';
        if ($mode === 'add') {
            $roleIds = array_merge(array_map('intval', $currentRoleIds), $roleIds);
            $isAdmin = $isAdmin || $currentAdmin;
        } elseif ($adminValues === []) {
            // admin flag is not managed by the IdP, leave it as it is
            $isAdmin = $currentAdmin;
        }

        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        sort($roleIds);

        return new MappingResult($roleIds, $isAdmin, array_values(array_unique($matched)), usedDefault: $usedDefault);
    }
}
