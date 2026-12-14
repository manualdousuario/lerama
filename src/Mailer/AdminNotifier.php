<?php

namespace App\Mailer;

use App\Entity\Feed;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Avisos por e-mail para ADMIN_EMAIL. Falha de envio vai para o log e nunca
 * interrompe quem chamou.
 */
final readonly class AdminNotifier
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private string $adminEmail,
        private string $smtpHost,
        #[Autowire('%env(SMTP_FROM_EMAIL)%')]
        private string $fromEmail,
        #[Autowire('%env(SMTP_FROM_NAME)%')]
        private string $fromName,
    ) {
    }

    public function feedRegistered(Feed $feed): void
    {
        $this->send($feed, 'mail.registered.subject', 'email/feed_registered.html.twig');
    }

    public function feedOffline(Feed $feed): void
    {
        $this->send($feed, 'mail.offline.subject', 'email/feed_offline.html.twig');
    }

    private function send(Feed $feed, string $subject, string $template): void
    {
        $subject = '[Lerama] '.$this->translator->trans($subject).': '.$feed->getTitle();

        if ('' === $this->adminEmail || '' === $this->smtpHost) {
            $this->logger->info('E-mail not sent, SMTP_HOST or ADMIN_EMAIL missing: {subject}', ['subject' => $subject]);

            return;
        }

        try {
            $this->mailer->send((new TemplatedEmail())
                ->from(new Address($this->fromEmail, $this->fromName))
                ->to($this->adminEmail)
                ->subject($subject)
                ->htmlTemplate($template)
                ->context(['feed' => $feed, 'now' => new \DateTimeImmutable()]));
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send "{subject}": {message}', ['subject' => $subject, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
