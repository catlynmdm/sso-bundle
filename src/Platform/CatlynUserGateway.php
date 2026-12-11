<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Platform;

use Doctrine\DBAL\Connection;
use Catlyn\Model\User;
use Catlyn\Tool\Authentication;

/**
 * Reads and writes Catlyn users.
 */
final class CatlynUserGateway implements UserGateway
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function find(int $id): ?PlatformUser
    {
        $user = User::getById($id);

        return $user instanceof User ? $this->toPlatform($user) : null;
    }

    public function findIdByEmail(string $email): ?int
    {
        $ids = $this->db->fetchFirstColumn(
            "SELECT id FROM users WHERE type = 'user' AND LOWER(email) = LOWER(?) LIMIT 2",
            [$email]
        );

        // two accounts with one email is ambiguous, so don't guess
        return count($ids) === 1 ? (int) $ids[0] : null;
    }

    public function usernameExists(string $username): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM users WHERE name = ?', [$username]);
    }

    public function create(string $username, ?string $email, ?string $firstName, ?string $lastName, string $language, bool $admin, array $roleIds): PlatformUser
    {
        $user = User::create([
            'parentId' => 0,
            'name' => $username,
            'active' => true,
        ]);

        // core requires a password for a valid account; nobody knows this one, so only SSO can sign in
        $user->setPassword(Authentication::getPasswordHash($username, bin2hex(random_bytes(32))));
        $user->setEmail($email);
        $user->setFirstname($firstName);
        $user->setLastname($lastName);
        $user->setLanguage($language);
        $user->setAdmin($admin);
        $user->setRoles($roleIds);
        $user->save();

        return $this->toPlatform($user);
    }

    public function update(int $id, array $changes): PlatformUser
    {
        $user = User::getById($id);
        if (!$user instanceof User) {
            throw new \RuntimeException('User ' . $id . ' not found.');
        }

        $dirty = false;
        if (array_key_exists('email', $changes) && $changes['email'] && $changes['email'] !== $user->getEmail()) {
            $user->setEmail($changes['email']);
            $dirty = true;
        }
        if (array_key_exists('first_name', $changes) && $changes['first_name'] && $changes['first_name'] !== $user->getFirstname()) {
            $user->setFirstname($changes['first_name']);
            $dirty = true;
        }
        if (array_key_exists('last_name', $changes) && $changes['last_name'] && $changes['last_name'] !== $user->getLastname()) {
            $user->setLastname($changes['last_name']);
            $dirty = true;
        }
        if (array_key_exists('admin', $changes) && $changes['admin'] !== $user->isAdmin()) {
            $user->setAdmin((bool) $changes['admin']);
            $dirty = true;
        }
        if (array_key_exists('role_ids', $changes)) {
            $new = array_map('intval', $changes['role_ids']);
            $old = array_map('intval', $user->getRoles());
            sort($new);
            sort($old);
            if ($new !== $old) {
                $user->setRoles($new);
                $dirty = true;
            }
        }

        if ($dirty) {
            $user->save();
        }

        return $this->toPlatform($user);
    }

    public function roles(): array
    {
        $rows = $this->db->fetchAllAssociative("SELECT id, name FROM users WHERE type = 'role' ORDER BY name");
        $roles = [];
        foreach ($rows as $row) {
            $roles[(int) $row['id']] = (string) $row['name'];
        }

        return $roles;
    }

    public function isAllowed(int $userId, string $permission): bool
    {
        $user = User::getById($userId);

        return $user instanceof User && $user->isActive() && ($user->isAdmin() || $user->isAllowed($permission));
    }

    /**
     * Returns the core user object, used when building the security token.
     */
    public function nativeUser(int $id): ?User
    {
        $user = User::getById($id);

        return $user instanceof User ? $user : null;
    }

    private function toPlatform(User $user): PlatformUser
    {
        return new PlatformUser(
            id: (int) $user->getId(),
            username: (string) $user->getName(),
            email: $user->getEmail(),
            firstName: $user->getFirstname(),
            lastName: $user->getLastname(),
            active: $user->isActive(),
            admin: $user->isAdmin(),
            roleIds: array_map('intval', $user->getRoles()),
        );
    }
}
