<?php

namespace App\Controller;

use App\Repository\FeedRepository;
use App\Service\Catalog;
use App\Service\FeedListing;
use App\Service\FeedOutput;
use App\Service\ItemListing;
use App\Support\QueryParams;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FeedController extends AbstractController
{
    #[Route('/feeds', name: 'feeds', methods: 'GET')]
    #[Route('/feeds/page/{page}', name: 'feeds_page', requirements: ['page' => '\d+'], methods: 'GET')]
    public function index(Request $request, FeedListing $feeds, Catalog $catalog, int $page = 1): Response
    {
        $page = max(1, $page);
        $params = QueryParams::all($request);
        $category = $params['category'] ?? null;
        $tag = $params['tag'] ?? null;

        return $this->render('feeds.html.twig', [
            'feeds' => $feeds->page($category, $tag, $page),
            'categories' => $catalog->categories(),
            'tags' => $catalog->tags(),
            'selected_category' => $category,
            'selected_tag' => $tag,
            'pagination' => [
                'current' => $page,
                'total' => (int) ceil($feeds->count($category, $tag, $page) / FeedListing::PER_PAGE),
                'base_url' => '/feeds/page/',
            ],
            'query_string' => HomeController::queryString(['category' => $category, 'tag' => $tag]),
        ]);
    }

    #[Route('/feeds/{slug}', name: 'feeds.show', methods: 'GET')]
    #[Route('/feeds/{slug}/page/{page}', name: 'feeds.show_page', requirements: ['page' => '\d+'], methods: 'GET')]
    public function show(string $slug, FeedRepository $feeds, ItemListing $items, int $itemsPerPage, int $page = 1): Response
    {
        $feed = $feeds->findOneBy(['slug' => $slug]);

        if (null === $feed) {
            return $this->redirectToRoute('feeds');
        }

        $page = max(1, $page);
        $baseUrl = '/feeds/'.urlencode($slug).'/page/';
        $totalPages = (int) ceil($items->countOfFeed($feed->getId(), $page) / $itemsPerPage);

        if ($page > $totalPages && $totalPages > 0) {
            return $this->redirect($baseUrl.$totalPages);
        }

        return $this->render('feed_items.html.twig', [
            'feed' => $feed,
            'items' => $items->ofFeed($feed->getId(), $page),
            'pagination' => ['current' => $page, 'total' => $totalPages, 'base_url' => $baseUrl],
        ]);
    }

    #[Route('/feed-builder', name: 'feed-builder', methods: 'GET')]
    public function feedBuilder(): Response
    {
        return $this->render('feed_builder.html.twig');
    }

    #[Route('/suggest-feed', name: 'suggest-feed', methods: 'GET')]
    public function suggest(): Response
    {
        return $this->render('suggest_feed.html.twig');
    }

    #[Route('/feed', name: 'feed', methods: 'GET')]
    #[Route('/feed/rss', name: 'feed.rss', methods: 'GET')]
    public function rss(Request $request, FeedOutput $output): Response
    {
        return new Response($output->rss(QueryParams::all($request)), headers: ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    #[Route('/feed/json', name: 'feed.json', methods: 'GET')]
    public function jsonFeed(Request $request, FeedOutput $output): Response
    {
        // Sem opções de escape: é o formato que os consumidores já recebem.
        return (new JsonResponse())->setEncodingOptions(0)->setData($output->json(QueryParams::all($request)));
    }
}
