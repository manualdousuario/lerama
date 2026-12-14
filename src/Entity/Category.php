<?php

namespace App\Entity;

use App\Repository\CategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'categories')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug')]
class Category implements TaxonomyInterface, \Stringable
{
    use TaxonomyTrait;
    use TimestampableTrait;

    /** @var Collection<int, Feed> */
    #[ORM\ManyToMany(targetEntity: Feed::class, mappedBy: 'categories')]
    private Collection $feeds;

    public function __construct(string $name = '', string $slug = '')
    {
        $this->name = $name;
        $this->slug = $slug;
        $this->feeds = new ArrayCollection();
    }

    /**
     * @return Collection<int, Feed>
     */
    public function getFeeds(): Collection
    {
        return $this->feeds;
    }
}
