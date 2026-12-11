<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Controller;

use Catlyn\SsoBundle\Log\LoginLogRepository;
use Catlyn\SsoBundle\Oidc\Discovery;
use Catlyn\SsoBundle\Oidc\OidcException;
use Catlyn\SsoBundle\Platform\AdminSession;
use Catlyn\SsoBundle\Platform\UserGateway;
use Catlyn\SsoBundle\Provider\IdentityRepository;
use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\ProviderRepository;
use Catlyn\SsoBundle\Provider\ProviderType;
use Catlyn\SsoBundle\Settings\ProviderForm;
use Catlyn\SsoBundle\SsoConfig;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/catlyn/settings/sso', name: 'catlyn_sso_settings_')]
final class ProviderSettingsController extends AbstractSettingsController
{
    public function __construct(
        AdminSession $adminSession,
        UserGateway $users,
        SsoConfig $config,
        CsrfTokenManagerInterface $csrf,
        private readonly ProviderRepository $providers,
        private readonly IdentityRepository $identities,
        private readonly LoginLogRepository $logs,
        private readonly ProviderForm $form,
        private readonly Discovery $discovery,
    ) {
        parent::__construct($adminSession, $users, $config, $csrf);
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }

        $providers = $this->providers->findAll();
        $usage = $this->logs->lastSuccessByProvider();
        $linked = [];
        foreach ($providers as $p) {
            $linked[$p->getSlug()] = $this->identities->countByProvider((int) $p->getId());
        }

        return $this->render('@CatlynSso/settings/providers.html.twig', $this->base($request, 'providers') + [
            'providers' => $providers,
            'usage' => $usage,
            'linked' => $linked,
            'stats' => $this->logs->stats(new \DateTimeImmutable('-30 days')),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }

        $preset = (string) $request->get('preset', '');
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->checkCsrf($request);
            if (!in_array($preset, Provider::PRESETS, true)) {
                $errors['preset'] = 'Choose where your users sign in.';
            } else {
                $type = $preset === 'entra' ? ProviderType::Entra : ProviderType::Oidc;
                $name = trim((string) $request->request->get('name', '')) ?: ($preset === 'entra' ? 'Microsoft' : Provider::presetLabel($preset));
                $provider = new Provider(null, '', $type, $preset, $name, '', sortOrder: $this->providers->nextSortOrder());
                $errors = $this->form->apply($provider, 1, $request->request, []);
                if ($errors === []) {
                    $provider->setSlug($this->providers->uniqueSlug($provider->getName()));
                    $provider->setWizardStep(2);
                    $this->providers->save($provider);

                    return $this->back($request, 'catlyn_sso_settings_step', ['id' => $provider->getId(), 'step' => 2]);
                }
            }
        }

