<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

final class MappingResult
{
    /**
     * @param int[] $roleIds
     * @param string[] $matchedValues
     */
    public function __construct(
        public readonly array $roleIds,
        public readonly bool $admin,
        public readonly array $matchedValues,
        public readonly bool $denied = false,
        public readonly bool $usedDefault = false,
    ) {
    }
}
