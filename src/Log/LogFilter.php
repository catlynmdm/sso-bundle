<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Log;

use Symfony\Component\HttpFoundation\Request;

final class LogFilter
{
    public function __construct(
        public readonly ?\DateTimeImmutable $from = null,
        public readonly ?\DateTimeImmutable $to = null,
        public readonly ?string $status = null,
        public readonly ?string $method = null,
        public readonly ?string $event = null,
        public readonly ?string $provider = null,
        public readonly ?string $query = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $date = static function (?string $value): ?\DateTimeImmutable {
            if (!$value || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }

            return \DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
        };
        $str = static fn (string $key): ?string => ($v = trim((string) $request->query->get($key, ''))) !== '' ? mb_substr($v, 0, 100) : null;

        return new self(
            from: $date($request->query->get('from')),
            to: $date($request->query->get('to')),
            status: $str('status'),
            method: $str('method'),
            event: $str('event'),
            provider: $str('provider'),
            query: $str('q'),
        );
    }

    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from?->format('Y-m-d'),
            'to' => $this->to?->format('Y-m-d'),
            'status' => $this->status,
            'method' => $this->method,
            'event' => $this->event,
            'provider' => $this->provider,
            'q' => $this->query,
        ], static fn ($v) => $v !== null && $v !== '');
    }

    public function isEmpty(): bool
    {
        return $this->toQuery() === [];
    }
}
