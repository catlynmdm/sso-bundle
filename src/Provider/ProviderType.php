<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provider;

enum ProviderType: string
{
    case Entra = 'entra';
    case Oidc = 'oidc';

    public function label(): string
    {
        return match ($this) {
            self::Entra => 'Microsoft Entra ID',
            self::Oidc => 'OpenID Connect',
        };
    }
}
