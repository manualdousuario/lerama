<?php

namespace App\Controller\Admin;

use App\Entity\Tag;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;

/**
 * @extends AbstractTaxonomyCrudController<Tag>
 */
#[AdminRoute('/tags', name: 'tags')]
final class TagCrudController extends AbstractTaxonomyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Tag::class;
    }

    protected function labels(): array
    {
        return [
            'title' => 'admin.tags.title',
            'new' => 'admin.tags.new',
            'edit' => 'admin.tag_form.edit_title',
            'feeds' => 'admin.tags.feeds',
            'delete' => 'admin.tags.delete_confirm',
        ];
    }
}
