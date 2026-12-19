<?php

declare(strict_types=1);

namespace Survos\AgentConsoleBundle\Controller;

use Survos\AgentConsoleBundle\DecisionStore;
use Survos\TablerBundle\SurvosTablerBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class ConsoleController
{
    public function __construct(
        private DecisionStore $store,
        private Environment $twig,
        #[Autowire('%kernel.project_dir%/assets/vendor/@hotwired/stimulus/stimulus.index.js')]
        private string $stimulus,
        #[Autowire('%kernel.project_dir%/assets/vendor/@tabler/core/dist/css/tabler.min.css')]
        private string $tabler,
        #[Autowire('%kernel.bundles%')]
        private array $bundles,
    ) {
    }

    #[Route('/{token}/{resource}', name: 'survos_agent_console', requirements: ['token' => '[0-9a-f]{48}', 'resource' => '[a-z0-9.-]*'], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $token, string $resource = ''): Response
    {
        if ('127.0.0.1' !== $request->server->get('REMOTE_ADDR') || '127.0.0.1' !== $request->getHost() || false === $this->store->seen($token)) {
            return new Response('', 404);
        }
        if (!in_array(SurvosTablerBundle::class, $this->bundles, true) || !class_exists(SurvosTablerBundle::class) || !is_readable($this->tabler)) {
            return new Response('Agent Console web UI requires survos/tabler-bundle. Enable SurvosTablerBundle and install @tabler/core/dist/css/tabler.min.css via importmap.', 503, ['Content-Type' => 'text/plain']);
        }
        $response = $this->handle($request, $token, $resource);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; media-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'none'; base-uri 'none'");

        return $response;
    }

    private function handle(Request $request, string $token, string $resource): Response
    {
        if ('' === $resource && $request->isMethod('GET') && !str_ends_with($request->getPathInfo(), '/')) {
            return new RedirectResponse('./'.$token.'/');
        }
        if ($request->isMethod('POST')) {
            if ($request->headers->get('Origin') !== $request->getSchemeAndHttpHost() || 'application/json' !== $request->headers->get('Content-Type')) {
                return new Response('', 403);
            }
            if (!preg_match('/^(submit|cancel)-([0-9]+)$/D', $resource, $parts) || strlen($request->getContent()) > 65536) {
                return new Response('', 400);
            }
            try {
                $data = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
                if ('submit' === $parts[1] && !$data instanceof \stdClass) {
                    return new Response('', 422);
                }
                $ok = $this->store->resolve($token, (int) $parts[2], 'cancel' === $parts[1] ? null : (array) $data);

                return new Response('', $ok ? 204 : 409);
            } catch (\InvalidArgumentException|\JsonException) {
                return new Response('', 422);
            }
        }
        if (in_array($resource, ['', 'state'], true)) {
            $this->store->touch($token);
            if ('state' === $resource && $request->query->get('version') === $this->store->version($token)) {
                return new Response('', 204);
            }
            $snapshot = $this->store->snapshot($token);

            return new Response($this->twig->render('@SurvosAgentConsole/console.html.twig', $snapshot + ['fragment' => '' !== $resource]));
        }
        $base = dirname(__DIR__, 2).'/resources/';
        $asset = match ($resource) {
            'console.js' => [$base.'console.js', 'text/javascript'],
            'tabler.css' => [$this->tabler, 'text/css'],
            'console.css' => [$base.'console.css', 'text/css'],
            'stimulus.js' => [$this->stimulus, 'text/javascript'],
            default => null,
        };
        if (preg_match('/^([0-9]+)-file-([0-9]+)$/D', $resource, $parts)) {
            $row = $this->store->pending($token, (int) $parts[1]);
            $asset = json_decode($row['assets'] ?? '{}', true)['files'][$parts[2]] ?? null;
        }
        if (!$asset || !is_file($asset[0])) {
            return new Response('', 404);
        }

        return new BinaryFileResponse($asset[0], headers: ['Content-Type' => $asset[1]], public: false);
    }
}
