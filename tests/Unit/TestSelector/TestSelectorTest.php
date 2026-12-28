<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests\Unit\TestSelector;

use DaveLiddament\TestSelector\Coverage\CommitIdentifier;
use DaveLiddament\TestSelector\Coverage\LineCoverage;
use DaveLiddament\TestSelector\Coverage\TestCoverage;
use DaveLiddament\TestSelector\Coverage\TestCoverageReport;
use DaveLiddament\TestSelector\Coverage\TestName;
use DaveLiddament\TestSelector\Diff\Differences;
use DaveLiddament\TestSelector\Diff\FileDiff;
use DaveLiddament\TestSelector\Diff\LineDiff;
use DaveLiddament\TestSelector\TestSelector\Selection;
use DaveLiddament\TestSelector\TestSelector\TestSelector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[Ticket('006-test-selector')]
final class TestSelectorTest extends TestCase
{
    private TestSelector $selector;

    protected function setUp(): void
    {
        $this->selector = new TestSelector();
    }

    #[Test]
    public function noChangesSelectsNoTests(): void
    {
        $report = new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(
                new TestName('App\\Tests\\FooTest::testBar'),
                new LineCoverage('src/Foo.php', 10),
            ),
        );
        $differences = new Differences([], []);

        $selected = $this->selector->selectTests($report, $differences)->tests;

