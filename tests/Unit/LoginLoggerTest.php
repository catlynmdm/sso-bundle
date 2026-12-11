<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Log\LoginLogger;
use PHPUnit\Framework\TestCase;

final class LoginLoggerTest extends TestCase
{
    public function testScrubRemovesTokensAndSecrets(): void
    {
        $text = 'id_token=eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiIxIn0.c2ln code=abc123&client_secret=xyz password=hunter2 ok=1';
        $clean = LoginLogger::scrub($text);

        self::assertStringNotContainsString('eyJhbGci', $clean);
        self::assertStringNotContainsString('abc123', $clean);
        self::assertStringNotContainsString('xyz', $clean);
        self::assertStringNotContainsString('hunter2', $clean);
        self::assertStringContainsString('ok=1', $clean);
    }
}
