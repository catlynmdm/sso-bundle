<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Platform;

final class PlatformUser
{
    /**
     * @param int[] $roleIds
     */
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly ?string $email,
        public readonly ?string $firstName,
        public readonly ?string $lastName,
        public readonly bool $active,
        public readonly bool $admin,
        public readonly array $roleIds,
    ) {
    }

    public function displayName(): string
    {
        $name = trim(($this->firstName ?? '') . ' ' . ($this->lastName ?? ''));

        return $name !== '' ? $name : $this->username;
    }
}
