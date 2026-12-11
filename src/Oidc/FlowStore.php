<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Oidc;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Keeps state, nonce and PKCE verifier for logins in progress, keyed by state.
 */
final class FlowStore
{
    private const KEY = '_catlyn_sso_flows';
    private const TTL = 600;
    private const MAX_FLOWS = 5;

    public function start(SessionInterface $session, string $providerSlug, string $returnTo, bool $test): array
    {
        $flow = [
            'state' => self::random(),
            'nonce' => self::random(),
            'verifier' => self::random(48),
            'provider' => $providerSlug,
            'return_to' => $returnTo,
            'test' => $test,
            'created' => time(),
        ];

        $flows = array_filter((array) $session->get(self::KEY, []), static fn ($f) => ($f['created'] ?? 0) > time() - self::TTL);
        $flows[$flow['state']] = $flow;
        if (count($flows) > self::MAX_FLOWS) {
            $flows = array_slice($flows, -self::MAX_FLOWS, null, true);
        }
        $session->set(self::KEY, $flows);

        return $flow;
    }

    /**
     * Returns the flow once and removes it, so a callback can't be replayed.
     */
    public function consume(SessionInterface $session, string $state): ?array
    {
        $flows = (array) $session->get(self::KEY, []);
        $flow = null;
        foreach ($flows as $key => $candidate) {
            if (is_string($key) && $state !== '' && hash_equals($key, $state)) {
                $flow = $candidate;
                unset($flows[$key]);
                break;
            }
        }
        $session->set(self::KEY, $flows);

        if ($flow === null || ($flow['created'] ?? 0) <= time() - self::TTL) {
            return null;
        }

        return $flow;
    }

    public static function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private static function random(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
