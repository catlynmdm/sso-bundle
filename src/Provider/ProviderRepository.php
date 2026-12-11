<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provider;

use Doctrine\DBAL\Connection;

final class ProviderRepository
{
    public const TABLE = 'catlyn_sso_provider';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return Provider[] */
    public function findAll(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' ORDER BY sort_order ASC, id ASC');

        return array_map($this->hydrate(...), $rows);
    }

    /** @return Provider[] */
    public function findEnabled(): array
    {
        return array_values(array_filter($this->findAll(), static fn (Provider $p) => $p->isEnabled()));
    }

    public function find(int $id): ?Provider
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);

        return $row ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?Provider
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE slug = ?', [$slug]);

        return $row ? $this->hydrate($row) : null;
    }

    public function save(Provider $provider): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $data = [
            'slug' => $provider->getSlug(),
            'type' => $provider->getType()->value,
            'preset' => $provider->getPreset(),
            'name' => $provider->getName(),
            'button_label' => $provider->getRawButtonLabel(),
            'enabled' => $provider->isEnabled() ? 1 : 0,
            'config' => json_encode($provider->getConfig(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'client_secret' => $provider->getEncryptedSecret(),
            'sort_order' => $provider->getSortOrder(),
            'wizard_step' => $provider->getWizardStep(),
            'last_tested_at' => $provider->getLastTestedAt()?->format('Y-m-d H:i:s'),
            'updated_at' => $now,
        ];

        if ($provider->getId() === null) {
            $data['created_at'] = $now;
            $this->db->insert(self::TABLE, $data);
            $provider->setId((int) $this->db->lastInsertId());

            return;
        }

        $this->db->update(self::TABLE, $data, ['id' => $provider->getId()]);
    }

    public function delete(Provider $provider): void
    {
        if ($provider->getId() === null) {
            return;
        }
        $this->db->delete(IdentityRepository::TABLE, ['provider_id' => $provider->getId()]);
        $this->db->delete(self::TABLE, ['id' => $provider->getId()]);
    }

    public function uniqueSlug(string $name, ?int $exceptId = null): string
    {
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-')) ?: 'provider';
        $base = substr($base, 0, 50);
        $slug = $base;
        $i = 2;
        while (($existing = $this->findBySlug($slug)) && $existing->getId() !== $exceptId) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }

    public function nextSortOrder(): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM ' . self::TABLE);
    }

    private function hydrate(array $row): Provider
    {
        $config = json_decode((string) $row['config'], true) ?: [];

        return new Provider(
            id: (int) $row['id'],
            slug: (string) $row['slug'],
            type: ProviderType::from((string) $row['type']),
            preset: (string) $row['preset'],
            name: (string) $row['name'],
            buttonLabel: (string) $row['button_label'],
            enabled: (bool) $row['enabled'],
            config: $config,
            encryptedSecret: $row['client_secret'] ?: null,
            sortOrder: (int) $row['sort_order'],
            wizardStep: (int) $row['wizard_step'],
            lastTestedAt: $row['last_tested_at'] ? new \DateTimeImmutable($row['last_tested_at']) : null,
            createdAt: $row['created_at'] ? new \DateTimeImmutable($row['created_at']) : null,
            updatedAt: $row['updated_at'] ? new \DateTimeImmutable($row['updated_at']) : null,
        );
    }
}
