<?php

namespace App\Command;

use App\Service\Feed\FeedProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('feed:check-real-content', 'Reclassify visibility of every item (subscriber-only, password-protected, etc.)')]
final readonly class CheckItemsContentCommand
{
    public function __construct(private FeedProcessor $processor)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->processor->setOutput(static fn (string $line) => $output->writeln($line, OutputInterface::OUTPUT_RAW));
        $this->processor->checkItemsContent();

        return Command::SUCCESS;
    }
}
