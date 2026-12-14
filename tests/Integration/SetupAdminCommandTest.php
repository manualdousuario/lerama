<?php

namespace App\Tests\Integration;

use App\Command\SetupAdminCommand;
use App\Repository\UserRepository;
use App\Tests\BasicData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SetupAdminCommandTest extends KernelTestCase
{
    use BasicData;

    public function testCreatesThenUpdatesTheOperator(): void
    {
        self::assertSame(Command::SUCCESS, $this->setUpAdmin('operador@lerama.local', 'senha-bem-forte'));
        $this->assertPassword('senha-bem-forte');

        self::assertSame(Command::SUCCESS, $this->setUpAdmin('operador@lerama.local', 'outra-senha-forte'));
        $this->assertPassword('outra-senha-forte');

        $hash = $this->users()->findOneBy([])->getPassword();
        $this->setUpAdmin('operador@lerama.local', 'outra-senha-forte');
        self::assertSame($hash, $this->users()->findOneBy([])->getPassword(), 'Mesma senha não troca o hash, o que derrubaria as sessões.');
    }

    public function testRejectsAWeakPassword(): void
    {
        self::assertSame(Command::FAILURE, $this->setUpAdmin('operador@lerama.local', 'curta'));
        self::assertSame(0, $this->users()->count());
    }

    public function testDefaultEmail(): void
    {
        $this->setUpAdmin('', 'senha-bem-forte');

        self::assertSame('operador@lerama.local', $this->users()->findOneBy([])->getEmail());
    }

    private function setUpAdmin(string $email, string $password): int
    {
        $command = new SetupAdminCommand($this->users(), self::em(), self::getContainer()->get(UserPasswordHasherInterface::class), $email, 'operador', $password);

        return $command(new SymfonyStyle(new ArrayInput([]), new NullOutput()));
    }

    private function assertPassword(string $password): void
    {
        self::assertSame(1, $this->users()->count());
        $user = $this->users()->findOneBy(['email' => 'operador@lerama.local']);
        self::assertSame('operador', $user->getName());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $password));
    }

    private function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }
}
