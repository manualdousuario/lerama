<?php

namespace App\Service;

/**
 * Filtros da página inicial.
 */
final readonly class ItemFilter
{
    public function __construct(
        public string $search = '',
        public ?int $feedId = null,
        public ?string $categorySlug = null,
        public ?string $tagSlug = null,
        public bool $latestPerFeed = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return '' === $this->search && !$this->feedId && !$this->categorySlug && !$this->tagSlug && !$this->latestPerFeed;
    }
}
