<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Security\ReturnPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReturnPathTest extends TestCase
{
    #[DataProvider('unsafe')]
    public function testRejectsOpenRedirects(?string $path): void
    {
        self::assertSame('/admin', ReturnPath::sanitize($path, '/admin'));
    }

    public static function unsafe(): iterable
    {
        yield [null];
        yield [''];
        yield ['https://evil.example'];
        yield ['//evil.example/x'];
        yield ['/\\evil.example'];
        yield ["/admin\r\nLocation: x"];
        yield ['javascript:alert(1)'];
    }

    public function testKeepsLocalPaths(): void
    {
        self::assertSame('/pim/products?id=4#top', ReturnPath::sanitize('/pim/products?id=4#top', '/admin'));
    }
}
