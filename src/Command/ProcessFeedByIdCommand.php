<?php

namespace App\Command;

use App\Service\Feed\FeedProcessor;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('feed:id', 'Process a single feed by ID')]
final readonly class ProcessFeedByIdCommand
{
    public function __construct(private FeedProcessor $processor)
    {
    }

    public function __invoke(OutputInterface $output, #[Argument('ID of the feed to process')] string $id): int
    {
        if (!is_numeric($id)) {
            $output->writeln('<error>Feed ID is required and must be a number</error>');

            return Command::FAILURE;
        }

        $this->processor->setOutput(static fn (string $line) => $output->writeln($line, OutputInterface::OUTPUT_RAW));
        $this->processor->process((int) $id);

        return Command::SUCCESS;
    }
}
