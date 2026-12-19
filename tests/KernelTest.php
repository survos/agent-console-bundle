<?php

declare(strict_types=1);

namespace Survos\AgentConsoleBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\AgentConsoleBundle\DecisionStore;
use Survos\AgentConsoleBundle\SurvosAgentConsoleBundle;
use Survos\Kit\SurvosKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Kernel;

final class KernelTest extends TestCase
{
    public function testWebRequiresTablerButStoreWorksWithoutIt(): void
    {
        $kernel = new ReviewKernel('test', false);
        $root = $kernel->getProjectDir();
        try {
            $token = (new DecisionStore($root.'/var/agent-console'))->session('example');
            $request = Request::create('http://127.0.0.1/agent-console/'.$token.'/');
            $response = $kernel->handle($request, catch: false);
            self::assertSame(503, $response->getStatusCode());
            self::assertStringContainsString('survos/tabler-bundle', $response->getContent());
        } finally {
            $kernel->shutdown();
            (new Filesystem())->remove($root);
        }
    }
}

final class ReviewKernel extends Kernel
{
    use MicroKernelTrait;

    private string $root;

    public function getProjectDir(): string
    {
        return $this->root ??= sys_get_temp_dir().'/review-'.bin2hex(random_bytes(10));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SurvosKitBundle();
        yield new SurvosAgentConsoleBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'http_method_override' => false]);
    }
}
