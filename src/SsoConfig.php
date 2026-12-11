<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle;

/**
 * Static configuration from config/packages/catlyn_sso.yaml.
 */
final class SsoConfig
{
    /**
     * @param string[] $firewalls
     */
    public function __construct(
        public readonly string $defaultTargetPath,
        public readonly string $passwordLoginPath,
        public readonly ?string $publicBaseUrl,
        public readonly string $layout,
        public readonly array $firewalls,
        public readonly string $settingsPermission,
        public readonly string $logsPermission,
        public readonly bool $classicLoginButtons,
    ) {
    }
}
