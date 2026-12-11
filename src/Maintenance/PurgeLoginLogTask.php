<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Maintenance;

use Catlyn\SsoBundle\Log\LoginLogRepository;
use Catlyn\SsoBundle\Settings\SettingsStore;
use Catlyn\Maintenance\TaskInterface;

/**
 * Runs with the core maintenance job and removes log rows past the retention period.
 */
final class PurgeLoginLogTask implements TaskInterface
{
    public function __construct(
        private readonly LoginLogRepository $logs,
        private readonly SettingsStore $settings,
    ) {
    }

    public function execute(): void
    {
        $this->logs->purgeOlderThan((int) $this->settings->get('log_retention_days'));
    }
}
