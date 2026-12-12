<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Platform;

use Catlyn\SsoBundle\Provider\ProviderRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sign-in buttons for the login page of the Catlyn workspace, one for each live provider.
 */
final class WorkspaceButtons
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param list<array{label: string, url: string, icon?: ?string}> $configured buttons set in the workspace config
     *
     * @return list<array{label: string, url: string, icon: ?string}>
     */
    public function merged(array $configured, string $returnPath): array
    {
        $buttons = [];
        foreach ($configured as $button) {
            $buttons[] = ['label' => (string) $button['label'], 'url' => (string) $button['url'], 'icon' => $button['icon'] ?? null];
        }
        try {
            foreach ($this->providers->findEnabled() as $provider) {
                $buttons[] = [
                    'label' => $provider->getButtonLabel(),
                    'url' => $this->urls->generate('catlyn_sso_login', ['slug' => $provider->getSlug(), 'return' => $returnPath ?: '/']),
                    'icon' => null,
                ];
            }
        } catch (\Throwable) {
            // not installed yet, or the database is away: the password form still works
        }

        return $buttons;
    }
}
