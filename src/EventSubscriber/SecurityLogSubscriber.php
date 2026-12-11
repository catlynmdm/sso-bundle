<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\EventSubscriber;

use Catlyn\SsoBundle\Log\LoginLogger;
use Catlyn\SsoBundle\Oidc\OidcClient;
use Catlyn\SsoBundle\Platform\AdminSession;
use Catlyn\SsoBundle\Provider\ProviderRepository;
use Catlyn\SsoBundle\Settings\SettingsStore;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Logs password logins, failures and logouts on the backend firewall,
 * and sends SSO users through the IdP logout when the provider asks for it.
 */
final class SecurityLogSubscriber implements EventSubscriberInterface
{
    private ?array $pendingIdpLogout = null;

    /**
     * @param string[] $firewalls
     */
    public function __construct(
        private readonly LoginLogger $logger,
        private readonly SettingsStore $settings,
        private readonly ProviderRepository $providers,
        private readonly OidcClient $oidc,
        private readonly AdminSession $adminSession,
        private readonly UrlGeneratorInterface $urls,
        private readonly array $firewalls = ['catlyn_admin'],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
            LogoutEvent::class => [['onLogoutEarly', 128], ['onLogoutLate', -128]],
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if (!$this->watches($event->getFirewallName()) || !$this->settings->get('log_password_logins')) {
            return;
        }
        $user = $event->getUser();
        $method = str_contains($event->getAuthenticator()::class, 'Token') ? 'token' : 'password';

        $this->logger->log(
            $event->getRequest(),
            'login',
            $method,
            true,
            username: $user->getUserIdentifier(),
            userId: method_exists($user, 'getId') ? (int) $user->getId() : null,
        );
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if (!$this->watches($event->getFirewallName()) || !$this->settings->get('log_password_logins')) {
            return;
        }
        $request = $event->getRequest();
        $username = $request->request->get('username') ?? $request->query->get('username');

        $this->logger->log(
            $request,
            'login',
            str_contains($event->getAuthenticator()::class, 'Token') ? 'token' : 'password',
            false,
            username: is_scalar($username) ? (string) $username : null,
            reason: self::reason($event->getException()),
        );
    }

    public function onLogoutEarly(LogoutEvent $event): void
    {
        $request = $event->getRequest();
        $token = $event->getToken();
        $firewall = $token && method_exists($token, 'getFirewallName') ? $token->getFirewallName() : null;
        if ($token === null || ($firewall !== null && !$this->watches($firewall))) {
            return;
        }

        $session = $request->hasSession() ? $request->getSession() : null;
        $providerSlug = $session ? $this->adminSession->recall($session, 'provider') : null;
        $idToken = $session ? $this->adminSession->recall($session, 'id_token') : null;

        $this->logger->log(
            $request,
            'logout',
            $providerSlug ? 'sso' : 'password',
            true,
            username: $token->getUserIdentifier(),
            provider: $providerSlug,
        );

        $this->pendingIdpLogout = null;
        if ($providerSlug && ($provider = $this->providers->findBySlug($providerSlug)) && $provider->get('idp_logout')) {
            $this->pendingIdpLogout = ['provider' => $provider, 'id_token' => $idToken];
        }
    }

    public function onLogoutLate(LogoutEvent $event): void
    {
        if ($this->pendingIdpLogout === null) {
            return;
        }
        $provider = $this->pendingIdpLogout['provider'];
        $idToken = $this->pendingIdpLogout['id_token'];
        $this->pendingIdpLogout = null;

        $endpoint = $this->oidc->endSessionEndpoint($provider);
        if (!$endpoint) {
            return;
        }

        $params = array_filter([
            'client_id' => $provider->getClientId(),
            'id_token_hint' => is_string($idToken) ? $idToken : null,
            'post_logout_redirect_uri' => $this->urls->generate('catlyn_sso_signed_out', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
        $event->setResponse(new RedirectResponse($endpoint . (str_contains($endpoint, '?') ? '&' : '?') . http_build_query($params)));
    }

    private function watches(string $firewall): bool
    {
        return in_array($firewall, $this->firewalls, true);
    }

    private static function reason(AuthenticationException $e): string
    {
        return match (true) {
            $e instanceof TooManyLoginAttemptsAuthenticationException => 'too_many_attempts',
            $e instanceof BadCredentialsException, $e instanceof UserNotFoundException => 'bad_credentials',
            str_contains($e::class, 'InvalidUser'), str_contains($e::class, 'Disabled') => 'user_inactive',
            default => strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', (new \ReflectionClass($e))->getShortName())),
        };
    }
}
