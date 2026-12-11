<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\EventSubscriber;

use Catlyn\SsoBundle\Provider\ProviderRepository;
use Catlyn\SsoBundle\Settings\SettingsStore;
use Catlyn\SsoBundle\SsoConfig;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\EventDispatcher\GenericEvent;

/**
 * Adds the SSO buttons under the classic /admin login form.
 */
final class ClassicLoginSubscriber implements EventSubscriberInterface
{
    // event name of the classic admin login page, kept as a string so the bundle works without it
    public const LOGIN_BEFORE_RENDER = 'catlyn.admin.login.beforeRender';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly SettingsStore $settings,
        private readonly SsoConfig $config,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::LOGIN_BEFORE_RENDER => 'onLoginRender'];
    }

    public function onLoginRender(GenericEvent $event): void
    {
        if (!$this->config->classicLoginButtons || !$this->settings->get('show_on_classic_login')) {
            return;
        }
        try {
            if ($this->providers->findEnabled() === []) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $parameters = $event->getArgument('parameters');
        $parameters['includeTemplates']['CatlynSsoBundle'] = '@CatlynSso/classic/login_buttons.html.twig';
        $event->setArgument('parameters', $parameters);
    }
}
