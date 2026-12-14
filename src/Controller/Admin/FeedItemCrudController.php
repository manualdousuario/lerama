<?php

namespace App\Controller\Admin;

use App\Entity\FeedItem;
use App\Service\ThumbnailService;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Os artigos vêm dos feeds: aqui só se lista, oculta e refaz a miniatura.
 *
 * @extends AbstractCrudController<FeedItem>
 */
#[AdminRoute('/feed-items', name: 'feed_items')]
final class FeedItemCrudController extends AbstractCrudController
{
    private const THUMBNAIL_SIZES = [[120, 60], [180, 100], [360, 200]];

    public static function getEntityFqcn(): string
    {
        return FeedItem::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle(Crud::PAGE_INDEX, 'admin.items.title')
            ->setDefaultSort(['publishedAt' => 'DESC'])
            ->setPaginatorPageSize(20)
            // Só liga a caixa de busca; a consulta está em createIndexQueryBuilder().
            ->setSearchFields(['title']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $refresh = Action::new('refreshThumbnail', 'admin.items.refresh_thumbnail', 'fa fa-image')
            ->linkToRoute('admin_feed_items_thumbnail', static fn (FeedItem $item): array => ['entityId' => $item->getId()])
            ->setTemplatePath('admin/action_post.html.twig')
            ->displayIf(static fn (FeedItem $item): bool => !empty($item->getImageUrl()));

        return $actions
            // EDIT fica: é por ele que o liga/desliga da listagem salva.
            ->disable(Action::NEW, Action::DELETE, Action::DETAIL)
            ->remove(Crud::PAGE_INDEX, Action::EDIT)
            ->add(Crud::PAGE_INDEX, $refresh);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('feed', 'admin.items.feed'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_INDEX !== $pageName) {
            return [BooleanField::new('isVisible', 'admin.items.show_item')];
        }

        return [
            TextField::new('imageUrl', 'admin.items.image')->setTemplatePath('admin/field/thumbnail.html.twig')->setSortable(false),
            TextField::new('title', 'suggest.form.title')->setTemplatePath('admin/field/item_title.html.twig')->setSortable(false),
            AssociationField::new('feed', 'admin.items.feed')->setSortProperty('title')->setTemplatePath('admin/field/plain.html.twig'),
            TextField::new('author', 'admin.items.author')->setTemplatePath('admin/field/item_author.html.twig')->setSortable(false),
            DateTimeField::new('publishedAt', 'admin.items.published'),
            BooleanField::new('isVisible', 'admin.items.show_item'),
        ];
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        // A busca usa o índice FULLTEXT; o LIKE do EasyAdmin leria a tabela inteira.
        $withoutQuery = new SearchDto(
            $searchDto->getRequest(),
            $searchDto->getSearchableProperties(),
            '',
            $searchDto->getDefaultSort(),
            $searchDto->getCustomSort(),
            $searchDto->getAppliedFilters(),
        );

        $query = parent::createIndexQueryBuilder($withoutQuery, $entityDto, $fields, $filters);

        if ('' !== $search = trim($searchDto->getQuery())) {
            $query->andWhere('MATCH_AGAINST(entity.title, entity.content, :search) > 0')->setParameter('search', $search);
        }

        return $query;
    }

    #[AdminRoute('/{entityId}/thumbnail', name: 'thumbnail', options: ['methods' => ['POST']])]
    public function refreshThumbnail(#[MapEntity(id: 'entityId')] FeedItem $item, Request $request, ThumbnailService $thumbnails): Response
    {
        if (!$this->isCsrfTokenValid('admin-action', $request->request->getString('token'))) {
            throw $this->createAccessDeniedException();
        }

        $ok = true;
        foreach (self::THUMBNAIL_SIZES as [$width, $height]) {
            $ok = $thumbnails->refresh((string) $item->getImageUrl(), $width, $height) && $ok;
        }

        $this->addFlash($ok ? 'success' : 'warning', $ok ? 'admin.items.thumbnail_refreshed' : 'admin.items.thumbnail_failed');

        return $this->redirect($request->headers->get('referer') ?? $this->generateUrl('admin_feed_items_index'));
    }
}
