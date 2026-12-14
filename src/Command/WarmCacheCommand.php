<?php

namespace App\Command;

use App\Service\CacheWarmer;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Páginas do site. O cache:warmup do Symfony é outra coisa: prepara o container.
 */
#[AsCommand('cache:warm', 'Warm the hottest cache keys (home, feeds list, categories, tags, thumbnails)')]
final readonly class WarmCacheCommand
{
    public function __construct(
        private CacheWarmer $warmer,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln('Warming cache...');

        try {
            $summary = $this->warmer->warmImportant();
        } catch (ConnectionException|ConnectionLost $e) {
            $output->writeln('<comment>Database unavailable, skipping cache warm</comment>');
            $this->logger->warning('cache:warm skipped, database unavailable: {message}', ['message' => $e->getMessage()]);

            return Command::FAILURE;
        }

        $output->writeln([
            "  ✓ {$summary['categories']} categories",
            "  ✓ {$summary['tags']} tags",
            "  ✓ {$summary['feeds_dropdown']} feeds (dropdown)",
            "  ✓ {$summary['home']['items_count']} home items (total: {$summary['home']['total_count']})",
            "  ✓ {$summary['feeds_list']} feeds (list page 1)",
            "  ✓ {$summary['top_feeds']} top feeds",
            "  ✓ {$summary['thumbnails']} thumbnails generated",
            '✓ Cache warming completed',
        ]);

        return Command::SUCCESS;
    }
}
