<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\ProviderType;
use PHPUnit\Framework\TestCase;

final class ProviderTest extends TestCase
{
    public function testEntraDefaults(): void
    {
        $p = new Provider(null, 'ms', ProviderType::Entra, 'entra', 'Microsoft', '');
        $p->set('tenant', 'contoso.com');

        self::assertSame('https://login.microsoftonline.com/contoso.com/v2.0/.well-known/openid-configuration', $p->getDiscoveryUrl());
        self::assertSame('oid', $p->get('claims.subject'));
        self::assertSame('roles', $p->get('claims.groups'));
        self::assertSame('Sign in with Microsoft', $p->getButtonLabel());
        self::assertContains('openid', $p->getScopes());
    }

    public function testMultiTenantDetection(): void
    {
        $p = new Provider(null, 'ms', ProviderType::Entra, 'entra', 'Microsoft', '');
        $p->set('tenant', 'organizations');

        self::assertTrue($p->isMultiTenantEntra());
    }

    public function testNotReadyUntilConnected(): void
    {
        $p = new Provider(null, 'okta', ProviderType::Oidc, 'okta', 'Okta', '');
        self::assertFalse($p->isReadyForTest(), 'placeholder discovery URL is not enough');

        $p->set('discovery_url', 'https://acme.okta.com/.well-known/openid-configuration');
        $p->set('client_id', 'abc');
        $p->set('secret_source', 'env');
        $p->set('secret_env', 'OKTA_SECRET');
        self::assertTrue($p->isReadyForTest());
    }

    public function testOpenidScopeAlwaysIncluded(): void
    {
        $p = new Provider(null, 'g', ProviderType::Oidc, 'google', 'Google', '');
        $p->set('scopes', 'profile email');

        self::assertSame(['openid', 'profile', 'email'], $p->getScopes());
    }
}
