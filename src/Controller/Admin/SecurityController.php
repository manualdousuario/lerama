<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/admin/login', name: 'admin_login', methods: ['GET', 'POST'], priority: 10)]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('admin');
        }

        return $this->render('admin/login.html.twig', [
            'error' => $authentication->getLastAuthenticationError(),
            'last_username' => $authentication->getLastUsername(),
            'translation_domain' => 'messages',
            'favicon_path' => '/assets/favicon-96x96.png',
            'page_title' => 'Lerama',
            'csrf_token_intention' => 'authenticate',
            'target_path' => $this->generateUrl('admin'),
            'username_label' => 'admin.login.email',
            'remember_me_enabled' => true,
        ]);
    }

    #[Route('/admin/logout', name: 'admin_logout', methods: ['GET', 'POST'], priority: 10)]
    public function logout(): never
    {
        throw new \LogicException('Interceptado pelo firewall.');
    }
}
