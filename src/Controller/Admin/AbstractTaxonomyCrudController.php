<?php

namespace App\Controller\Admin;

use App\Entity\TaxonomyInterface;
use App\Support\Slugger;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Event\SubmitEvent;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;

/**
 * Categorias e tags: mesma tela, textos diferentes.
 *
 * @template T of TaxonomyInterface
 *
 * @extends AbstractCrudController<T>
 */
abstract class AbstractTaxonomyCrudController extends AbstractCrudController
{
    /**
     * @return array{title: string, new: string, edit: string, feeds: string, delete: string}
     */
    abstract protected function labels(): array;

    public function configureCrud(Crud $crud): Crud
    {
        $labels = $this->labels();

        return $crud
            ->setPageTitle(Crud::PAGE_INDEX, $labels['title'])
            ->setPageTitle(Crud::PAGE_NEW, $labels['new'])
            ->setPageTitle(Crud::PAGE_EDIT, $labels['edit'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'slug'])
            ->askConfirmationOnBatchActions($labels['delete']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $labels = $this->labels();

        return $actions
            ->disable(Action::DETAIL)
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER)
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action) => $action->setLabel($labels['new']))
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action) => $action->askConfirmation($labels['delete']));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'common.name');
        yield TextField::new('slug', 'common.slug')
            ->setHelp(Crud::PAGE_INDEX === $pageName ? '' : 'admin.category_form.slug_help')
            ->setRequired(false);
        yield AssociationField::new('feeds', $this->labels()['feeds'])->onlyOnIndex();
        yield IntegerField::new('itemCount', 'feeds.items')->onlyOnIndex();
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->fillSlug(parent::createNewFormBuilder($entityDto, $formOptions, $context));
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->fillSlug(parent::createEditFormBuilder($entityDto, $formOptions, $context));
    }

    /**
     * Antes da validação, para o slug gerado também ter de ser único.
     */
    private function fillSlug(FormBuilderInterface $builder): FormBuilderInterface
    {
        return $builder->addEventListener(FormEvents::SUBMIT, static function (SubmitEvent $event): void {
            $taxonomy = $event->getData();

            if ($taxonomy instanceof TaxonomyInterface && '' === $taxonomy->getSlug()) {
                $taxonomy->setSlug(Slugger::slug($taxonomy->getName()));
            }
        });
    }
}
