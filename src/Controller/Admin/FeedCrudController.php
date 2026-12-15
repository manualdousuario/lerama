<?php

namespace App\Controller\Admin;

use App\Cache\SwrCache;
use App\Entity\Feed;
use App\Enum\FeedStatus;
use App\Enum\FeedType;
use App\Mailer\AdminNotifier;
use App\Repository\CategoryRepository;
use App\Repository\FeedRepository;
use App\Repository\TagRepository;
use App\Service\FeedSlugService;
use App\Service\FeedTaxonomyService;
use App\Service\FeedTypeDetector;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @extends AbstractCrudController<Feed>
 */
#[AdminRoute('/feeds', name: 'feeds')]
final class FeedCrudController extends AbstractCrudController
{
    /**
     * @param list<string> $languages
     */
    public function __construct(
        private readonly FeedSlugService $slugs,
        private readonly FeedTypeDetector $detector,
        private readonly AdminNotifier $notifier,
        private readonly array $languages,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Feed::class;
    }

    public function createEntity(string $entityFqcn): Feed
    {
        return (new Feed())->setLanguage('pt_BR');
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle(Crud::PAGE_INDEX, 'admin.feeds.title')
            ->setPageTitle(Crud::PAGE_NEW, 'admin.feed_form.add_title')
            ->setPageTitle(Crud::PAGE_EDIT, 'admin.feed_form.edit_title')
            ->setDefaultSort(['title' => 'ASC'])
            ->setPaginatorPageSize(50)
            ->setSearchFields(['title', 'feedUrl', 'siteUrl'])
            ->askConfirmationOnBatchActions(false);
    }

