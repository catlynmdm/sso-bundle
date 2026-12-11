<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

final class ProvisionResult
{
    /**
     * @param string $how linked | matched_email | created
     * @param string[] $groups
     */
    public function __construct(
        public readonly ?int $userId,
        public readonly string $username,
        public readonly ?string $email,
        public readonly string $how,
        public readonly MappingResult $mapping,
        public readonly array $groups,
        public readonly string $subject,
    ) {
    }
}
