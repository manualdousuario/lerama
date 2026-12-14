<?php

namespace App\Twig\Component;

use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Tag;
use App\Enum\FeedStatus;
use App\Enum\FeedType;
use App\Mailer\AdminNotifier;
use App\Repository\FeedRepository;
use App\Service\Catalog;
use App\Service\FeedSlugService;
use App\Service\FeedTypeDetector;
use App\Support\UrlValidator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;

#[AsLiveComponent]
final class SuggestFeedForm
{
    use DefaultActionTrait;

    private const DEFAULT_LANGUAGE = 'pt_BR';

    #[LiveProp(writable: true)]
    public string $title = '';

    #[LiveProp(writable: true)]
    public string $feedUrl = '';

    #[LiveProp(writable: true)]
    public string $siteUrl = '';

    #[LiveProp(writable: true)]
    public string $language = self::DEFAULT_LANGUAGE;

    #[LiveProp(writable: true)]
    public string $category = '';

    #[LiveProp(writable: true)]
    public string $tag = '';

    /** @var array<string, string> campo => mensagem já traduzida */
    public array $errors = [];

    public bool $sent = false;

    /**
     * @param list<string> $languages
     */
    public function __construct(
        private readonly Catalog $catalog,
        private readonly FeedRepository $feeds,
        private readonly FeedSlugService $slugs,
        private readonly FeedTypeDetector $detector,
        private readonly EntityManagerInterface $em,
        private readonly AdminNotifier $notifier,
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        private readonly RequestStack $requestStack,
        #[Target('suggest_feed')]
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly array $languages,
    ) {
    }

    #[PostMount]
    public function selectFirstCategory(): void
    {
        $this->category = (string) ($this->getCategories()[0]['id'] ?? '');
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

    /**
     * @return list<string>
     */
    public function getLanguages(): array
    {
        return $this->languages;
    }

    #[LiveAction]
    public function submit(): void
    {
        $ip = $this->requestStack->getCurrentRequest()?->getClientIp();

        if (!$this->limiter->create($ip)->consume()->isAccepted()) {
            $this->error('general', 'validation.too_many_attempts');

            return;
        }

        $this->title = trim($this->title);
        $this->feedUrl = trim($this->feedUrl);
        $this->siteUrl = trim($this->siteUrl);

        $this->validate();

        // O detector baixa a URL, então só roda com tudo já conferido.
        $type = $this->errors ? null : $this->detector->detectType($this->feedUrl);

        if ($this->errors) {
            return;
        }

        if (null === $type) {
            $this->error('feedUrl', 'error.feed_invalid');

            return;
        }

        if ($existing = $this->feeds->findOneBy(['feedUrl' => $this->feedUrl])) {
            $this->error('feedUrl', FeedStatus::Pending === $existing->getStatus() ? 'feed.already_pending' : 'feed.already_registered');

            return;
        }

        try {
            $feed = $this->save(FeedType::from($type));
        } catch (\Throwable $e) {
            $this->logger->error('Feed suggestion failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $this->error('general', 'error.suggestion_send');

            return;
        }

        $this->notifier->feedRegistered($feed);

        $this->title = $this->feedUrl = $this->siteUrl = $this->tag = '';
        $this->language = self::DEFAULT_LANGUAGE;
        $this->sent = true;
    }

    private function validate(): void
    {
        if ('' === $this->title) {
            $this->error('title', 'validation.title_required');
        } elseif (mb_strlen($this->title) < 3) {
            $this->error('title', 'validation.title_min_length');
        }

        if ('' === $this->feedUrl) {
            $this->error('feedUrl', 'validation.feed_url_required');
        } elseif (!$this->isPublicUrl($this->feedUrl)) {
            $this->error('feedUrl', 'validation.feed_url_valid');
        } elseif ($this->feedUrl === $this->siteUrl) {
            $this->error('feedUrl', 'suggest.form.feed_url_same_as_site');
        }

        if ('' === $this->siteUrl) {
            $this->error('siteUrl', 'validation.site_url_required');
        } elseif (!$this->isPublicUrl($this->siteUrl)) {
            $this->error('siteUrl', 'validation.site_url_valid');
        }

        if (!\in_array($this->language, $this->languages, true)) {
            $this->error('language', 'validation.language_invalid');
        }

        if ($this->getCategories() && !$this->find(Category::class, $this->category)) {
            $this->error('category', 'validation.category_required');
        }

        if ($this->getTags() && !$this->find(Tag::class, $this->tag)) {
            $this->error('tag', 'validation.tag_required');
        }
    }

    /**
     * Anti-SSRF: além do formato, recusa endereços da rede interna.
     */
    private function isPublicUrl(string $url): bool
    {
        return 0 === $this->validator->validate($url, new Url(requireTld: false))->count()
            && UrlValidator::validate($url)['valid'];
    }

    private function save(FeedType $type): Feed
    {
        $feed = (new Feed())
            ->setTitle($this->title)
            ->setFeedUrl($this->feedUrl)
            ->setSiteUrl($this->siteUrl)
            ->setSlug($this->slugs->generateForFeed($this->siteUrl))
            ->setLanguage($this->language)
            ->setFeedType($type)
            ->setStatus(FeedStatus::Pending);

        if ($category = $this->find(Category::class, $this->category)) {
            $feed->addCategory($category);
        }

        if ($tag = $this->find(Tag::class, $this->tag)) {
            $feed->addTag($tag);
        }

        $this->em->persist($feed);
        $this->em->flush();

        return $feed;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function find(string $class, string $id): ?object
    {
        return ctype_digit($id) ? $this->em->find($class, (int) $id) : null;
    }

    private function error(string $field, string $message): void
    {
        $this->errors[$field] = $this->translator->trans($message);
    }
}