    public function configureActions(Actions $actions): Actions
    {
        $confirm = static fn (Action $action) => $action->askConfirmation('admin.feeds.delete_confirm');

        return $actions
            ->disable(Action::DETAIL)
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER)
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action) => $action->setLabel('admin.feeds.add_new'))
            ->update(Crud::PAGE_INDEX, Action::DELETE, $confirm)
            ->update(Crud::PAGE_INDEX, Action::BATCH_DELETE, $confirm)
            ->addBatchAction(Action::new('bulkStatus', 'admin.feeds.bulk_status', 'fa fa-circle-check')->linkToCrudAction('bulkStatus'))
            ->addBatchAction(Action::new('bulkCategories', 'admin.feeds.bulk_categories', 'fa fa-folder')->linkToCrudAction('bulkCategories'))
            ->addBatchAction(Action::new('bulkTags', 'admin.feeds.bulk_tags', 'fa fa-tags')->linkToCrudAction('bulkTags'));
    }

    public function configureFilters(Filters $filters): Filters
    {
        $statuses = [];
        foreach (FeedStatus::cases() as $status) {
            $statuses['status.'.$status->value] = $status->value;
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'common.status')->setChoices($statuses))
            ->add(BooleanFilter::new('shuffle', 'feeds.shuffle'))
            ->add(DateTimeFilter::new('webringSeenAt', 'admin.feed_form.webring_seen_at'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_INDEX === $pageName) {
            return [
                TextField::new('title', 'feeds.feed')->setTemplatePath('admin/field/feed_title.html.twig'),
                IntegerField::new('itemCount', 'feeds.items'),
                ChoiceField::new('status', 'common.status')->setTemplatePath('admin/field/feed_status.html.twig'),
                BooleanField::new('shuffle', 'feeds.shuffle'),
                DateTimeField::new('lastChecked', 'feeds.verification'),
                DateTimeField::new('webringSeenAt', 'admin.feed_form.webring_seen_at'),
            ];
        }

        return [
            TextField::new('title', 'suggest.form.title')->setColumns(12),
            UrlField::new('siteUrl', 'admin.feed_form.site_url')->setColumns(6)->setFormTypeOption('attr.placeholder', 'https://exemplo.com'),
            UrlField::new('feedUrl', 'admin.feed_form.feed_url')->setColumns(6)->setFormTypeOption('attr.placeholder', 'https://exemplo.com/feed.xml'),
            ChoiceField::new('language', 'common.language')->setColumns(6)->setRequired(true)
                ->setChoices(array_combine(array_map(static fn (string $code): string => 'lang.'.$code, $this->languages), $this->languages)),
            ChoiceField::new('feedType', 'admin.feed_form.feed_type')->setColumns(6)->setRequired(false)
                ->setHelp('admin.feed_form.feed_type_help')
                ->setFormTypeOption('choice_label', static fn (FeedType $type): string => strtoupper($type->value))
                ->setFormTypeOption('placeholder', 'admin.feed_form.auto_detect'),
            ChoiceField::new('status', 'common.status')->setColumns(6)->setRequired(true)->hideWhenCreating(),
            BooleanField::new('proxyOnly', 'admin.feed_form.proxy_only')->setColumns(12),
            BooleanField::new('shuffle', 'admin.feed_form.shuffle')->setColumns(12),
            AssociationField::new('categories', 'admin.feed_form.categories')->setColumns(6)->setFormTypeOption('by_reference', false),
            AssociationField::new('tags', 'admin.feed_form.tags')->setColumns(6)->setFormTypeOption('by_reference', false),
        ];
    }

    /**
     * @param Feed $entityInstance
     */
    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $entityInstance
            ->setSlug($this->slugs->generateForFeed($entityInstance->getSiteUrl()))
            ->setStatus(FeedStatus::Online);

        if (null === $entityInstance->getFeedType()) {
            $entityInstance->setFeedType(FeedType::tryFrom((string) $this->detector->detectType($entityInstance->getFeedUrl())) ?? FeedType::Rss2);
        }

        parent::persistEntity($entityManager, $entityInstance);

        $this->notifier->feedRegistered($entityInstance);
    }

    /**
     * @param Feed $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $before = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);

        // O slug faz parte do endereço público /feeds/{slug}: só muda com o site.
        if ($before['siteUrl'] !== $entityInstance->getSiteUrl()) {
            $entityInstance->setSlug($this->slugs->generateForFeed($entityInstance->getSiteUrl(), $entityInstance->getId()));
        }

        // Tipo em branco significa manter o atual.
        if (null === $entityInstance->getFeedType()) {
            $entityInstance->setFeedType($before['feedType'] instanceof FeedType ? $before['feedType'] : FeedType::from($before['feedType']));
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    #[AdminRoute('/{entityId}/status', name: 'status', options: ['methods' => ['POST']])]
    public function changeStatus(#[MapEntity(id: 'entityId')] Feed $feed, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('admin-action', $request->request->getString('token'))) {
            throw $this->createAccessDeniedException();
        }

        $feed->setStatus(FeedStatus::tryFrom($request->request->getString('status')) ?? throw new BadRequestHttpException());
        $em->flush();

        return $this->redirect($request->headers->get('referer') ?? $this->generateUrl('admin_feeds_index'));
    }

    #[AdminRoute('/bulk-status', name: 'bulk_status', options: ['methods' => ['POST']])]
    public function bulkStatus(BatchActionDto $batch, Request $request, FeedRepository $feeds, SwrCache $cache): Response
    {
        $options = array_map(static fn (FeedStatus $status): array => ['id' => $status->value, 'name' => 'status.'.$status->value], FeedStatus::cases());

        return $this->bulk($batch, $request, 'status', $options, static function (array $feedIds, array $values) use ($feeds, $cache): void {
            $feeds->updateStatus($feedIds, FeedStatus::from($values[0]));
            $cache->clear();
        }, multiple: false);
    }

    #[AdminRoute('/bulk-categories', name: 'bulk_categories', options: ['methods' => ['POST']])]
    public function bulkCategories(BatchActionDto $batch, Request $request, CategoryRepository $categories, FeedTaxonomyService $taxonomy): Response
    {
        return $this->bulk($batch, $request, 'categories', $categories->findBy([], ['name' => 'ASC']), $taxonomy->replaceCategories(...));
    }

    #[AdminRoute('/bulk-tags', name: 'bulk_tags', options: ['methods' => ['POST']])]
    public function bulkTags(BatchActionDto $batch, Request $request, TagRepository $tags, FeedTaxonomyService $taxonomy): Response
    {
        return $this->bulk($batch, $request, 'tags', $tags->findBy([], ['name' => 'ASC']), $taxonomy->replaceTags(...));
    }

    /**
     * Duas etapas no mesmo endereço: a primeira pergunta o novo valor, a segunda
     * chega com ele em "values" e aplica.
     *
     * @param list<mixed>                                 $options
     * @param callable(list<int>, list<string|int>): void $apply
     */
    private function bulk(BatchActionDto $batch, Request $request, string $what, array $options, callable $apply, bool $multiple = true): Response
    {
        $name = 'bulk'.ucfirst($what);

        if (Feed::class !== $batch->getEntityFqcn() || !$this->isCsrfTokenValid('ea-batch-action-'.$name.'-'.Feed::class, $batch->getCsrfToken())) {
            throw $this->createAccessDeniedException();
        }

        $feedIds = array_map(intval(...), $batch->getEntityIds());
        $allowed = array_map(static fn (mixed $option): string => (string) (\is_array($option) ? $option['id'] : $option->getId()), $options);
        $values = array_values(array_intersect($request->request->all('values'), $allowed));

        if (!$feedIds || !$values) {
            return $this->render('admin/bulk_edit.html.twig', [
                'batch' => $batch,
                'what' => $what,
                'options' => $options,
                'multiple' => $multiple,
            ]);
        }

        $apply($feedIds, $multiple ? array_map(intval(...), $values) : $values);

        return $this->redirectToRoute('admin_feeds_index');
    }
}
