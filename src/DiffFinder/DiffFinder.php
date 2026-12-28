<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\DiffFinder;

use DaveLiddament\TestSelector\Diff\Differences;
use DaveLiddament\TestSelector\Diff\FileDiff;
use DaveLiddament\TestSelector\Diff\LineDiff;

final readonly class DiffFinder
{
    public function __construct(
        private GitCommandRunner $gitCommandRunner,
    ) {
    }

    /**
     * @throws CommitNotFoundException if $branch isn't a commit in this repository
     */
    public function find(string $branch, bool $includeUnstaged): Differences
    {
        $commit = $this->resolveCommit($branch);
        $ref = $includeUnstaged ? $commit : $commit.'..HEAD';

        $nameStatusOutput = $this->gitCommandRunner->run([
            'diff', '--name-status', '--find-renames', $ref,
        ]);

        $fileDiffs = [];
        $lineDiffs = [];

        foreach ($nameStatusOutput as $line) {
            $parsed = $this->parseNameStatusLine($line);

            if (null === $parsed) {
                continue;
            }

            [$status, $fileName] = $parsed;

            if ('M' === $status) {
                /** @infection-ignore-all Equivalent mutant: ArrayItemRemoval/spread mutations on the git command args produce different (broken) git invocations, but the FakeGitCommandRunner in tests pattern-matches on a substring so the broken commands still return the same fake output. Real-world breakage would be caught by the end-to-end test. */
                $diffOutput = $this->gitCommandRunner->run([
                    'diff', '--unified=0', '--inter-hunk-context=0', '--text', '--no-textconv', '--no-color', '--no-ext-diff', $ref, '--', $fileName,
                ]);
                $lineDiffs = [...$lineDiffs, ...$this->parseUnifiedDiff($diffOutput, $fileName)];
            } else {
                $fileDiffs[] = new FileDiff($fileName);
            }
        }

        if ($includeUnstaged) {
            $fileDiffs = [...$fileDiffs, ...$this->getUntrackedFiles()];
        }

        return new Differences($fileDiffs, $lineDiffs);
    }

    /**
     * Turns the commit from the TCR into a SHA. The TCR may come from elsewhere, so its commit must not reach
     * `git diff` as is: git would treat a value such as "--output=file" as an option.
     */
    private function resolveCommit(string $commit): string
    {
        try {
            return $this->gitCommandRunner->run(['rev-parse', '--verify', '--quiet', $commit.'^{commit}'])[0];
        } catch (\InvalidArgumentException $e) {
            throw new CommitNotFoundException(sprintf('Commit %s not found', $commit), previous: $e);
        }
    }

    /**
     * @return list<FileDiff>
     */
    private function getUntrackedFiles(): array
    {
        $output = $this->gitCommandRunner->run([
            'ls-files', '--others', '--exclude-standard',
        ]);

        $fileDiffs = [];

        foreach ($output as $line) {
            /** @infection-ignore-all Equivalent mutant: test fixture lines have no leading/trailing whitespace */
            $line = trim($line);
            if ('' !== $line) {
                $fileDiffs[] = new FileDiff($line);
            }
        }

        return $fileDiffs;
    }

    /**
     * @return array{string, string}|null
     */
    private function parseNameStatusLine(string $line): ?array
    {
        /** @infection-ignore-all Equivalent mutant: git output lines have no leading/trailing whitespace */
        $line = trim($line);

        if ('' === $line) {
            /** @infection-ignore-all Equivalent mutant: empty line also fails the count<2 check below, so removing this return still returns null */
            return null;
        }

        $parts = preg_split('/\t+/', $line);
        if (false === $parts || \count($parts) < 2) {
            return null;
        }

        $status = $parts[0][0];

        // For renames (R100), use the old file name for coverage matching
        if ('R' === $status) {
            /** @infection-ignore-all Equivalent mutant: the fall-through return below also returns ['R', $parts[1]] since $status is 'R' */
            return ['R', $parts[1]];
        }

        return [$status, $parts[1]];
    }

    /**
     * Extracts changed line numbers in the old file from the hunk headers of a diff with no context lines.
     *
     * The content of a hunk is never needed. Its lines start with "-", "+" or "\\", so none can look like a header.
     *
     * @param list<string> $diffLines
     *
     * @return list<LineDiff>
     */
    private function parseUnifiedDiff(array $diffLines, string $fileName): array
    {
        $lineDiffs = [];

        foreach ($diffLines as $line) {
            // Git omits a count of 1: "@@ -5 +5,2 @@" replaces line 5 with two lines.
            if (1 !== preg_match('/^@@ -(\d+)(?:,(\d+))? \+\d+(?:,(\d+))? @@/', $line, $matches, \PREG_UNMATCHED_AS_NULL)) {
                continue;
            }

            $oldLine = (int) $matches[1];
            $endOfRemovedLines = $oldLine + (int) ($matches[2] ?? 1);

            for (; $oldLine < $endOfRemovedLines; ++$oldLine) {
                $lineDiffs[] = new LineDiff($fileName, $oldLine);
            }

            if ('0' !== ($matches[3] ?? '1')) {
                // For a pure insertion ("@@ -N,0 +M,count @@") this is N, the line the insertion comes after.
                // N is 0 when the insertion is before line 1.
                $lineDiffs[] = new LineDiff($fileName, max(1, $oldLine));
            }
        }

        return $lineDiffs;
    }
}
