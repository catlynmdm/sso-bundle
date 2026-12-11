<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('catlyn_sso');

        $tree->getRootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('default_target_path')
                    ->info('Where people land after SSO login when no return path was given')
                    ->defaultValue('/admin')
                ->end()
                ->scalarNode('password_login_path')
                    ->info('Login page with the password form, used as the fallback link')
                    ->defaultValue('/admin/login')
                ->end()
                ->scalarNode('public_base_url')
                    ->info('Fixes the host used in redirect URIs, e.g. https://pim.example.com (useful behind proxies)')
                    ->defaultNull()
                ->end()
                ->scalarNode('encryption_key')
                    ->info('Base64 key for client secrets; generate with catlyn:sso:generate-key')
                    ->defaultValue('%env(default::CATLYN_SSO_ENCRYPTION_KEY)%')
                ->end()
                ->arrayNode('firewalls')
                    ->info('Firewall contexts that SSO signs in to and whose logins are logged')
                    ->scalarPrototype()->end()
                    ->defaultValue(['catlyn_admin'])
                ->end()
                ->scalarNode('layout')
                    ->info('Twig layout the settings pages extend; point it to your UI shell to embed them')
                    ->defaultValue('@CatlynSso/layout/base.html.twig')
                ->end()
                ->scalarNode('settings_permission')->defaultValue('catlyn_sso_settings')->end()
                ->scalarNode('logs_permission')->defaultValue('catlyn_sso_logs')->end()
                ->booleanNode('classic_login_buttons')->defaultTrue()->end()
                ->integerNode('http_timeout')->defaultValue(10)->min(2)->max(60)->end()
            ->end();

        return $tree;
    }
}
