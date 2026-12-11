<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Controller;

use Catlyn\SsoBundle\Platform\AdminSession;
use Catlyn\SsoBundle\Platform\UserGateway;
use Catlyn\SsoBundle\SsoConfig;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

abstract class AbstractSettingsController extends AbstractController
{
    protected const CSRF_ID = 'catlyn_sso_settings';

    public function __construct(
        protected readonly AdminSession $adminSession,
        protected readonly UserGateway $users,
        protected readonly SsoConfig $config,
        protected readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    /**
     * Returns a response when the visitor may not continue (login redirect or 403), otherwise null.
     */
    protected function guard(Request $request, string $permission): ?Response
    {
        $userId = $this->adminSession->currentUserId($request);
        if ($userId === null) {
            $login = $this->config->passwordLoginPath;

            return new RedirectResponse($login);
        }
        if (!$this->users->isAllowed($userId, $permission)) {
            return $this->render('@CatlynSso/settings/forbidden.html.twig', $this->base($request, 'forbidden'), new Response('', Response::HTTP_FORBIDDEN));
        }

        return null;
    }

    protected function checkCsrf(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, (string) $request->request->get('_token')))) {
            throw $this->createAccessDeniedException('Invalid CSRF token. Reload the page and try again.');
        }
    }

    protected function base(Request $request, string $section): array
    {
        $userId = $this->adminSession->currentUserId($request);

        return [
            'section' => $section,
            'layout' => $this->config->layout,
            'embed' => $request->query->getBoolean('embed'),
            'csrf_id' => self::CSRF_ID,
            'can_settings' => $userId !== null && $this->users->isAllowed($userId, $this->config->settingsPermission),
            'can_logs' => $userId !== null && $this->users->isAllowed($userId, $this->config->logsPermission),
            'current_user' => $userId !== null ? $this->users->find($userId) : null,
        ];
    }

    protected function back(Request $request, string $route, array $params = []): RedirectResponse
    {
        if ($request->query->getBoolean('embed') || $request->request->getBoolean('embed')) {
            $params['embed'] = 1;
        }

        return $this->redirectToRoute($route, $params);
    }
}
