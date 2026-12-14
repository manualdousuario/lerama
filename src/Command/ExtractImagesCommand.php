<?php

namespace App\Command;

use App\Service\Feed\ImageExtractor;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('image:extract', 'Extract OpenGraph images for items with no image_url')]
final readonly class ExtractImagesCommand
{
    public function __construct(private ImageExtractor $extractor)
    {
    }

    public function __invoke(OutputInterface $output, #[Argument('Maximum number of items to process')] ?string $limit = null): int
    {
        $this->extractor->setOutput(static fn (string $line) => $output->writeln($line, OutputInterface::OUTPUT_RAW));
        $this->extractor->run(is_numeric($limit) ? (int) $limit : null);

        return Command::SUCCESS;
    }
}
