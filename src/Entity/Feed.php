<?php

namespace App\Entity;

use App\Enum\FeedStatus;
use App\Enum\FeedType;
use App\Repository\FeedRepository;
use App\Support\UrlValidator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * O estado de coleta (retry_count, etag, next_fetch_at...) é escrito por
 * App\Service\Feed\FeedProcessor direto no banco e aqui é somente leitura.
 */
#[ORM\Entity(repositoryClass: FeedRepository::class)]
#[ORM\Table(name: 'feeds')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('feedUrl')]
class Feed implements \Stringable
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(length: 512)]
    #[Assert\Sequentially([
        new Assert\NotBlank(),
        new Assert\Length(max: 512),
        new Assert\Url(requireTld: false),
        new Assert\Callback([self::class, 'validatePublicUrl'], payload: 'validation.feed_url_valid'),
    ])]
    private string $feedUrl = '';

    #[ORM\Column(length: 512)]
    #[Assert\Sequentially([
        new Assert\NotBlank(),
        new Assert\Length(max: 512),
        new Assert\Url(requireTld: false),
        new Assert\Callback([self::class, 'validatePublicUrl'], payload: 'validation.site_url_valid'),
    ])]
    private string $siteUrl = '';

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(enumType: FeedType::class)]
    private ?FeedType $feedType = null;

    #[ORM\Column(length: 5, nullable: true)]
    private ?string $language = null;

    #[ORM\Column(nullable: true, enumType: FeedStatus::class)]
    private ?FeedStatus $status = FeedStatus::Online;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 255)]
    private ?string $submitterEmail = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $proxyOnly = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $shuffle = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastChecked = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUpdated = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $pausedAt = null;

    /** Última vez que o script do webring rodou no site. Escrito por App\Service\Webring. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $webringSeenAt = null;

    /** Mantidos por App\Service\ItemCountService, nunca pelo ORM. */
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $itemCount = 0;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $visibleItemCount = 0;

    /** @var Collection<int, Category> */
    #[ORM\ManyToMany(targetEntity: Category::class, inversedBy: 'feeds')]
    #[ORM\JoinTable(name: 'feed_categories')]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending])]
    private Collection $categories;

    /** @var Collection<int, Tag> */
    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy: 'feeds')]
    #[ORM\JoinTable(name: 'feed_tags')]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending])]
    private Collection $tags;

    public function __construct()
    {
        $this->categories = new ArrayCollection();
        $this->tags = new ArrayCollection();
    }

    /**
     * Anti-SSRF: o servidor acessa estes endereços, então nada de rede interna.
     */
    public static function validatePublicUrl(mixed $url, ExecutionContextInterface $context, string $message): void
    {
        if (!UrlValidator::validate((string) $url)['valid']) {
            $context->buildViolation($message)
                ->setTranslationDomain('messages')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = (string) $title;

        return $this;
    }

    public function getFeedUrl(): string
    {
        return $this->feedUrl;
    }

    public function setFeedUrl(?string $feedUrl): static
    {
        $this->feedUrl = (string) $feedUrl;

        return $this;
    }

    public function getSiteUrl(): string
    {
        return $this->siteUrl;
    }

    public function setSiteUrl(?string $siteUrl): static
    {
        $this->siteUrl = (string) $siteUrl;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getFeedType(): ?FeedType
    {
        return $this->feedType;
    }

    public function setFeedType(?FeedType $feedType): static
    {
        $this->feedType = $feedType;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getStatus(): ?FeedStatus
    {
        return $this->status;
    }

    public function setStatus(?FeedStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSubmitterEmail(): ?string
    {
        return $this->submitterEmail;
    }

    public function setSubmitterEmail(?string $submitterEmail): static
    {
        $this->submitterEmail = $submitterEmail;

        return $this;
    }

    public function isProxyOnly(): bool
    {
        return $this->proxyOnly;
    }

    public function setProxyOnly(bool $proxyOnly): static
    {
        $this->proxyOnly = $proxyOnly;

        return $this;
    }

    public function isShuffle(): bool
    {
        return $this->shuffle;
    }

    public function setShuffle(bool $shuffle): static
    {
        $this->shuffle = $shuffle;

        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getLastChecked(): ?\DateTimeImmutable
    {
        return $this->lastChecked;
    }

    public function getLastUpdated(): ?\DateTimeImmutable
    {
        return $this->lastUpdated;
    }

    public function getPausedAt(): ?\DateTimeImmutable
    {
        return $this->pausedAt;
    }

    public function getWebringSeenAt(): ?\DateTimeImmutable
    {
        return $this->webringSeenAt;
    }

    public function getItemCount(): int
    {
        return $this->itemCount;
    }

    public function getVisibleItemCount(): int
    {
        return $this->visibleItemCount;
    }

    /**
     * @return Collection<int, Category>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }

    public function addCategory(Category $category): static
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
        }

        return $this;
    }

    public function removeCategory(Category $category): static
    {
        $this->categories->removeElement($category);

        return $this;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
