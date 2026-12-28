<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests\Unit\DiffFinder;

use DaveLiddament\TestSelector\Diff\LineDiff;
use DaveLiddament\TestSelector\DiffFinder\CommitNotFoundException;
use DaveLiddament\TestSelector\DiffFinder\DiffFinder;
use DaveLiddament\TestSelector\DiffFinder\GitCommandRunner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[Ticket('005-diff-finder')]
final class DiffFinderTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/Fixtures';
    private const string SHA = '422730b0ad695e75789e645f379392a52d16aa69';

    private FakeGitCommandRunner $gitRunner;
    private DiffFinder $diffFinder;

    protected function setUp(): void
    {
        $this->gitRunner = new FakeGitCommandRunner();
        $this->gitRunner->addResponse('rev-parse', [self::SHA]);
        $this->diffFinder = new DiffFinder($this->gitRunner);
    }

    #[Test]
    public function newFileProducesFileDiff(): void
    {
        $this->gitRunner->addResponse('--name-status', ["A\tsrc/NewClass.php"]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(1, $differences->fileDiffs);
        self::assertSame('src/NewClass.php', $differences->fileDiffs[0]->fileName);
        self::assertCount(0, $differences->lineDiffs);
    }

    #[Test]
    public function deletedFileProducesFileDiff(): void
    {
        $this->gitRunner->addResponse('--name-status', ["D\tsrc/OldClass.php"]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(1, $differences->fileDiffs);
        self::assertSame('src/OldClass.php', $differences->fileDiffs[0]->fileName);
        self::assertCount(0, $differences->lineDiffs);
    }

    /**
     * @param list<array{string, bool}> $expected
     */
    #[Test]
    #[TestWith(["A\tsrc/New.php", [['src/New.php', true]]], 'added')]
    #[TestWith(["D\tsrc/Old.php", [['src/Old.php', false]]], 'deleted')]
    #[TestWith(["R100\tsrc/Old.php\tsrc/New.php", [['src/Old.php', false], ['src/New.php', true]]], 'renamed')]
    #[TestWith(["T\tsrc/Link.php", [['src/Link.php', false], ['src/Link.php', true]]], 'replaced by a symlink')]
    public function fileDiffsSayWhichFilesAreNew(string $nameStatus, array $expected): void
    {
        $this->gitRunner->addResponse('--name-status', [$nameStatus]);

        $differences = $this->diffFinder->find('main', true);

        self::assertSame($expected, array_map(static fn ($fd): array => [$fd->fileName, $fd->isNew], $differences->fileDiffs));
        self::assertCount(0, $differences->lineDiffs);
    }

    #[Test]
    #[TestWith(['@@ -10,0 +11,2 @@', 10, true])]
    #[TestWith(['@@ -10 +10,2 @@', 10, false])]
    #[TestWith(['@@ -10 +9,0 @@', 10, false])]
    public function lineDiffsSayWhetherLinesWereInserted(string $hunkHeader, int $lineNumber, bool $isInsertion): void
    {
        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Foo.php"]);
        $this->gitRunner->addResponse('-- src/Foo.php', [$hunkHeader]);

        $differences = $this->diffFinder->find('main', true);

        self::assertEquals([new LineDiff('src/Foo.php', $lineNumber, $isInsertion)], $differences->lineDiffs);
    }

    /**
     * @param list<string> $statusOutput
     */
    #[Test]
    #[TestWith([[' M src/Foo.php'], true])]
    #[TestWith([[], false])]
    public function reportsUncommittedChanges(array $statusOutput, bool $expected): void
    {
        $runner = new StrictFakeGitCommandRunner();
        $runner->addResponse(['status', '--porcelain', '--untracked-files=no'], $statusOutput);

        self::assertSame($expected, (new DiffFinder($runner))->hasUncommittedChanges());
    }

    #[Test]
    public function modifiedFileProducesLineDiffs(): void
    {
        $diffOutput = DiffFixtureGenerator::generate(
            self::FIXTURES.'/ModifiedFile/before.php',
            self::FIXTURES.'/ModifiedFile/after.php',
            'src/Foo.php',
        );

        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Foo.php"]);
        $this->gitRunner->addResponse('-- src/Foo.php', $diffOutput);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(0, $differences->fileDiffs);
        // `return 1;` on line 11 replaced by `return 2;`
        self::assertEquals([new LineDiff('src/Foo.php', 11)], $differences->lineDiffs);
    }

    #[Test]
    public function modifiedFileWithMultipleHunksProducesMultipleLineDiffs(): void
    {
        $diffOutput = DiffFixtureGenerator::generate(
            self::FIXTURES.'/MultipleChanges/before.php',
            self::FIXTURES.'/MultipleChanges/after.php',
            'src/Multi.php',
        );

        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Multi.php"]);
        $this->gitRunner->addResponse('-- src/Multi.php', $diffOutput);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(0, $differences->fileDiffs);

        $lineNumbers = array_map(
            static fn ($ld): int => $ld->lineNumber,
            $differences->lineDiffs,
        );
        sort($lineNumbers);

        self::assertSame([11, 21], $lineNumbers);
    }

    #[Test]
    public function mixOfFileAndLineChanges(): void
    {
        $diffOutput = DiffFixtureGenerator::generate(
            self::FIXTURES.'/ModifiedFile/before.php',
            self::FIXTURES.'/ModifiedFile/after.php',
            'src/Foo.php',
        );

        $this->gitRunner->addResponse('--name-status', [
            "A\tsrc/NewClass.php",
            "D\tsrc/OldClass.php",
            "M\tsrc/Foo.php",
        ]);
        $this->gitRunner->addResponse('-- src/Foo.php', $diffOutput);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(2, $differences->fileDiffs);
        $fileNames = array_map(static fn ($fd): string => $fd->fileName, $differences->fileDiffs);
        sort($fileNames);
        self::assertSame(['src/NewClass.php', 'src/OldClass.php'], $fileNames);

        self::assertCount(1, $differences->lineDiffs);
        self::assertSame('src/Foo.php', $differences->lineDiffs[0]->fileName);
    }

    #[Test]
    public function noChangesProducesEmptyDifferences(): void
    {
        $this->gitRunner->addResponse('--name-status', []);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(0, $differences->fileDiffs);
        self::assertCount(0, $differences->lineDiffs);
    }

    #[Test]
    public function includeUnstagedTrueUsesDirectBranchRefAndChecksUntrackedFiles(): void
    {
        $runner = new StrictFakeGitCommandRunner();
        $runner->addResponse(['rev-parse', '--verify', '--quiet', 'main^{commit}'], [self::SHA]);
        $runner->addResponse(['diff', '--name-status', '--find-renames', self::SHA], ["A\tsrc/Foo.php"]);
        $runner->addResponse(['ls-files', '--others', '--exclude-standard'], ['src/Untracked.php']);

        $diffFinder = new DiffFinder($runner);
        $differences = $diffFinder->find('main', true);

        self::assertCount(2, $differences->fileDiffs);
        $fileNames = array_map(static fn ($fd): string => $fd->fileName, $differences->fileDiffs);
        sort($fileNames);
        self::assertSame(['src/Foo.php', 'src/Untracked.php'], $fileNames);
    }

    #[Test]
    public function includeUnstagedFalseDoesNotCheckUntrackedFiles(): void
    {
        $runner = new StrictFakeGitCommandRunner();
        $runner->addResponse(['rev-parse', '--verify', '--quiet', 'main^{commit}'], [self::SHA]);
        $runner->addResponse(['diff', '--name-status', '--find-renames', self::SHA.'..HEAD'], ["A\tsrc/Foo.php"]);

        $diffFinder = new DiffFinder($runner);
        $differences = $diffFinder->find('main', false);

        self::assertCount(1, $differences->fileDiffs);
    }

    #[Test]
    public function untrackedFilesAreFileDiffs(): void
    {
        $this->gitRunner->addResponse('--name-status', []);
        $this->gitRunner->addResponse('ls-files', [
            'src/NewFile.php',
            'src/AnotherNew.php',
        ]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(2, $differences->fileDiffs);
        $fileNames = array_map(static fn ($fd): string => $fd->fileName, $differences->fileDiffs);
        sort($fileNames);
        self::assertSame(['src/AnotherNew.php', 'src/NewFile.php'], $fileNames);
        self::assertTrue($differences->fileDiffs[0]->isNew);
    }

    #[Test]
    public function emptyUntrackedFilesListProducesNoDiffs(): void
    {
        $this->gitRunner->addResponse('--name-status', []);
        $this->gitRunner->addResponse('ls-files', []);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(0, $differences->fileDiffs);
    }

    #[Test]
    public function emptyLinesInNameStatusAreSkipped(): void
    {
        $this->gitRunner->addResponse('--name-status', [
            "A\tsrc/Foo.php",
            '',
            "D\tsrc/Bar.php",
        ]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(2, $differences->fileDiffs);
    }

    #[Test]
    public function malformedNameStatusLinesAreSkipped(): void
    {
        $this->gitRunner->addResponse('--name-status', [
            'not-a-valid-line',
            "A\tsrc/Foo.php",
        ]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(1, $differences->fileDiffs);
    }

    /**
     * @param list<string> $hunk
     * @param list<int>    $expectedLineNumbers
     */
    #[Test]
    #[TestWith([['@@ -8 +7,0 @@ S;', '---$i;'], [8]], 'removed line starting with two dashes')]
    #[TestWith([['@@ -8 +8 @@', '-$i;', '+++$i;'], [8]], 'added line starting with two pluses')]
    #[TestWith([['@@ -8,2 +7,0 @@', '-a', '-@@ -99 +99 @@'], [8, 9]], 'removed line that looks like a hunk header')]
    #[TestWith([['@@ -8 +8 @@', '-a', '\ No newline at end of file', '+a'], [8]], 'no newline at end of file')]
    public function lineNumbersDoNotDependOnLineContent(array $hunk, array $expectedLineNumbers): void
    {
        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Foo.php"]);
        $this->gitRunner->addResponse('-- src/Foo.php', ['--- a/src/Foo.php', '+++ b/src/Foo.php', ...$hunk]);

        $differences = $this->diffFinder->find('main', true);

        $lineNumbers = array_map(static fn ($ld): int => $ld->lineNumber, $differences->lineDiffs);
        self::assertSame($expectedLineNumbers, $lineNumbers);
    }

    #[Test]
    public function unknownCommitIsReportedAsNotFound(): void
    {
        $runner = new class implements GitCommandRunner {
            public function run(array $args): array
            {
                throw new \InvalidArgumentException('git command failed (exit 1)');
            }
        };

        $this->expectException(CommitNotFoundException::class);
        $this->expectExceptionMessage('Commit abc123 not found');

        (new DiffFinder($runner))->find('abc123', true);
    }

    #[Test]
    public function multipleConsecutiveRemovalsIncrementOldLineNumber(): void
    {
        // Multiple consecutive `-` lines should each get a different line number
        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Foo.php"]);
        $this->gitRunner->addResponse('-- src/Foo.php', [
            'diff --git a/src/Foo.php b/src/Foo.php',
            '--- a/src/Foo.php',
            '+++ b/src/Foo.php',
            '@@ -10,3 +10,0 @@',
            '-line 10',
            '-line 11',
            '-line 12',
        ]);

        $differences = $this->diffFinder->find('main', true);

        $lineNumbers = array_map(static fn ($ld): int => $ld->lineNumber, $differences->lineDiffs);
        self::assertSame([10, 11, 12], $lineNumbers);
    }

    #[Test]
    public function multipleModifiedFilesAccumulateLineDiffs(): void
    {
        // Two files both modified — verifies the spread `[...$lineDiffs, ...new]` accumulates
        // (rather than replacing) line diffs across iterations
        $this->gitRunner->addResponse('--name-status', [
            "M\tsrc/Foo.php",
            "M\tsrc/Bar.php",
        ]);
        $this->gitRunner->addResponse('-- src/Foo.php', [
            'diff --git a/src/Foo.php b/src/Foo.php',
            '--- a/src/Foo.php',
            '+++ b/src/Foo.php',
            '@@ -10,1 +10,0 @@',
            '-line 10',
        ]);
        $this->gitRunner->addResponse('-- src/Bar.php', [
            'diff --git a/src/Bar.php b/src/Bar.php',
            '--- a/src/Bar.php',
            '+++ b/src/Bar.php',
            '@@ -20,1 +20,0 @@',
            '-line 20',
        ]);

        $differences = $this->diffFinder->find('main', true);

        // We should have line diffs from BOTH files, not just the last one
        self::assertCount(2, $differences->lineDiffs);
        $fileNames = array_map(static fn ($ld): string => $ld->fileName, $differences->lineDiffs);
        sort($fileNames);
        self::assertSame(['src/Bar.php', 'src/Foo.php'], $fileNames);
    }

    #[Test]
    public function pureInsertionAtVeryStartUsesLineOne(): void
    {
        // For a hunk @@ -0,0 +1,1 @@ (insertion before any existing line),
        // oldLineNumber is 0. The max(1, 0) ensures we record LineDiff at line 1
        // since LineDiff requires positive line numbers.
        $this->gitRunner->addResponse('--name-status', ["M\tsrc/Foo.php"]);
        $this->gitRunner->addResponse('-- src/Foo.php', [
            'diff --git a/src/Foo.php b/src/Foo.php',
            '--- a/src/Foo.php',
            '+++ b/src/Foo.php',
            '@@ -0,0 +1,1 @@',
            '+new first line',
        ]);

        $differences = $this->diffFinder->find('main', true);

        self::assertCount(1, $differences->lineDiffs);
        self::assertSame(1, $differences->lineDiffs[0]->lineNumber);
    }
}
