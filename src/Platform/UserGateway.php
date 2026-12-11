<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Platform;

/**
 * Everything the bundle needs from the core user/role model.
 * Swap the implementation if the core's user API is renamed.
 */
interface UserGateway
{
    public function find(int $id): ?PlatformUser;

    public function findIdByEmail(string $email): ?int;

    public function usernameExists(string $username): bool;

    public function create(string $username, ?string $email, ?string $firstName, ?string $lastName, string $language, bool $admin, array $roleIds): PlatformUser;

    /**
     * @param array{email?: ?string, first_name?: ?string, last_name?: ?string, admin?: bool, role_ids?: int[]} $changes
     */
    public function update(int $id, array $changes): PlatformUser;

    /** @return array<int, string> role id => role name */
    public function roles(): array;

    public function isAllowed(int $userId, string $permission): bool;
}
