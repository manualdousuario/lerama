<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand('lerama:setup-admin', 'Create or update the admin user from the ADMIN_* variables')]
final readonly class SetupAdminCommand
{
    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private string $adminEmail,
        #[Autowire('%env(ADMIN_USERNAME)%')]
        private string $username,
        #[Autowire('%env(ADMIN_PASSWORD)%')]
        #[\SensitiveParameter]
        private string $password,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (\strlen($this->password) < self::MIN_PASSWORD_LENGTH) {
            $io->warning('ADMIN_PASSWORD unset or shorter than 8 characters; admin not created.');

            return Command::FAILURE;
        }

        $email = '' !== $this->adminEmail ? $this->adminEmail : $this->username.'@lerama.local';

        $user = $this->users->findOneBy(['email' => $email]) ?? (new User())->setEmail($email);
        $user->setName($this->username);

        // Mesma senha, mesmo hash: um novo derrubaria a sessão aberta a cada boot.
        if ('' === $user->getPassword() || !$this->hasher->isPasswordValid($user, $this->password)) {
            $user->setPassword($this->hasher->hashPassword($user, $this->password));
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success("Admin [{$user->getName()}] configured ({$user->getEmail()}).");

        return Command::SUCCESS;
    }
}
