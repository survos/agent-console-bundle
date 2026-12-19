<?php

declare(strict_types=1);

namespace Survos\AgentConsoleBundle;

use Survos\Kit\AbstractSurvosBundle;
use Survos\Kit\Routing\ConfigurableRoutesInterface;
use Survos\Kit\SurvosKitBundle;
use Survos\Kit\Traits\HasConfigurableRoutes;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Attribute\RequiredBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

#[RequiredBundle(SurvosKitBundle::class)]
// Symfony\Component\HttpKernel\Bundle\Bundle <-- Flex auto-registration marker
final class SurvosAgentConsoleBundle extends AbstractSurvosBundle implements ConfigurableRoutesInterface
{
    use HasConfigurableRoutes;

    public function configure(DefinitionConfigurator $definition): void
    {
        $this->addRouteOptions($definition->rootNode()->children(), '/agent-console');
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        parent::loadExtension($config, $container, $builder);
        $container->services()->set(DecisionStore::class)->arg('$directory', '%kernel.project_dir%/var/agent-console');
    }
}