        return $this->render('@CatlynSso/settings/wizard/step1.html.twig', $this->base($request, 'providers') + [
            'provider' => null,
            'preset' => $preset,
            'errors' => $errors,
            'input' => $request->request->all(),
            'step' => 1,
            'steps' => ProviderForm::STEPS,
        ]);
    }

    #[Route('/{id}/step/{step}', name: 'step', requirements: ['id' => '\d+', 'step' => '[1-4]'], methods: ['GET', 'POST'])]
    public function step(Request $request, int $id, int $step): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }
        $provider = $this->providers->find($id) ?? throw $this->createNotFoundException();
        $roles = $this->users->roles();
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->checkCsrf($request);
            $errors = $this->form->apply($provider, $step, $request->request, array_keys($roles));
            if ($errors === []) {
                $provider->setWizardStep(min(4, $step + 1));
                $this->providers->save($provider);
                $next = $request->request->get('_go') === 'back' ? max(1, $step - 1) : min(4, $step + 1);

                return $this->back($request, 'catlyn_sso_settings_step', ['id' => $id, 'step' => $next]);
            }
            if ($request->request->get('_go') === 'back') {
                // going back never blocks; drafts keep what was typed, live providers keep the last valid settings
                if (!$provider->isEnabled()) {
                    $this->providers->save($provider);
                }

                return $this->back($request, 'catlyn_sso_settings_step', ['id' => $id, 'step' => max(1, $step - 1)]);
            }
        }

        $redirectUri = $this->config->publicBaseUrl
            ? rtrim($this->config->publicBaseUrl, '/') . $this->generateUrl('catlyn_sso_callback', ['slug' => $provider->getSlug()])
            : $this->generateUrl('catlyn_sso_callback', ['slug' => $provider->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->render('@CatlynSso/settings/wizard/step' . $step . '.html.twig', $this->base($request, 'providers') + [
            'provider' => $provider,
            'preset' => $provider->getPreset(),
            'errors' => $errors,
            'input' => $request->request->all(),
            'step' => $step,
            'steps' => ProviderForm::STEPS,
            'roles' => $roles,
            'redirect_uri' => $redirectUri,
            'signed_out_uri' => $this->generateUrl('catlyn_sso_signed_out', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    #[Route('/discover', name: 'discover', methods: ['POST'])]
    public function discover(Request $request): JsonResponse
    {
        if ($this->guard($request, $this->config->settingsPermission)) {
            return new JsonResponse(['ok' => false, 'message' => 'Your session has ended. Reload the page and sign in again.'], 403);
        }
        $this->checkCsrf($request);

        $url = Discovery::normalizeDiscoveryUrl((string) $request->request->get('url', ''));
        try {
            $meta = $this->discovery->fetchMetadata($url);
        } catch (OidcException $e) {
            return new JsonResponse(['ok' => false, 'message' => $e->getMessage()]);
        }

        return new JsonResponse([
            'ok' => true,
            'url' => $url,
            'issuer' => $meta['issuer'],
            'pkce' => in_array('S256', $meta['code_challenge_methods_supported'] ?? [], true),
            'userinfo' => !empty($meta['userinfo_endpoint']),
            'logout' => !empty($meta['end_session_endpoint']),
            'claims' => array_slice($meta['claims_supported'] ?? [], 0, 40),
            'scopes' => array_slice($meta['scopes_supported'] ?? [], 0, 40),
        ]);
    }

    #[Route('/{id}/enable', name: 'enable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enable(Request $request, int $id): Response
    {
        return $this->toggle($request, $id, true);
    }

    #[Route('/{id}/disable', name: 'disable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function disable(Request $request, int $id): Response
    {
        return $this->toggle($request, $id, false);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }
        $this->checkCsrf($request);
        $provider = $this->providers->find($id) ?? throw $this->createNotFoundException();

        if (trim((string) $request->request->get('confirm_name')) !== $provider->getName()) {
            $this->addFlash('catlyn_sso_error', 'The name you typed did not match, so nothing was deleted.');

            return $this->back($request, 'catlyn_sso_settings_index');
        }

        $this->providers->delete($provider);
        $this->addFlash('catlyn_sso_success', sprintf('"%s" was deleted. Users it created stay in Catlyn and can still use their other sign-in options.', $provider->getName()));

        return $this->back($request, 'catlyn_sso_settings_index');
    }

    #[Route('/{id}/move/{direction}', name: 'move', requirements: ['id' => '\d+', 'direction' => 'up|down'], methods: ['POST'])]
    public function move(Request $request, int $id, string $direction): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }
        $this->checkCsrf($request);

        $all = $this->providers->findAll();
        $index = null;
        foreach ($all as $i => $p) {
            if ($p->getId() === $id) {
                $index = $i;
            }
        }
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if ($index !== null && isset($all[$swap])) {
            [$all[$index], $all[$swap]] = [$all[$swap], $all[$index]];
            foreach ($all as $i => $p) {
                $p->setSortOrder(($i + 1) * 10);
                $this->providers->save($p);
            }
        }

        return $this->back($request, 'catlyn_sso_settings_index');
    }

    private function toggle(Request $request, int $id, bool $enable): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }
        $this->checkCsrf($request);
        $provider = $this->providers->find($id) ?? throw $this->createNotFoundException();

        if ($enable && !$provider->isReadyForTest()) {
            $this->addFlash('catlyn_sso_error', 'Finish the Connect step before going live.');

            return $this->back($request, 'catlyn_sso_settings_step', ['id' => $id, 'step' => 2]);
        }

        $provider->setEnabled($enable);
        $provider->setWizardStep(4);
        $this->providers->save($provider);
        $this->addFlash('catlyn_sso_success', $enable
            ? sprintf('"%s" is live. People now see "%s" on the login page.', $provider->getName(), $provider->getButtonLabel())
            : sprintf('"%s" is turned off. Its button no longer shows on the login page.', $provider->getName()));

        return $this->back($request, 'catlyn_sso_settings_index');
    }
}
