<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Command;

use DaveLiddament\TestSelector\Config\ConfigLoader;
use DaveLiddament\TestSelector\Coverage\TestName;
use DaveLiddament\TestSelector\DiffFinder\CommitNotFoundException;
use DaveLiddament\TestSelector\DiffFinder\DiffFinder;
use DaveLiddament\TestSelector\DiffFinder\GitCommandRunner;
use DaveLiddament\TestSelector\DiffFinder\ProcessGitCommandRunner;
use DaveLiddament\TestSelector\Output\PhpUnitFilter;
use DaveLiddament\TestSelector\Serializer\TestCoverageReportSerializer;
use DaveLiddament\TestSelector\TestSelector\TestSelector;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'dits',
    description: 'Select tests to run based on code changes since coverage was collected',
)]
final class DitsCommand extends Command
{
    private const int EXIT_INPUT_ERROR = 1;
    private const int EXIT_GIT_ERROR = 2;
    private const array FORMATS = ['list', 'phpunit-filter', 'json'];

    /**
     * @param string|null $stdinOverride If provided, used instead of reading php://stdin (for testing)
     */
    public function __construct(
        private readonly ?GitCommandRunner $gitCommandRunner = null,
        private readonly TestCoverageReportSerializer $serializer = new TestCoverageReportSerializer(),
        private readonly TestSelector $testSelector = new TestSelector(),
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly ?string $stdinOverride = null,
        private readonly PhpUnitFilter $phpUnitFilter = new PhpUnitFilter(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'include-unstaged',
            'u',
            InputOption::VALUE_NONE,
            'Include uncommitted working tree changes and untracked files',
        );

        $this->addOption(
            'format',
            'f',
            InputOption::VALUE_REQUIRED,
            'Output format: '.implode(', ', self::FORMATS),
        );

        $this->addOption(
            'config',
            null,
            InputOption::VALUE_REQUIRED,
            'Path to config file (defaults to .dits.php in project root)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // stdout is read by other tools, so errors must not go there
        $errorOutput = (new SymfonyStyle($input, $output))->getErrorStyle();

        /** @var string|null $configPath */
        $configPath = $input->getOption('config');

        try {
            $config = $this->configLoader->load($configPath);
        } catch (\Throwable $e) {
            $errorOutput->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($e->getMessage())));

            return self::EXIT_INPUT_ERROR;
        }

        // CLI --format overrides config
        /** @var string|null $formatOption */
        $formatOption = $input->getOption('format');
        $format = $formatOption ?? $config->getFormat();

        if (!\in_array($format, self::FORMATS, true)) {
            $errorOutput->writeln(sprintf(
                '<error>Unknown format "%s". Use one of: %s.</error>',
                OutputFormatter::escape($format),
                implode(', ', self::FORMATS),
            ));

            return self::EXIT_INPUT_ERROR;
        }

        $stdinContent = $this->readStdin();

        if ('' === $stdinContent) {
            $errorOutput->writeln('<error>No input received on stdin. Pipe a TCR JSON file.</error>');

            return self::EXIT_INPUT_ERROR;
        }

        try {
            $report = $this->serializer->fromJson($stdinContent);
        } catch (\Throwable $e) {
            $errorOutput->writeln(sprintf('<error>Failed to parse TCR JSON from stdin: %s</error>', OutputFormatter::escape($e->getMessage())));

            return self::EXIT_INPUT_ERROR;
        }

        // CLI --include-unstaged flag overrides config (flag present = true)
        $includeUnstaged = true === $input->getOption('include-unstaged') || $config->isIncludeUnstaged();

        $commitRef = $report->commitIdentifier->identifier;

        try {
            $gitRunner = $this->gitCommandRunner ?? new ProcessGitCommandRunner((string) getcwd());
            $diffFinder = new DiffFinder($gitRunner);
            $differences = $diffFinder->find($commitRef, $includeUnstaged);
            $ignoresUncommittedChanges = !$includeUnstaged && $diffFinder->hasUncommittedChanges();
        } catch (CommitNotFoundException) {
            $errorOutput->writeln(sprintf(
                '<error>Commit %s not found in local repo. Run all tests or fetch the commit.</error>',
                OutputFormatter::escape($commitRef),
            ));

            return self::EXIT_GIT_ERROR;
        } catch (\Throwable $e) {
            $errorOutput->writeln(sprintf('<error>Git diff failed: %s</error>', OutputFormatter::escape($e->getMessage())));

            return self::EXIT_GIT_ERROR;
        }

        if ($ignoresUncommittedChanges) {
            $errorOutput->writeln('<comment>Uncommitted changes are ignored. Use --include-unstaged (-u) to include them.</comment>');
        }

        $selection = $this->testSelector->selectTests($report, $differences, $config->getIgnoredPaths());

        if (null !== $selection->undeterminedFile) {
            $errorOutput->writeln(sprintf(
                '<comment>Selecting every test: cannot tell which tests %s affects. If it affects none, add it to ignore() in .dits.php.</comment>',
                OutputFormatter::escape($selection->undeterminedFile),
            ));
        }

        if ('phpunit-filter' === $format) {
            $text = null === $selection->undeterminedFile
                ? $this->phpUnitFilter->create($selection->tests, $selection->testClasses)
                : '';

            if (null === $text) {
                $errorOutput->writeln('<comment>Selecting every test: the selected tests cannot be expressed as a PHPUnit filter.</comment>');
            }
        } else {
            $text = 'json' === $format ? $this->formatJson($selection->tests) : $this->formatList($selection->tests);

            if ([] !== $selection->testClasses) {
                $errorOutput->writeln(sprintf(
                    '<comment>Only tests in the TCR are listed. New tests in %s are missing. Use --format=phpunit-filter to include them.</comment>',
                    OutputFormatter::escape(implode(', ', $selection->testClasses)),
                ));
            }
        }

        // Without a filter, PHPUnit runs the whole suite
        if (null !== $text && '' !== $text) {
            // Raw, because a data set name may contain something that looks like a Symfony style tag
            $output->writeln($text, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<TestName> $tests
     */
    private function formatList(array $tests): string
    {
        return implode("\n", array_map(
            static fn (TestName $t): string => $t->testName,
            $tests,
        ));
    }

    /**
     * @param list<TestName> $tests
     */
    private function formatJson(array $tests): string
    {
        return json_encode(
            array_map(static fn (TestName $t): string => $t->testName, $tests),
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES,
        );
    }

    private function readStdin(): string
    {
        if (null !== $this->stdinOverride) {
            return $this->stdinOverride;
        }

        $stdin = file_get_contents('php://stdin');

        return false === $stdin ? '' : trim($stdin);
    }
}