        self::assertSame([], $selected);
    }

    #[Test]
    public function lineLevelChangeSelectsMatchingTest(): void
    {
        $report = new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(
                new TestName('App\\Tests\\FooTest::testBar'),
                new LineCoverage('src/Foo.php', 10),
                new LineCoverage('src/Foo.php', 11),
            ),
        );
        $differences = new Differences(
            [],
            [new LineDiff('src/Foo.php', 10)],
        );

        $selected = $this->selector->selectTests($report, $differences)->tests;

        self::assertCount(1, $selected);
        self::assertSame('App\\Tests\\FooTest::testBar', $selected[0]->testName);
    }

    #[Test]
    public function fileLevelChangeSelectsAllTestsCoveringThatFile(): void
    {
        $report = new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(
                new TestName('App\\Tests\\FooTest::testA'),
                new LineCoverage('src/Foo.php', 10),
            ),
            new TestCoverage(
                new TestName('App\\Tests\\FooTest::testB'),
                new LineCoverage('src/Foo.php', 20),
            ),
            new TestCoverage(
                new TestName('App\\Tests\\BarTest::testC'),
                new LineCoverage('src/Bar.php', 5),
            ),
        );
        $differences = new Differences(
            [new FileDiff('src/Foo.php')],
            [],
        );

        $selected = $this->selector->selectTests($report, $differences)->tests;

        self::assertCount(2, $selected);
        $names = array_map(static fn (TestName $t): string => $t->testName, $selected);
        sort($names);
        self::assertSame([
            'App\\Tests\\FooTest::testA',
            'App\\Tests\\FooTest::testB',
        ], $names);
    }

    #[Test]
    public function multipleChangesSelectMultipleTests(): void
    {
        $report = new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(
                new TestName('App\\Tests\\FooTest::testA'),
                new LineCoverage('src/Foo.php', 10),
            ),
            new TestCoverage(
                new TestName('App\\Tests\\BarTest::testB'),
                new LineCoverage('src/Bar.php', 5),
            ),
        );
        $differences = new Differences(
            [],
            [
                new LineDiff('src/Foo.php', 10),
                new LineDiff('src/Bar.php', 5),
            ],
        );

        $selected = $this->selector->selectTests($report, $differences)->tests;

        self::assertCount(2, $selected);
    }

    #[Test]
    public function testWithNoLineCoveragesIsNotSelected(): void
    {
        $report = new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(new TestName('App\\Tests\\EmptyTest::testNothing')),
            new TestCoverage(new TestName('App\\Tests\\FooTest::testFoo'), new LineCoverage('src/Foo.php', 1)),
        );

        $selected = $this->selector->selectTests($report, new Differences([new FileDiff('src/Foo.php')], []))->tests;

        self::assertCount(1, $selected);
        self::assertSame('App\\Tests\\FooTest::testFoo', $selected[0]->testName);
    }

    /**
     * Each of the tests Line9, Line10, Line11, Line12 and Line20 covers the line it is named after.
     *
     * @param list<string> $expectedTests
     */
    #[Test]
    #[TestWith([new LineDiff('src/Foo.php', 10), ['Line9', 'Line10', 'Line11']], 'covered line changed')]
    #[TestWith([new LineDiff('src/Foo.php', 13), ['Line9', 'Line10', 'Line11', 'Line12', 'Line20']], 'uncovered line changed')]
    #[TestWith([new LineDiff('src/Foo.php', 19), ['Line9', 'Line10', 'Line11', 'Line12', 'Line20']], 'uncovered line before a covered one changed')]
    #[TestWith([new LineDiff('src/Foo.php', 20, true), ['Line20']], 'inserted after a covered line')]
    #[TestWith([new LineDiff('src/Foo.php', 19, true), ['Line20']], 'inserted before a covered line')]
    #[TestWith([new LineDiff('src/Foo.php', 13, true), ['Line9', 'Line10', 'Line11', 'Line12', 'Line20']], 'inserted between uncovered lines')]
    public function lineChangeSelectsTestsOfAdjacentLinesOrOfWholeFile(LineDiff $lineDiff, array $expectedTests): void
    {
        $testCoverages = array_map(
            static fn (int $line): TestCoverage => new TestCoverage(new TestName('Line'.$line), new LineCoverage('src/Foo.php', $line)),
            [9, 10, 11, 12, 20],
        );
        $otherFile = new TestCoverage(new TestName('OtherFile'), new LineCoverage('src/Bar.php', 10));
        $report = new TestCoverageReport(new CommitIdentifier('abc123'), $otherFile, ...$testCoverages);

        $selection = $this->selector->selectTests($report, new Differences([], [$lineDiff]));

        self::assertEqualsCanonicalizing($expectedTests, $this->getNames($selection));
        self::assertNull($selection->undeterminedFile);
    }

    #[Test]
    #[TestWith(['tests/FooTest.php'], 'changed')]
    #[TestWith(['tests/Moved/FooTest.php'], 'whatever its directory')]
    public function changedTestClassSelectsAllItsTests(string $fileName): void
    {
        $selection = $this->selector->selectTests(
            $this->createReport(),
            new Differences([], [new LineDiff($fileName, 1), new LineDiff($fileName, 5)]),
        );

        self::assertSame(['App\Tests\FooTest::testA', 'App\Tests\FooTest::testB#0'], $this->getNames($selection));
        self::assertSame(['FooTest'], $selection->testClasses);
        self::assertNull($selection->undeterminedFile);
    }

    #[Test]
    public function newTestClassIsSelected(): void
    {
        $selection = $this->selector->selectTests(
            $this->createReport(),
            new Differences([new FileDiff('tests/NewTest.php', true), new FileDiff('tests/BarTest.php', true)], []),
        );

        self::assertSame(['BarTest::testC'], $this->getNames($selection));
        self::assertSame(['NewTest', 'BarTest'], $selection->testClasses);
        self::assertNull($selection->undeterminedFile);
    }

    #[Test]
    #[TestWith([new FileDiff('tests/FooTest.php')], 'deleted test class')]
    #[TestWith([new FileDiff('src/New.php', true)], 'new class')]
    public function fileThatNoExistingTestUsesSelectsNothing(FileDiff $fileDiff): void
    {
        $selection = $this->selector->selectTests($this->createReport(), new Differences([$fileDiff], []));

        self::assertEquals(new Selection([]), $selection);
    }

    #[Test]
    #[TestWith([new Differences([], [new LineDiff('phpunit.xml', 3)]), 'phpunit.xml'], 'config file changed')]
    #[TestWith([new Differences([], [new LineDiff('tests/BaseTestCase.php', 3)]), 'tests/BaseTestCase.php'], 'PHP file without coverage changed')]
    #[TestWith([new Differences([new FileDiff('src/FooInterface.php')], []), 'src/FooInterface.php'], 'PHP file without coverage deleted')]
    #[TestWith([new Differences([new FileDiff('config/new.yaml', true)], []), 'config/new.yaml'], 'new file that is not PHP')]
    #[TestWith([new Differences([new FileDiff('a.xml')], [new LineDiff('b.xml', 1), new LineDiff('src/Foo.php', 1)]), 'a.xml'], 'several files')]
    #[TestWith([new Differences([new FileDiff('a.xml'), new FileDiff('b.xml')], []), 'a.xml'], 'several deleted files')]
    #[TestWith([new Differences([], [new LineDiff('a.xml', 1), new LineDiff('b.xml', 1)]), 'a.xml'], 'several changed files')]
    public function fileWithUnknownEffectSelectsEverything(Differences $differences, string $undeterminedFile): void
    {
        $selection = $this->selector->selectTests($this->createReport(), $differences);

        self::assertSame(['App\Tests\FooTest::testA', 'App\Tests\FooTest::testB#0', 'BarTest::testC'], $this->getNames($selection));
        self::assertSame($undeterminedFile, $selection->undeterminedFile);
    }

    #[Test]
    #[TestWith(['README.md', true])]
    #[TestWith(['tests/fixture.md', false])]
    #[TestWith(['docs/images/a.png', true])]
    #[TestWith(['src/docs/a.png', false])]
    public function ignoredPathsSelectNothing(string $fileName, bool $isIgnored): void
    {
        $ignoredPaths = ['docs/', '*.md'];

        $changed = $this->selector->selectTests($this->createReport(), new Differences([], [new LineDiff($fileName, 1)]), $ignoredPaths);
        $added = $this->selector->selectTests($this->createReport(), new Differences([new FileDiff($fileName, true)], []), $ignoredPaths);

        self::assertSame($isIgnored ? null : $fileName, $changed->undeterminedFile);
        self::assertSame($isIgnored ? null : $fileName, $added->undeterminedFile);
    }

    #[Test]
    #[TestWith([new Differences([new FileDiff('src/Bar.php'), new FileDiff('src/Foo.php')], [])], 'files')]
    #[TestWith([new Differences([new FileDiff('src/Foo.php'), new FileDiff('tests/BarTest.php', true)], [])], 'file, then new test class')]
    #[TestWith([new Differences([], [new LineDiff('src/Foo.php', 1), new LineDiff('tests/BarTest.php', 1)])], 'line, then changed test class')]
    #[TestWith([new Differences([new FileDiff('src/Foo.php')], [new LineDiff('src/Bar.php', 1)])], 'file, then line')]
    public function testsSelectedByEachChangeAreCombined(Differences $differences): void
    {
        $selection = $this->selector->selectTests($this->createReport(), $differences);

        self::assertEqualsCanonicalizing(
            ['App\Tests\FooTest::testA', 'App\Tests\FooTest::testB#0', 'BarTest::testC'],
            $this->getNames($selection),
        );
        self::assertNull($selection->undeterminedFile);
    }

    #[Test]
    public function otherChangesAreStillProcessedAfterFilesThatSelectNothing(): void
    {
        $selection = $this->selector->selectTests(
            $this->createReport(),
            new Differences(
                [new FileDiff('README.md'), new FileDiff('src/New.php', true), new FileDiff('src/Foo.php')],
                [new LineDiff('README.md', 1), new LineDiff('src/Bar.php', 1)],
            ),
            ['*.md'],
        );

        self::assertSame(['App\Tests\FooTest::testA', 'App\Tests\FooTest::testB#0', 'BarTest::testC'], $this->getNames($selection));
        self::assertNull($selection->undeterminedFile);
    }

    private function createReport(): TestCoverageReport
    {
        return new TestCoverageReport(
            new CommitIdentifier('abc123'),
            new TestCoverage(new TestName('App\Tests\FooTest::testA'), new LineCoverage('src/Foo.php', 1)),
            new TestCoverage(new TestName('App\Tests\FooTest::testB#0'), new LineCoverage('src/Foo.php', 1)),
            new TestCoverage(new TestName('BarTest::testC'), new LineCoverage('src/Bar.php', 1)),
        );
    }

    /**
     * @return list<string>
     */
    private function getNames(Selection $selection): array
    {
        return array_map(static fn (TestName $testName): string => $testName->testName, $selection->tests);
    }
}
