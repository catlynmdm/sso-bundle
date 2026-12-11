<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Log;

final class LoginLogEntry
{
    public function __construct(
        public readonly string $event,
        public readonly string $method,
        public readonly bool $success,
        public readonly ?string $username = null,
        public readonly ?int $userId = null,
        public readonly ?string $provider = null,
        public readonly ?string $reason = null,
        public readonly ?string $detail = null,
        public readonly ?string $ip = null,
        public readonly ?string $userAgent = null,
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }
}
