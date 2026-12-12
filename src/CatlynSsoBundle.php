<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle;

use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;
use Catlyn\Extension\Bundle\Traits\PackageVersionTrait;
use Catlyn\SsoBundle\DependencyInjection\Compiler\WorkspaceLoginPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class CatlynSsoBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;
    use PackageVersionTrait;

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new WorkspaceLoginPass());
    }

    public function getNiceName(): string
    {
        return 'Catlyn SSO';
    }

    public function getDescription(): string
    {
        return 'Single sign-on with Microsoft Entra ID and OpenID Connect, role mapping and login logs.';
    }

    public function getComposerPackageName(): string
    {
        return 'catlyn/sso-bundle';
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlynsso/js/classic-admin.js'];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlynsso/css/classic-admin.css'];
    }

    public function getInstaller(): Installer
    {
        return $this->container->get(Installer::class);
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
