<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Controller;

use Catlyn\SsoBundle\Log\LogFilter;
use Catlyn\SsoBundle\Log\LoginLogRepository;
use Catlyn\SsoBundle\Platform\AdminSession;
use Catlyn\SsoBundle\Platform\UserGateway;
use Catlyn\SsoBundle\Settings\SettingsStore;
use Catlyn\SsoBundle\SsoConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/catlyn/settings/sso', name: 'catlyn_sso_settings_')]
final class LogSettingsController extends AbstractSettingsController
{
    private const PER_PAGE = 50;

    public function __construct(
        AdminSession $adminSession,
        UserGateway $users,
        SsoConfig $config,
        CsrfTokenManagerInterface $csrf,
        private readonly LoginLogRepository $logs,
        private readonly SettingsStore $settings,
    ) {
        parent::__construct($adminSession, $users, $config, $csrf);
    }

    #[Route('/logs', name: 'logs', methods: ['GET'])]
    public function logs(Request $request): Response
    {
        if ($denied = $this->guard($request, $this->config->logsPermission)) {
            return $denied;
        }

        $filter = LogFilter::fromRequest($request);
        $page = max(1, $request->query->getInt('page', 1));
        $result = $this->logs->search($filter, $page, self::PER_PAGE);

        return $this->render('@CatlynSso/settings/logs.html.twig', $this->base($request, 'logs') + [
            'filter' => $filter,
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'providers' => $this->logs->knownProviders(),
            'stats' => $this->logs->stats(new \DateTimeImmutable('-24 hours')),
            'retention_days' => (int) $this->settings->get('log_retention_days'),
        ]);
    }

    #[Route('/logs/export.csv', name: 'logs_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        if ($denied = $this->guard($request, $this->config->logsPermission)) {
            return $denied;
        }
        $filter = LogFilter::fromRequest($request);
        $rows = $this->logs->iterate($filter);

        $response = new StreamedResponse(static function () use ($rows) {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['Time (UTC)', 'Event', 'Method', 'Result', 'Username', 'User ID', 'Provider', 'Reason', 'Detail', 'IP address', 'User agent']);
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'csvSafe'], [
                    $row['created_at'], $row['event'], $row['method'], $row['success'] ? 'success' : 'failed',
                    $row['username'], $row['user_id'], $row['provider'], $row['reason'], $row['detail'], $row['ip'], $row['user_agent'],
                ]));
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="catlyn-login-log-' . date('Y-m-d') . '.csv"');

        return $response;
    }

    #[Route('/preferences', name: 'preferences', methods: ['GET', 'POST'])]
    public function preferences(Request $request): Response
    {
        if ($denied = $this->guard($request, $this->config->settingsPermission)) {
            return $denied;
        }
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->checkCsrf($request);
            $days = $request->request->getInt('log_retention_days');
            if ($days < 7 || $days > 3650) {
                $errors['log_retention_days'] = 'Keep logs for between 7 and 3650 days.';
            }
            if ($errors === []) {
                $this->settings->save([
                    'log_retention_days' => $days,
                    'log_password_logins' => $request->request->getBoolean('log_password_logins'),
                    'show_on_classic_login' => $request->request->getBoolean('show_on_classic_login'),
                ]);
                $this->addFlash('catlyn_sso_success', 'Preferences saved.');

                return $this->back($request, 'catlyn_sso_settings_preferences');
            }
        }

        return $this->render('@CatlynSso/settings/preferences.html.twig', $this->base($request, 'preferences') + [
            'values' => $request->isMethod('POST') ? $request->request->all() + $this->settings->all() : $this->settings->all(),
            'errors' => $errors,
        ]);
    }

    /**
     * Stops spreadsheet formula injection from values like "=cmd()".
     */
    public static function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
