<?php

namespace App\Command;

use App\Service\Feed\FeedProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('feed:check-status', 'Check paused feeds: retry after 24h, mark offline and notify after 72h')]
final readonly class CheckFeedsStatusCommand
{
    public function __construct(private FeedProcessor $processor)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->processor->setOutput(static fn (string $line) => $output->writeln($line, OutputInterface::OUTPUT_RAW));
        $this->processor->checkPausedFeeds();

        return Command::SUCCESS;
    }
}
