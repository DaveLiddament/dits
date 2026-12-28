<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\DiffFinder;

use Webmozart\Assert\Assert;

final readonly class ProcessGitCommandRunner implements GitCommandRunner
{
    private string $repositoryRoot;

    /**
     * @param string $directory Any directory in the repository. Commands run from the repository root, so that every
     *                          path git reads or prints is relative to it.
     */
    public function __construct(string $directory)
    {
        Assert::directory($directory, 'Project root must be a directory');

        $this->repositoryRoot = $this->runIn($directory, ['rev-parse', '--show-toplevel'])[0];
    }

    public function run(array $args): array
    {
        return $this->runIn($this->repositoryRoot, $args);
    }

    /**
     * @param list<string> $args
     *
     * @return list<string>
     */
    private function runIn(string $directory, array $args): array
    {
        // Git warns on stderr even when it succeeds, so stderr must stay out of the output.
        $stderr = tmpfile();
        Assert::resource($stderr, null, 'Failed to create a temporary file');

        // Without core.quotePath=false, git prints src/Café.php as "src/Caf\303\251.php".
        $process = proc_open( // @phpstan-ignore disallowed.function
            ['git', '--literal-pathspecs', '-c', 'core.quotePath=false', ...$args],
            [1 => ['pipe', 'w'], 2 => $stderr],
            $pipes,
            $directory,
        );
        Assert::resource($process, null, 'Failed to run git');

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);

        rewind($stderr);
        Assert::same($exitCode, 0, sprintf("git command failed (exit %d):\n%s", $exitCode, trim((string) stream_get_contents($stderr))));

        return '' === $output ? [] : explode("\n", rtrim($output, "\n"));
    }
}
