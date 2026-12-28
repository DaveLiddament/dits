<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Command;

use DaveLiddament\TestSelector\Merger\TestCoverageReportMerger;
use DaveLiddament\TestSelector\Serializer\TestCoverageReportSerializer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'merge-tcr',
    description: 'Merge multiple JSON Test Coverage Reports into one',
)]
final class MergeTcrCommand extends Command
{
    public function __construct(
        private readonly TestCoverageReportSerializer $serializer = new TestCoverageReportSerializer(),
        private readonly TestCoverageReportMerger $merger = new TestCoverageReportMerger(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'tcr-files',
            InputArgument::IS_ARRAY | InputArgument::REQUIRED,
            'Paths to TCR JSON files to merge',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // stdout is read by other tools, so errors must not go there
        $errorOutput = (new SymfonyStyle($input, $output))->getErrorStyle();

        /** @var list<string> $files */
        $files = $input->getArgument('tcr-files');

        if (\count($files) < 2) {
            $errorOutput->writeln('<error>At least 2 TCR files are required to merge.</error>');

            return Command::FAILURE;
        }

        $reports = [];

        foreach ($files as $file) {
            if (!file_exists($file)) {
                $errorOutput->writeln(sprintf('<error>File not found: %s</error>', OutputFormatter::escape($file)));

                return Command::FAILURE;
            }

            $json = file_get_contents($file);
            if (false === $json) {
                $errorOutput->writeln(sprintf('<error>Failed to read file: %s</error>', OutputFormatter::escape($file)));

                return Command::FAILURE;
            }

            try {
                $reports[] = $this->serializer->fromJson($json);
            } catch (\Throwable $e) {
                $errorOutput->writeln(sprintf('<error>Failed to parse %s: %s</error>', OutputFormatter::escape($file), OutputFormatter::escape($e->getMessage())));

                return Command::FAILURE;
            }
        }

        try {
            $merged = $this->merger->merge($reports);
        } catch (\InvalidArgumentException $e) {
            $errorOutput->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($e->getMessage())));

            return Command::FAILURE;
        }

        $output->writeln($this->serializer->toJson($merged), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
