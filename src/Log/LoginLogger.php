<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Log;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Writes login log rows. Never lets a logging problem break a login.
 */
final class LoginLogger
{
    public function __construct(
        private readonly LoginLogRepository $repository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function log(
        Request $request,
        string $event,
        string $method,
        bool $success,
        ?string $username = null,
        ?int $userId = null,
        ?string $provider = null,
        ?string $reason = null,
        ?string $detail = null,
    ): void {
        try {
            $this->repository->add(new LoginLogEntry(
                event: $event,
                method: $method,
                success: $success,
                username: $username,
                userId: $userId,
                provider: $provider,
                reason: $reason,
                detail: $detail !== null ? self::scrub($detail) : null,
                ip: $request->getClientIp(),
                userAgent: $request->headers->get('User-Agent'),
            ));
        } catch (\Throwable $e) {
            $this->logger->error('Catlyn SSO: could not write login log: ' . $e->getMessage());
        }
    }

    /**
     * Drops anything that looks like a token or secret before it reaches the log.
     */
    public static function scrub(string $text): string
    {
        $text = (string) preg_replace('/eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*/', '[jwt]', $text);

        return (string) preg_replace('/(code|token|secret|password|assertion)=([^&\s]+)/i', '$1=[hidden]', $text);
    }
}
