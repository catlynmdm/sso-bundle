<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\ConfigurableExtension;

final class CatlynSsoExtension extends ConfigurableExtension
{
    protected function loadInternal(array $mergedConfig, ContainerBuilder $container): void
    {
        // with the Catlyn workspace installed, a sign-in opens the workspace too
        $bundles = $container->hasParameter('kernel.bundles') ? (array) $container->getParameter('kernel.bundles') : [];
        if (isset($bundles['CatlynWorkspaceBundle']) && !in_array('catlyn_workspace', $mergedConfig['firewalls'], true)) {
            $mergedConfig['firewalls'][] = 'catlyn_workspace';
        }

        foreach ($mergedConfig as $key => $value) {
            $container->setParameter('catlyn_sso.' . $key, $value);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return 'catlyn_sso';
    }
}
