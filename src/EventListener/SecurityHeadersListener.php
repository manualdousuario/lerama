<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener(priority: -100)]
final class SecurityHeadersListener
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headers = $event->getResponse()->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-XSS-Protection', '1; mode=block');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // /shuffle mostra sites externos em um iframe.
        $frameSrc = '/shuffle' === rtrim($request->getPathInfo(), '/') ? "'self' https: http:" : "'self'";

        $headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' https: 'unsafe-inline' 'unsafe-eval'; "
            ."style-src 'self' https: 'unsafe-inline'; img-src 'self' data: https: http:; "
            ."font-src 'self' https: data:; connect-src 'self' https:; "
            ."frame-src {$frameSrc}; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        );

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }
}
