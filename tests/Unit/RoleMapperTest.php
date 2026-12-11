<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Provisioning\RoleMapper;
use PHPUnit\Framework\TestCase;

final class RoleMapperTest extends TestCase
{
    private const CONFIG = [
        'mode' => 'sync',
        'rules' => [
            ['value' => 'Catlyn.Editor', 'role_id' => 5],
            ['value' => 'catlyn-viewers', 'role_id' => 6],
        ],
        'admin_values' => [],
        'default_role_id' => null,
        'deny_without_match' => true,
    ];

    public function testMatchesIgnoringCase(): void
    {
        $result = (new RoleMapper())->map(['catlyn.editor', 'Other'], self::CONFIG);

        self::assertSame([5], $result->roleIds);
        self::assertSame(['Catlyn.Editor'], $result->matchedValues);
        self::assertFalse($result->denied);
    }

    public function testDeniesWithoutMatch(): void
    {
        $result = (new RoleMapper())->map(['Sales'], self::CONFIG);

        self::assertTrue($result->denied);
        self::assertSame([], $result->roleIds);
    }

    public function testFallsBackToDefaultRole(): void
    {
        $result = (new RoleMapper())->map([], ['default_role_id' => 9] + self::CONFIG);

        self::assertSame([9], $result->roleIds);
        self::assertTrue($result->usedDefault);
    }

    public function testAllowsSignInWithoutRolesWhenDenyIsOff(): void
    {
        $result = (new RoleMapper())->map([], ['deny_without_match' => false] + self::CONFIG);

        self::assertFalse($result->denied);
        self::assertSame([], $result->roleIds);
    }

    public function testSyncReplacesRolesAndKeepsUnmanagedAdminFlag(): void
    {
        $result = (new RoleMapper())->map(['catlyn-viewers'], self::CONFIG, [5, 7], true);

        self::assertSame([6], $result->roleIds);
        self::assertTrue($result->admin, 'admin flag is untouched when no admin values are configured');
    }

    public function testSyncRevokesAdminWhenAdminValuesAreManaged(): void
    {
        $config = ['admin_values' => ['Catlyn.Admin']] + self::CONFIG;
        $result = (new RoleMapper())->map(['Catlyn.Editor'], $config, [], true);

        self::assertFalse($result->admin);
    }

    public function testAdminValueGrantsAdminWithoutRoles(): void
    {
        $config = ['admin_values' => ['Catlyn.Admin']] + self::CONFIG;
        $result = (new RoleMapper())->map(['catlyn.admin'], $config);

        self::assertTrue($result->admin);
        self::assertFalse($result->denied);
    }

    public function testAddModeKeepsExistingRoles(): void
    {
        $result = (new RoleMapper())->map(['Catlyn.Editor'], ['mode' => 'add'] + self::CONFIG, [7, 5], false);

        self::assertSame([5, 7], $result->roleIds);
    }
}
