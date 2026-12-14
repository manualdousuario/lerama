<?php

namespace App\Twig\Component;

use App\Service\Catalog;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Monta o endereço de /feed/rss e /feed/json para as categorias e tags marcadas.
 */
#[AsLiveComponent]
final class FeedBuilder
{
    use DefaultActionTrait;

    /** @var list<string> */
    #[LiveProp(writable: true)]
    public array $selectedCategories = [];

    /** @var list<string> */
    #[LiveProp(writable: true)]
    public array $selectedTags = [];

    public function __construct(
        private readonly Catalog $catalog,
        private readonly string $appUrl,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCategories(): array
    {
        return $this->catalog->categories();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getTags(): array
    {
        return $this->catalog->tags();
    }

    public function getRssUrl(): string
    {
        return $this->buildUrl('/feed/rss');
    }

    public function getJsonUrl(): string
    {
        return $this->buildUrl('/feed/json');
    }

    private function buildUrl(string $path): string
    {
        $params = [];

        if ($categories = $this->selectedSlugs($this->getCategories(), $this->selectedCategories)) {
            $params[] = 'categories='.$categories;
        }

        if ($tags = $this->selectedSlugs($this->getTags(), $this->selectedTags)) {
            $params[] = 'tags='.$tags;
        }

        return rtrim($this->appUrl, '/').$path.($params ? '?'.implode('&', $params) : '');
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<string>               $selectedIds
     */
    private function selectedSlugs(array $items, array $selectedIds): string
    {
        return implode(',', array_column(
            array_filter($items, static fn (array $item): bool => \in_array($item['id'], $selectedIds, false)),
            'slug',
        ));
    }
}
