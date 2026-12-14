<?php

namespace App\Entity;

use Doctrine\Common\Collections\Collection;

/**
 * Categorias e tags: mesma estrutura, tabelas separadas.
 */
interface TaxonomyInterface
{
    public function getId(): ?int;

    public function getName(): string;

    public function setName(?string $name): static;

    public function getSlug(): string;

    public function setSlug(?string $slug): static;

    public function getItemCount(): int;

    /**
     * @return Collection<int, Feed>
     */
    public function getFeeds(): Collection;
}
