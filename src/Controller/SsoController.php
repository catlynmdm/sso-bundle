<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Controller;

use Catlyn\SsoBundle\Log\LoginLogger;
use Catlyn\SsoBundle\Oidc\FlowStore;
use Catlyn\SsoBundle\Oidc\OidcClient;
use Catlyn\SsoBundle\Oidc\OidcException;
use Catlyn\SsoBundle\Platform\AdminSession;
use Catlyn\SsoBundle\Platform\UserGateway;
use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\ProviderRepository;
use Catlyn\SsoBundle\Provisioning\UserProvisioner;
use Catlyn\SsoBundle\Security\ReturnPath;
use Catlyn\SsoBundle\SsoConfig;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/auth/sso', name: 'catlyn_sso_')]
final class SsoController extends AbstractController
{
    private const ERROR_KEY = '_catlyn_sso_error';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly OidcClient $oidc,
        private readonly FlowStore $flows,
        private readonly UserProvisioner $provisioner,
        private readonly AdminSession $adminSession,
        private readonly UserGateway $users,
        private readonly LoginLogger $loginLog,
        private readonly SsoConfig $config,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/providers.json', name: 'providers', methods: ['GET'])]
    public function providersJson(Request $request): JsonResponse
    {
        $return = ReturnPath::sanitize($request->query->get('return'), '');
        $data = array_map(fn (Provider $p) => [
            'slug' => $p->getSlug(),
            'name' => $p->getName(),
            'label' => $p->getButtonLabel(),
            'type' => $p->getType()->value,
            'preset' => $p->getPreset(),
            'loginUrl' => $this->generateUrl('catlyn_sso_login', array_filter(['slug' => $p->getSlug(), 'return' => $return])),
        ], $this->providers->findEnabled());

        $response = new JsonResponse(['providers' => $data, 'passwordLoginUrl' => $this->config->passwordLoginPath]);
        $response->setPrivate();
        $response->setMaxAge(60);

        return $response;
    }

    #[Route('/{slug}/login', name: 'login', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function login(Request $request, string $slug): Response
    {
        $provider = $this->providers->findBySlug($slug);
        $test = $request->query->getBoolean('test');

        if ($test && !$this->canManage($request)) {
            throw $this->createAccessDeniedException();
        }
        if (!$provider || (!$provider->isEnabled() && !$test)) {
            return $this->fail($request, $slug, new OidcException('provider_unavailable', 'This sign-in option is not available. Use another option or your password.'));
        }

        try {
            $return = ReturnPath::sanitize($request->query->get('return'), '');
            $flow = $this->flows->start($request->getSession(), $provider->getSlug(), $return, $test);
            $hint = $request->query->get('login_hint');

            return new RedirectResponse($this->oidc->authorizationUrl(
                $provider,
                $flow,
                $this->redirectUri($provider),
                is_string($hint) && filter_var($hint, FILTER_VALIDATE_EMAIL) ? $hint : null,
            ));
        } catch (OidcException $e) {
            return $this->fail($request, $slug, $e, $test);
        } catch (\Throwable $e) {
            $this->logger->error('Catlyn SSO: login start failed', ['exception' => $e, 'provider' => $slug]);

            return $this->fail($request, $slug, new OidcException('internal_error', 'Sign-in could not be started. Please try again in a moment.', $e->getMessage()), $test);
        }
    }

    #[Route('/{slug}/callback', name: 'callback', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function callback(Request $request, string $slug): Response
    {
        $session = $request->getSession();
        $flow = $this->flows->consume($session, (string) $request->query->get('state', ''));
        $test = (bool) ($flow['test'] ?? false);

        try {
            if ($idpError = $request->query->get('error')) {
                $idpError = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $idpError));
                throw new OidcException(
                    'idp_' . $idpError,
                    $idpError === 'access_denied'
                        ? 'Sign-in was cancelled, or your organization has not given you access to Catlyn.'
                        : 'Your identity provider reported a problem and could not sign you in.',
                    mb_substr((string) $request->query->get('error_description', ''), 0, 300),
                );
            }
            if ($flow === null || ($flow['provider'] ?? null) !== $slug) {
                throw new OidcException('state_mismatch', 'Your sign-in took too long or was started in another window. Please try again.');
            }
            $provider = $this->providers->findBySlug($slug);
            if (!$provider || (!$provider->isEnabled() && !$test)) {
                throw new OidcException('provider_unavailable', 'This sign-in option is not available any more.');
            }
            if ($test && !$this->canManage($request)) {
                throw $this->createAccessDeniedException();
            }

            $code = (string) $request->query->get('code', '');
            if ($code === '') {
                throw new OidcException('code_missing', 'The identity provider did not return a sign-in code. Please try again.');
            }

            $result = $this->oidc->handleCallback($provider, $code, $flow, $this->redirectUri($provider));

            if ($test) {
                return $this->testResult($provider, $result['claims'], $result['access_token']);
            }

