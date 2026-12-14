<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->redirectToRoute('admin_feed_items_index');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Lerama')
            ->setFaviconPath('/assets/favicon-96x96.png')
            // Atrás de um proxy sem X-Forwarded-Proto as URLs absolutas sairiam em http.
            ->generateRelativeUrls();
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addHtmlContentToHead('<style>:root{--color-primary:#0b5394}</style>');
    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->hideNullValues()
            ->showEntityActionsInlined();
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkTo(FeedItemCrudController::class, 'nav.articles', 'fa fa-newspaper');
        yield MenuItem::linkTo(FeedCrudController::class, 'nav.feeds', 'fa fa-rss');
        yield MenuItem::linkTo(CategoryCrudController::class, 'nav.categories', 'fa fa-folder');
        yield MenuItem::linkTo(TagCrudController::class, 'nav.topics', 'fa fa-tags');
        yield MenuItem::section();
        yield MenuItem::linkToUrl('nav.home', 'fa fa-arrow-up-right-from-square', '/')->setLinkTarget('_blank');
    }
}
