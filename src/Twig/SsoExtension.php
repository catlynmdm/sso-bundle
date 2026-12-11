<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Twig;

use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\ProviderRepository;
use Catlyn\SsoBundle\Security\ReturnPath;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SsoExtension extends AbstractExtension
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly UrlGeneratorInterface $urls,
        private readonly RequestStack $requests,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('catlyn_sso_buttons', $this->buttons(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('catlyn_sso_providers', $this->enabledProviders(...)),
            new TwigFunction('sso_path', $this->path(...)),
        ];
    }

    /**
     * Renders the SSO buttons for any login page: {{ catlyn_sso_buttons({ return: '/pim' }) }}
     */
    public function buttons(Environment $twig, array $options = []): string
    {
        $providers = $this->enabledProviders();
        if ($providers === []) {
            return '';
        }

        return $twig->render('@CatlynSso/partials/login_buttons.html.twig', [
            'providers' => $providers,
            'return' => ReturnPath::sanitize($options['return'] ?? null, ''),
            'divider' => $options['divider'] ?? true,
            'theme' => $options['theme'] ?? 'light',
        ]);
    }

    /** @return Provider[] */
    public function enabledProviders(): array
    {
        try {
            return $this->providers->findEnabled();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Like path(), but keeps ?embed=1 so pages opened inside the admin stay in compact mode.
     */
    public function path(string $name, array $parameters = []): string
    {
        $request = $this->requests->getCurrentRequest();
        if ($request && $request->query->getBoolean('embed')) {
            $parameters['embed'] = 1;
        }

        return $this->urls->generate($name, $parameters);
    }
}
