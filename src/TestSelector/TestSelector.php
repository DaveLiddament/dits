<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\TestSelector;

use DaveLiddament\TestSelector\Coverage\TestCoverage;
use DaveLiddament\TestSelector\Coverage\TestCoverageReport;
use DaveLiddament\TestSelector\Coverage\TestName;
use DaveLiddament\TestSelector\Diff\Differences;

final readonly class TestSelector
{
    /**
     * @param list<string> $ignoredPaths changes to these files never select a test. A path ending in "/" is a
     *                                   directory. Others are fnmatch() patterns, in which "*" doesn't match "/".
     */
    public function selectTests(TestCoverageReport $report, Differences $differences, array $ignoredPaths = []): Selection
    {
        // Build inverse indexes from the coverage report (one pass).
        // fileToTests:     fileName              -> [testName => TestName]
        // fileLineToTests: fileName -> lineNumber -> [testName => TestName]
        // classToTests:    test class without namespace -> [testName => TestName]
        /** @var array<string, array<string, TestName>> $fileToTests */
        $fileToTests = [];
        /** @var array<string, array<int, array<string, TestName>>> $fileLineToTests */
        $fileLineToTests = [];
        /** @var array<string, array<string, TestName>> $classToTests */
        $classToTests = [];

        foreach ($report->testCoverages as $testCoverage) {
            $testName = $testCoverage->testName;
            $key = $testName->testName;

            $classToTests[$testName->getShortClassName()][$key] = $testName;

            foreach ($testCoverage->lineCoverages as $lineCoverage) {
                $fileToTests[$lineCoverage->fileName][$key] = $testName;
                $fileLineToTests[$lineCoverage->fileName][$lineCoverage->lineNumber][$key] = $testName;
            }
        }

        /** @var array<string, TestName> $selected */
        $selected = [];
        /** @var array<string, string> $testClasses */
        $testClasses = [];
        $undeterminedFile = null;

        foreach ($differences->fileDiffs as $fileDiff) {
            $fileName = $fileDiff->fileName;

            if ($this->isIgnored($fileName, $ignoredPaths)) {
                continue;
            }

            $class = basename($fileName, '.php');

            if (isset($fileToTests[$fileName])) {
                $selected += $fileToTests[$fileName];
            } elseif ($fileDiff->isNew && str_ends_with($fileName, 'Test.php')) {
                $testClasses[$class] = $class;
                $selected += $classToTests[$class] ?? [];
            } elseif ($fileDiff->isNew && str_ends_with($fileName, '.php')) {
                // Existing code can only use a new class if it changed too.
                continue;
            } elseif (!isset($classToTests[$class])) {
                $undeterminedFile ??= $fileName;
            }
        }

        foreach ($differences->lineDiffs as $lineDiff) {
            $fileName = $lineDiff->fileName;

            if ($this->isIgnored($fileName, $ignoredPaths)) {
                continue;
            }

            $class = basename($fileName, '.php');

            if (isset($classToTests[$class])) {
                $testClasses[$class] = $class;
                $selected += $classToTests[$class];
            } elseif (!isset($fileToTests[$fileName])) {
                $undeterminedFile ??= $fileName;
            }

            $lineMap = $fileLineToTests[$fileName] ?? [];
            $line = $lineDiff->lineNumber;

            if (isset($lineMap[$line]) || ($lineDiff->isInsertion && isset($lineMap[$line + 1]))) {
                $selected += ($lineMap[$line - 1] ?? []) + ($lineMap[$line] ?? []) + ($lineMap[$line + 1] ?? []);
            } else {
                // Not a line that tests execute, such as a constant, a default value or a method signature.
                // It can affect any test that uses the file.
                $selected += $fileToTests[$fileName] ?? [];
            }
        }

        if (null !== $undeterminedFile) {
            $selected = array_map(static fn (TestCoverage $tc): TestName => $tc->testName, $report->testCoverages);
        }

        return new Selection(array_values($selected), array_values($testClasses), $undeterminedFile);
    }

    /**
     * @param list<string> $ignoredPaths
     */
    private function isIgnored(string $fileName, array $ignoredPaths): bool
    {
        foreach ($ignoredPaths as $path) {
            if (str_ends_with($path, '/') ? str_starts_with($fileName, $path) : fnmatch($path, $fileName, \FNM_PATHNAME)) {
                return true;
            }
        }

        return false;
    }
}
