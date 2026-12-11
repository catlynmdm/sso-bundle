<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle;

use Doctrine\DBAL\Connection;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

/**
 * Creates the tables and permissions. Uninstall drops the tables but leaves users created by SSO in place.
 */
final class Installer extends SettingsStoreAwareInstaller
{
    public const PERMISSION_CATEGORY = 'Catlyn SSO';
    public const PERMISSIONS = ['catlyn_sso_settings', 'catlyn_sso_logs'];

    private const TABLES = ['catlyn_sso_login_log', 'catlyn_sso_identity', 'catlyn_sso_setting', 'catlyn_sso_provider'];

    public function __construct(BundleInterface $bundle, private readonly Connection $db)
    {
        parent::__construct($bundle);
    }

    public function install(): void
    {
        foreach (self::schema() as $sql) {
            $this->db->executeStatement($sql);
        }
        foreach (self::PERMISSIONS as $key) {
            $exists = $this->db->fetchOne('SELECT 1 FROM users_permission_definitions WHERE `key` = ?', [$key]);
            if (!$exists) {
                $this->db->insert('users_permission_definitions', ['`key`' => $key, '`category`' => self::PERMISSION_CATEGORY]);
            }
        }

        parent::install();
    }

    public function uninstall(): void
    {
        foreach (self::TABLES as $table) {
            $this->db->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
        foreach (self::PERMISSIONS as $key) {
            $this->db->delete('users_permission_definitions', ['`key`' => $key]);
        }

        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }

    /** @return string[] */
    public static function schema(): array
    {
        return [
            "CREATE TABLE IF NOT EXISTS `catlyn_sso_provider` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(64) NOT NULL,
                `type` VARCHAR(16) NOT NULL,
                `preset` VARCHAR(32) NOT NULL DEFAULT 'generic',
                `name` VARCHAR(100) NOT NULL,
                `button_label` VARCHAR(100) NOT NULL DEFAULT '',
                `enabled` TINYINT(1) NOT NULL DEFAULT 0,
                `config` JSON NOT NULL,
                `client_secret` TEXT NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `wizard_step` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `last_tested_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `catlyn_sso_identity` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `provider_id` INT UNSIGNED NOT NULL,
                `subject` VARCHAR(255) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `email` VARCHAR(255) NULL,
                `created_at` DATETIME NOT NULL,
                `last_login_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_provider_subject` (`provider_id`, `subject`),
                KEY `idx_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin",
            "CREATE TABLE IF NOT EXISTS `catlyn_sso_login_log` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `created_at` DATETIME NOT NULL,
                `event` VARCHAR(16) NOT NULL,
                `method` VARCHAR(16) NOT NULL,
                `provider` VARCHAR(100) NULL,
                `username` VARCHAR(190) NULL,
                `user_id` INT UNSIGNED NULL,
                `success` TINYINT(1) NOT NULL,
                `reason` VARCHAR(100) NULL,
                `detail` VARCHAR(500) NULL,
                `ip` VARCHAR(45) NULL,
                `user_agent` VARCHAR(255) NULL,
                PRIMARY KEY (`id`),
                KEY `idx_created` (`created_at`),
                KEY `idx_username` (`username`),
                KEY `idx_success_created` (`success`, `created_at`),
                KEY `idx_provider` (`provider`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `catlyn_sso_setting` (
                `name` VARCHAR(64) NOT NULL,
                `value` TEXT NOT NULL,
                PRIMARY KEY (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
    }
}