            $user = $this->provisioner->provision($provider, $result['claims'], $result['access_token']);
            $this->adminSession->login($request, (int) $user->userId);
            $this->adminSession->remember($session, 'provider', $provider->getSlug());
            $this->adminSession->remember($session, 'id_token', $result['id_token']);

            $this->loginLog->log($request, 'login', 'sso', true, $user->username, $user->userId, $provider->getSlug(), $user->how === 'created' ? 'user_created' : null);

            $target = ReturnPath::sanitize(
                $flow['return_to'] ?: (string) $provider->get('after_login_path', ''),
                $this->config->defaultTargetPath,
            );

            return new RedirectResponse($target);
        } catch (OidcException $e) {
            return $this->fail($request, $slug, $e, $test, $this->providers->findBySlug($slug));
        } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Catlyn SSO: callback failed', ['exception' => $e, 'provider' => $slug]);

            return $this->fail($request, $slug, new OidcException('internal_error', 'Something went wrong while signing you in. Please try again, or use your password.', $e->getMessage()), $test);
        }
    }

    #[Route('/error', name: 'error', methods: ['GET'])]
    public function error(Request $request): Response
    {
        $error = $request->getSession()->get(self::ERROR_KEY);
        $request->getSession()->remove(self::ERROR_KEY);

        return $this->render('@CatlynSso/login/error.html.twig', [
            'message' => $error['message'] ?? 'Sign-in did not complete.',
            'reason' => $error['reason'] ?? null,
            'retry_url' => $error['retry_url'] ?? null,
            'password_url' => $this->config->passwordLoginPath,
            'reference' => $error['reference'] ?? null,
        ], new Response('', Response::HTTP_UNAUTHORIZED));
    }

    #[Route('/signed-out', name: 'signed_out', methods: ['GET'])]
    public function signedOut(): Response
    {
        return $this->render('@CatlynSso/login/signed_out.html.twig', [
            'login_url' => $this->config->passwordLoginPath,
        ]);
    }

    private function testResult(Provider $provider, array $claims, ?string $accessToken): Response
    {
        $error = null;
        $result = null;
        try {
            $result = $this->provisioner->provision($provider, $claims, $accessToken, dryRun: true);
        } catch (OidcException $e) {
            $error = $e;
        }

        $provider->markTested();
        $this->providers->save($provider);

        $roles = $this->users->roles();

        return $this->render('@CatlynSso/settings/test_result.html.twig', [
            'provider' => $provider,
            'result' => $result,
            'error' => $error,
            'claims' => self::displayClaims($claims),
            'role_names' => $result ? array_map(static fn (int $id) => $roles[$id] ?? ('#' . $id), $result->mapping->roleIds) : [],
            'embed' => false,
        ]);
    }

    private function fail(Request $request, string $slug, OidcException $e, bool $test = false, ?Provider $provider = null): Response
    {
        $reference = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $this->loginLog->log($request, 'login', 'sso', false, provider: $slug, reason: $e->getReason(), detail: trim(($e->getDetail() ?? '') . ' ref=' . $reference));

        if ($test) {
            return $this->render('@CatlynSso/settings/test_result.html.twig', [
                'provider' => $provider ?? $this->providers->findBySlug($slug),
                'result' => null,
                'error' => $e,
                'claims' => [],
                'role_names' => [],
                'embed' => false,
            ]);
        }

        $request->getSession()->set(self::ERROR_KEY, [
            'message' => $e->getMessage(),
            'reason' => $e->getReason(),
            'reference' => $reference,
            'retry_url' => $provider?->isEnabled() ? $this->generateUrl('catlyn_sso_login', ['slug' => $slug]) : null,
        ]);

        return $this->redirectToRoute('catlyn_sso_error');
    }

    private function redirectUri(Provider $provider): string
    {
        if ($this->config->publicBaseUrl) {
            return rtrim($this->config->publicBaseUrl, '/') . $this->generateUrl('catlyn_sso_callback', ['slug' => $provider->getSlug()]);
        }

        return $this->generateUrl('catlyn_sso_callback', ['slug' => $provider->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function canManage(Request $request): bool
    {
        $userId = $this->adminSession->currentUserId($request);

        return $userId !== null && $this->users->isAllowed($userId, $this->config->settingsPermission);
    }

    /**
     * Flattens claims for display; long values are shortened.
     */
    private static function displayClaims(array $claims): array
    {
        $out = [];
        foreach ($claims as $name => $value) {
            $text = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (in_array($name, ['exp', 'iat', 'nbf', 'auth_time'], true) && is_numeric($value)) {
                $text .= ' (' . gmdate('Y-m-d H:i:s', (int) $value) . ' UTC)';
            }
            $out[(string) $name] = mb_strlen((string) $text) > 400 ? mb_substr((string) $text, 0, 400) . '…' : $text;
        }
        ksort($out);

        return $out;
    }
}
