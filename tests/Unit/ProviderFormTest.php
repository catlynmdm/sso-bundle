<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Provider\Provider;
use Catlyn\SsoBundle\Provider\ProviderType;
use Catlyn\SsoBundle\Provider\SecretResolver;
use Catlyn\SsoBundle\Security\SecretBox;
use Catlyn\SsoBundle\Settings\ProviderForm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class ProviderFormTest extends TestCase
{
    private SecretBox $box;
    private ProviderForm $form;

    protected function setUp(): void
    {
        $this->box = new SecretBox(SecretBox::generateKey(), 'x');
        $this->form = new ProviderForm(new SecretResolver($this->box));
    }

    private function entra(): Provider
    {
        return new Provider(1, 'ms', ProviderType::Entra, 'entra', 'Microsoft', '');
    }

    public function testConnectStepStoresEncryptedSecret(): void
    {
        $p = $this->entra();
        $errors = $this->form->apply($p, 2, new InputBag([
            'tenant' => '72f988bf-86f1-41af-91ab-2d7cd011db47',
            'client_id' => 'app-id',
            'secret_source' => 'stored',
            'client_secret' => 'top-secret',
            'use_pkce' => '1',
        ]), []);

        self::assertSame([], $errors);
        self::assertTrue($p->hasStoredSecret());
        self::assertStringNotContainsString('top-secret', (string) $p->getEncryptedSecret());
        self::assertSame('top-secret', $this->box->decrypt((string) $p->getEncryptedSecret()));
        self::assertTrue($p->isReadyForTest());
    }

    public function testMultiTenantNeedsAllowList(): void
    {
        $p = $this->entra();
        $errors = $this->form->apply($p, 2, new InputBag(['tenant' => 'organizations', 'client_id' => 'a', 'client_secret' => 's']), []);

        self::assertArrayHasKey('allowed_tenants', $errors);
    }

    public function testRejectsHttpDiscoveryUrl(): void
    {
        $p = new Provider(2, 'kc', ProviderType::Oidc, 'keycloak', 'Keycloak', '');
        $errors = $this->form->apply($p, 2, new InputBag(['discovery_url' => 'http://idp.example.com/realms/x', 'client_id' => 'a', 'client_secret' => 's']), []);

        self::assertArrayHasKey('discovery_url', $errors);
        self::assertSame('http://idp.example.com/realms/x/.well-known/openid-configuration', $p->get('discovery_url'));
    }

    public function testRejectsExternalAfterLoginPath(): void
    {
        $p = $this->entra();
        $errors = $this->form->apply($p, 2, new InputBag(['tenant' => 'contoso.com', 'client_id' => 'a', 'client_secret' => 's', 'after_login_path' => '//evil.example']), []);

        self::assertArrayHasKey('after_login_path', $errors);
    }

    public function testUsersStepBuildsRules(): void
    {
        $p = $this->entra();
        $errors = $this->form->apply($p, 3, new InputBag([
            'jit' => '1',
            'deny_without_match' => '1',
            'rule_value' => ['Catlyn.Editor', '', 'Catlyn.Viewer'],
            'rule_role' => ['5', '0', '6'],
            'allowed_domains' => "@Contoso.com\nfabrikam.com",
        ]), [5, 6]);

        self::assertSame([], $errors);
        self::assertSame([['value' => 'Catlyn.Editor', 'role_id' => 5], ['value' => 'Catlyn.Viewer', 'role_id' => 6]], $p->get('roles.rules'));
        self::assertSame(['contoso.com', 'fabrikam.com'], $p->get('provisioning.allowed_domains'));
    }

    public function testUsersStepRefusesSetupNobodyCanUse(): void
    {
        $errors = $this->form->apply($this->entra(), 3, new InputBag(['deny_without_match' => '1']), [5]);

        self::assertArrayHasKey('rules', $errors);
    }

    public function testUnknownRoleIsRejected(): void
    {
        $errors = $this->form->apply($this->entra(), 3, new InputBag(['rule_value' => ['x'], 'rule_role' => ['99']]), [5]);

        self::assertArrayHasKey('rules', $errors);
    }
}
