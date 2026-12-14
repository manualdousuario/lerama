<?php

namespace App\Entity;

use App\Repository\TagRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: TagRepository::class)]
#[ORM\Table(name: 'tags')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug')]
class Tag implements TaxonomyInterface, \Stringable
{
    use TaxonomyTrait;
    use TimestampableTrait;

    /** @var Collection<int, Feed> */
    #[ORM\ManyToMany(targetEntity: Feed::class, mappedBy: 'tags')]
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
