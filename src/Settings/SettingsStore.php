<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Settings;

use Doctrine\DBAL\Connection;

/**
 * Bundle-wide settings edited from the UI (log retention, login page behaviour).
 */
final class SettingsStore
{
    public const TABLE = 'catlyn_sso_setting';

    public const DEFAULTS = [
        'log_retention_days' => 90,
        'log_password_logins' => true,
        'show_on_classic_login' => true,
        'auto_redirect_provider' => '',
    ];

    private ?array $cache = null;

    public function __construct(private readonly Connection $db)
    {
    }

    public function all(): array
    {
        if ($this->cache === null) {
            $values = self::DEFAULTS;
            try {
                foreach ($this->db->fetchAllAssociative('SELECT name, value FROM ' . self::TABLE) as $row) {
                    if (array_key_exists($row['name'], self::DEFAULTS)) {
                        $values[$row['name']] = json_decode((string) $row['value'], true);
                    }
                }
            } catch (\Throwable) {
                // table may not exist before the bundle is installed
            }
            $this->cache = $values;
        }

        return $this->cache;
    }

    public function get(string $name): mixed
    {
        return $this->all()[$name] ?? null;
    }

    public function save(array $values): void
    {
        foreach ($values as $name => $value) {
            if (!array_key_exists($name, self::DEFAULTS)) {
                continue;
            }
            $json = json_encode($value, JSON_THROW_ON_ERROR);
            if ($this->db->update(self::TABLE, ['value' => $json], ['name' => $name]) === 0
                && !$this->db->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE name = ?', [$name])) {
                $this->db->insert(self::TABLE, ['name' => $name, 'value' => $json]);
            }
        }
        $this->cache = null;
    }
}
