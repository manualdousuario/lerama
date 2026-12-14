<?php

namespace App\Controller;

use App\Service\Catalog;
use App\Service\ItemFilter;
use App\Service\ItemListing;
use App\Support\QueryParams;
use App\Support\UrlValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    private const SLUG = '[a-zA-Z0-9\-_]+';

    public function __construct(
        private readonly ItemListing $items,
        private readonly Catalog $catalog,
        private readonly int $itemsPerPage,
    ) {
    }

    #[Route('/', name: 'home', methods: 'GET')]
    #[Route('/page/{page}', name: 'home_page', requirements: ['page' => '\d+'], methods: 'GET')]
    #[Route('/tag/{tag}', name: 'tag', requirements: ['tag' => self::SLUG], methods: 'GET')]
    #[Route('/tag/{tag}/page/{page}', name: 'tag_page', requirements: ['tag' => self::SLUG, 'page' => '\d+'], methods: 'GET')]
    #[Route('/category/{category}', name: 'category', requirements: ['category' => self::SLUG], methods: 'GET')]
    #[Route('/category/{category}/page/{page}', name: 'category_page', requirements: ['category' => self::SLUG, 'page' => '\d+'], methods: 'GET')]
    public function index(Request $request, int $page = 1, ?string $category = null, ?string $tag = null): Response
    {
        $params = QueryParams::all($request);

        // ?category=x e ?tag=x têm endereço próprio.
        if (null === $category && null === $tag) {
            foreach (['category', 'tag'] as $name) {
                if (!empty($params[$name])) {
                    $path = "/{$name}/".rawurlencode($params[$name]);
                    unset($params[$name]);

                    return $this->redirect($path.($params ? '?'.http_build_query($params) : ''), Response::HTTP_MOVED_PERMANENTLY);
                }
            }
        }

        $page = max(1, $page);
        $filter = new ItemFilter(
            search: $params['search'] ?? '',
            feedId: isset($params['feed']) ? (int) $params['feed'] : null,
            categorySlug: $category ?? $params['category'] ?? null,
            tagSlug: $tag ?? $params['tag'] ?? null,
            latestPerFeed: !empty($params['latest']),
        );

        $baseUrl = match (true) {
            null !== $category => "/category/{$category}/page/",
            null !== $tag => "/tag/{$tag}/page/",
            default => '/page/',
        };

        $totalPages = (int) ceil($this->items->homeCount($filter, $page) / $this->itemsPerPage);

        if ($page > $totalPages && $totalPages > 0) {
            unset($params['page']);

            return $this->redirect($baseUrl.$totalPages.($params ? '?'.http_build_query($params) : ''));
        }

        return $this->render('home.html.twig', [
            'items' => $this->items->home($filter, $page),
            'categories' => $this->catalog->categories(),
            'tags' => $this->catalog->tags(),
            'filter' => $filter,
            'pagination' => ['current' => $page, 'total' => $totalPages, 'base_url' => $baseUrl],
            'query_string' => self::queryString([
                'search' => $filter->search,
                'feed' => $filter->feedId,
                'category' => null === $category ? $filter->categorySlug : null,
                'tag' => null === $tag ? $filter->tagSlug : null,
                'latest' => $filter->latestPerFeed ? '1' : null,
            ]),
        ]);
    }

    #[Route('/categories', name: 'categories', methods: 'GET')]
    public function categories(): Response
    {
        return $this->render('categories_list.html.twig', ['categories' => $this->catalog->categories()]);
    }

    #[Route('/tags', name: 'tags', methods: 'GET')]
    public function tags(): Response
    {
        return $this->render('tags_list.html.twig', ['tags' => $this->catalog->tags()]);
    }

    #[Route('/random', name: 'random', methods: 'GET')]
    public function random(#[Autowire('%env(int:RANDOM_POST_DAYS)%')] int $randomPostDays): Response
    {
        $pool = $this->items->randomPool($randomPostDays);
        $url = $pool ? (string) $pool[array_rand($pool)] : '';

        return $this->redirect('' !== $url && UrlValidator::validateRedirectUrl($url) ? $url : '/');
    }

    #[Route('/shuffle', name: 'shuffle', methods: 'GET')]
    public function shuffle(Request $request): Response
    {
        $url = $this->catalog->shuffleUrl();

        if ('1' === $request->query->getString('ajax')) {
            return (new JsonResponse(headers: [
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]))->setEncodingOptions(0)->setData(['url' => $url]);
        }

        return $this->render('shuffle.html.twig', ['initial_url' => $url]);
    }

    #[Route('/up', name: 'health', methods: 'GET')]
    public function health(): Response
    {
        return new Response('OK', headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @param array<string, string|int|null> $params
     */
    public static function queryString(array $params): string
    {
        $params = array_filter($params);

        return $params ? '?'.http_build_query($params) : '';
    }
}
