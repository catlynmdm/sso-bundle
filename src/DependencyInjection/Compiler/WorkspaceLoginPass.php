<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\ExpressionLanguage\Expression;

/**
 * When the Catlyn workspace is installed, its login page gets a button for each live provider.
 * The workspace takes its buttons as a fixed list; providers live in the database, so the list
 * is worked out on each request instead.
 */
final class WorkspaceLoginPass implements CompilerPassInterface
{
    public const string CONTROLLER = 'Vezo\CatlynWorkspaceBundle\Controller\WorkspaceController';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::CONTROLLER) || !$container->hasParameter('catlyn_workspace.sso_buttons')) {
            return;
        }
        $prefix = $container->hasParameter('catlyn_workspace.route_prefix') ? "parameter('catlyn_workspace.route_prefix')" : "'/'";
        $buttons = new Expression(
            "service('Catlyn\\\\SsoBundle\\\\Platform\\\\WorkspaceButtons').merged(parameter('catlyn_workspace.sso_buttons'), " . $prefix . ')'
        );
        // the workspace binds the list to the controller's $ssoButtons argument: swap the bound value
        $definition = $container->getDefinition(self::CONTROLLER);
        foreach ($definition->getBindings() as $name => $binding) {
            if (str_ends_with((string) $name, '$ssoButtons') && $binding instanceof BoundArgument) {
                $values = $binding->getValues();
                $values[0] = $buttons;
                $binding->setValues($values);
            }
        }
    }
}
