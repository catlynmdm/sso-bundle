<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provider;

use Doctrine\DBAL\Connection;

/**
 * Links an IdP subject to a Catlyn user, so later logins never depend on a mutable email.
 */
final class IdentityRepository
{
    public const TABLE = 'catlyn_sso_identity';

    public function __construct(private readonly Connection $db)
    {
    }

    public function findUserId(int $providerId, string $subject): ?int
    {
        $id = $this->db->fetchOne(
            'SELECT user_id FROM ' . self::TABLE . ' WHERE provider_id = ? AND subject = ?',
            [$providerId, $subject]
        );

        return $id === false ? null : (int) $id;
    }

    public function isSsoManaged(int $userId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE user_id = ? LIMIT 1', [$userId]);
    }

    public function link(int $providerId, string $subject, int $userId, ?string $email): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $updated = $this->db->update(
            self::TABLE,
            ['user_id' => $userId, 'email' => $email, 'last_login_at' => $now],
            ['provider_id' => $providerId, 'subject' => $subject]
        );

        if ($updated === 0) {
            $this->db->insert(self::TABLE, [
                'provider_id' => $providerId,
                'subject' => $subject,
                'user_id' => $userId,
                'email' => $email,
                'created_at' => $now,
                'last_login_at' => $now,
            ]);
        }
    }

    public function countByProvider(int $providerId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE provider_id = ?', [$providerId]);
    }
}
