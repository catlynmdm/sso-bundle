<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Oidc;

/**
 * A login failure with a short machine reason (goes to the log) and a message people can act on.
 */
class OidcException extends \RuntimeException
{
    public function __construct(
        private readonly string $reason,
        string $userMessage,
        private readonly ?string $detail = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($userMessage, 0, $previous);
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getDetail(): ?string
    {
        return $this->detail;
    }
}
