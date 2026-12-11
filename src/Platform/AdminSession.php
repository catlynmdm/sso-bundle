<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Platform;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Catlyn\Tool\Session as CoreSession;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/**
 * Starts and reads the backend session the same way the core firewall does,
 * so SSO works without touching security.yaml.
 */
final class AdminSession
{
    /**
     * @param string[] $firewalls firewall contexts to sign in to (the new UI may use its own)
     */
    public function __construct(
        private readonly CatlynUserGateway $users,
        private readonly array $firewalls = ['catlyn_admin'],
    ) {
    }

    public function login(Request $request, int $userId): void
    {
        $user = $this->users->nativeUser($userId);
        if (!$user instanceof User || !Authentication::isValidUser($user)) {
            throw new \RuntimeException('User cannot sign in.');
        }

        // the IdP already handled MFA, skip the core 2FA prompt for this session
        $user->setTwoFactorAuthentication('required', false);
        $user->setLastLoginDate();

        $session = $request->getSession();
        $session->migrate(true);

        $securityUser = new SecurityUser($user);
        foreach ($this->firewalls as $firewall) {
            $token = new PostAuthenticationToken($securityUser, $firewall, $securityUser->getRoles());
            $session->set('_security_' . $firewall, serialize($token));
        }

        CoreSession::useBag($session, static function (AttributeBagInterface $bag) use ($user) {
            $bag->set('user', $user);
        });
    }

    public function currentUserId(Request $request): ?int
    {
        if (!$request->hasPreviousSession() && !$request->hasSession()) {
            return null;
        }
        $user = Authentication::authenticateSession($request);

        return $user instanceof User ? (int) $user->getId() : null;
    }

    public function remember(SessionInterface $session, string $key, mixed $value): void
    {
        $session->set('_catlyn_sso_' . $key, $value);
    }

    public function recall(SessionInterface $session, string $key): mixed
    {
        return $session->get('_catlyn_sso_' . $key);
    }
}
