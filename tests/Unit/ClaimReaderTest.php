<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Provisioning\ClaimReader;
use PHPUnit\Framework\TestCase;

final class ClaimReaderTest extends TestCase
{
    public function testReadsNestedPaths(): void
    {
        $claims = ['realm_access' => ['roles' => ['editor', 'viewer']], 'email' => 'a@b.c'];

        self::assertSame(['editor', 'viewer'], ClaimReader::list($claims, 'realm_access.roles'));
        self::assertSame('a@b.c', ClaimReader::string($claims, 'email'));
        self::assertNull(ClaimReader::string($claims, 'missing'));
    }

    public function testPrefersExactKeyWithDots(): void
    {
        $claims = ['https://example.com/groups' => ['a'], 'a' => ['b' => 'nested']];

        self::assertSame(['a'], ClaimReader::list($claims, 'https://example.com/groups'));
        self::assertSame('nested', ClaimReader::string($claims, 'a.b'));
    }

    public function testSplitsCommaSeparatedStringButKeepsSpaces(): void
    {
        self::assertSame(['Catlyn Editors', 'Viewers'], ClaimReader::list(['g' => 'Catlyn Editors, Viewers'], 'g'));
    }

    public function testFlattensAndDeduplicates(): void
    {
        self::assertSame(['a', 'b'], ClaimReader::list(['g' => ['a', ['b', 'a'], '']], 'g'));
    }
}
