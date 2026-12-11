<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provider;

use Catlyn\SsoBundle\Oidc\OidcException;
use Catlyn\SsoBundle\Security\SecretBox;

/**
 * Client secrets come either from the encrypted DB column or from an environment variable.
 */
final class SecretResolver
{
    public function __construct(private readonly SecretBox $box)
    {
    }

    public function clientSecret(Provider $provider): string
    {
        if ($provider->get('secret_source') === 'env') {
            $name = (string) $provider->get('secret_env', '');
            $value = $name !== '' ? ($_SERVER[$name] ?? $_ENV[$name] ?? getenv($name)) : false;
            if (!is_string($value) || $value === '') {
                throw new OidcException('secret_missing', 'The client secret is not available on this server. Ask an administrator to check the SSO settings.', sprintf('env var %s is empty', $name));
            }

            return $value;
        }

        if (!$provider->hasStoredSecret()) {
            throw new OidcException('secret_missing', 'No client secret has been saved for this provider.');
        }

        try {
            return $this->box->decrypt((string) $provider->getEncryptedSecret());
        } catch (\RuntimeException $e) {
            throw new OidcException('secret_unreadable', 'The saved client secret could not be read. Save it again in the SSO settings.', $e->getMessage(), $e);
        }
    }

    public function store(Provider $provider, string $plainSecret): void
    {
        $provider->setEncryptedSecret($this->box->encrypt($plainSecret));
    }

    public static function isValidEnvName(string $name): bool
    {
        return (bool) preg_match('/^[A-Z][A-Z0-9_]{1,99}$/', $name);
    }
}
