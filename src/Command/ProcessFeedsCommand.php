<?php

namespace App\Command;

use App\Service\Feed\FeedProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('feed:process', 'Process feeds that are due (next_fetch_at elapsed), up to FEED_MAX_PER_RUN per run')]
final readonly class ProcessFeedsCommand
{
    public function __construct(private FeedProcessor $processor)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->processor->setOutput(static fn (string $line) => $output->writeln($line, OutputInterface::OUTPUT_RAW));
        $this->processor->process();

        return Command::SUCCESS;
    }
}
