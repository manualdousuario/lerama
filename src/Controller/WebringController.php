<?php

namespace App\Controller;

use App\Service\Webring;
use App\Support\SiteMatcher;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class WebringController extends AbstractController
{
    public function __construct(
        private readonly Webring $webring,
        private readonly string $appUrl,
        #[Autowire('%lerama.webring.ttl_days%')]
        private readonly int $ttlDays,
    ) {
    }

    #[Route('/webring', name: 'webring', methods: 'GET')]
    public function index(): Response
    {
        return $this->render('webring/index.html.twig', [
            'members' => $this->webring->members(),
            'webring_ttl_days' => $this->ttlDays,
        ]);
    }

    /**
     * Chamado pelo public/webring.js no site do membro. O host vem do Origin
     * (ou do Referer), que o navegador preenche; ?page= sÃ³ ajuda a escolher
     * entre feeds do mesmo host.
     */
    #[Route('/webring/check', name: 'webring_check', methods: 'GET')]
    public function check(Request $request, #[Target('webring')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if (!$limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['error' => 'rate_limited'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer') ?: '';
        $page = $request->query->getString('page');
        $pageUrl = '' !== $page && null !== SiteMatcher::host($origin) && SiteMatcher::host($page) === SiteMatcher::host($origin) ? $page : $origin;

        $member = $this->webring->join($pageUrl);
        if (null === $member) {
            return $this->json(['error' => 'not_a_member', 'hub' => $this->absolute('webring')], Response::HTTP_NOT_FOUND);
        }

        $response = $this->json([
            'slug' => $member['slug'],
            'hub' => $this->absolute('webring'),
            'prev' => $this->absolute('webring_go', ['slug' => $member['slug'], 'direction' => 'prev']),
            'next' => $this->absolute('webring_go', ['slug' => $member['slug'], 'direction' => 'next']),
            'random' => $this->absolute('webring_go', ['slug' => $member['slug'], 'direction' => 'random']),
        ]);
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route('/webring/random', name: 'webring_random', methods: 'GET')]
    public function random(): RedirectResponse
    {
        return $this->noStore($this->redirect($this->webring->random() ?? $this->generateUrl('webring')));
    }

    #[Route('/webring/{slug}/{direction}', name: 'webring_go', requirements: ['slug' => '[a-zA-Z0-9\-_]+', 'direction' => 'prev|next|random'], methods: 'GET')]
    public function go(string $slug, string $direction): RedirectResponse
    {
        return $this->noStore($this->redirect($this->webring->target($slug, $direction) ?? $this->generateUrl('webring')));
    }

    /**
     * Todo o webring Ã© chamado de outros sites.
     */
    protected function json(mixed $data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        $response = parent::json($data, $status, $headers + ['Access-Control-Allow-Origin' => '*'], $context);
        $response->setVary('Origin');

        if (200 !== $status) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }

    /**
     * @param array<string, string> $params
     */
    private function absolute(string $route, array $params = []): string
    {
        return rtrim($this->appUrl, '/').$this->generateUrl($route, $params);
    }

    private function noStore(RedirectResponse $response): RedirectResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
