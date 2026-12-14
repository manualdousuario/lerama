<?php

namespace App\Controller\Admin;

use App\Entity\Category;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;

/**
 * @extends AbstractTaxonomyCrudController<Category>
 */
#[AdminRoute('/categories', name: 'categories')]
final class CategoryCrudController extends AbstractTaxonomyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    protected function labels(): array
    {
        return [
            'title' => 'admin.categories.title',
            'new' => 'admin.categories.new',
            'edit' => 'admin.category_form.edit_title',
            'feeds' => 'admin.categories.feeds',
            'delete' => 'admin.categories.delete_confirm',
        ];
    }
}
