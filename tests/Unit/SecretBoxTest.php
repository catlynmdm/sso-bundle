<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testRoundTripWithConfiguredKey(): void
    {
        $box = new SecretBox(SecretBox::generateKey(), 'app-secret');
        $encrypted = $box->encrypt('s3cr3t~value');

        self::assertStringStartsWith('v1:', $encrypted);
        self::assertStringNotContainsString('s3cr3t', $encrypted);
        self::assertSame('s3cr3t~value', $box->decrypt($encrypted));
    }

    public function testFallsBackToAppSecret(): void
    {
        $a = new SecretBox(null, 'kernel-secret');
        $b = new SecretBox('', 'kernel-secret');

        self::assertSame('x', $b->decrypt($a->encrypt('x')));
    }

    public function testOtherKeyCannotDecrypt(): void
    {
        $encrypted = (new SecretBox(SecretBox::generateKey(), 'a'))->encrypt('x');

        $this->expectException(\RuntimeException::class);
        (new SecretBox(SecretBox::generateKey(), 'a'))->decrypt($encrypted);
    }

    public function testRejectsMalformedKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SecretBox('not-a-key', 'a');
    }
}
