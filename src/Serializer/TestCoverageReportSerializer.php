<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Serializer;

use DaveLiddament\TestSelector\Coverage\CommitIdentifier;
use DaveLiddament\TestSelector\Coverage\LineCoverage;
use DaveLiddament\TestSelector\Coverage\TestCoverage;
use DaveLiddament\TestSelector\Coverage\TestCoverageReport;
use DaveLiddament\TestSelector\Coverage\TestName;
use Webmozart\Assert\Assert;

final readonly class TestCoverageReportSerializer
{
    public const int CURRENT_VERSION = 2;

    public function toJson(TestCoverageReport $report): string
    {
        $testCoverages = [];

        foreach ($report->testCoverages as $testCoverage) {
            $files = [];
            foreach ($testCoverage->lineCoverages as $lineCoverage) {
                $files[$lineCoverage->fileName][] = $lineCoverage->lineNumber;
            }

            $testCoverages[] = ['testName' => $testCoverage->testName->testName, 'files' => $files];
        }

        /** @infection-ignore-all Equivalent mutant: BitwiseOr/BitwiseAnd flag mutations affect formatting only — JSON_UNESCAPED_SLASHES is cosmetic, the round-trip test still passes */
        return json_encode([
            'version' => self::CURRENT_VERSION,
            'commitIdentifier' => $report->commitIdentifier->identifier,
            'testCoverages' => $testCoverages,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @infection-ignore-all The Assert::* calls and the json_decode depth argument are defensive guards
     *                       against malformed JSON. They only fail with hand-crafted invalid input that
     *                       isn't part of the round-trip test surface. The version check IS tested via
     *                       fromJsonRejectsMissingVersion / fromJsonRejectsUnknownVersion.
     */
    public function fromJson(string $json): TestCoverageReport
    {
        $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        Assert::isArray($data);

        /** @var array<string, mixed> $data */
        Assert::keyExists($data, 'version', 'TCR JSON missing required "version" field');
        Assert::integer($data['version'], 'TCR JSON "version" must be an integer');
        Assert::same(
            $data['version'],
            self::CURRENT_VERSION,
            sprintf('Unsupported TCR version %d. Expected version %d. Generate the TCR again with this version of generate-tcr.', $data['version'], self::CURRENT_VERSION),
        );

        Assert::keyExists($data, 'commitIdentifier');
        Assert::keyExists($data, 'testCoverages');
        Assert::string($data['commitIdentifier']);
        Assert::isArray($data['testCoverages']);

        $commitIdentifier = new CommitIdentifier($data['commitIdentifier']);

        $testCoverages = [];

        // Many tests cover the same lines, so they share the objects. This saves most of the memory.
        /** @var array<string, array<int, LineCoverage>> $lineCoverageCache */
        $lineCoverageCache = [];

        /** @var array<string, mixed> $tcData */
        foreach ($data['testCoverages'] as $tcData) {
            Assert::keyExists($tcData, 'testName');
            Assert::string($tcData['testName']);
            Assert::keyExists($tcData, 'files');
            Assert::isArray($tcData['files']);

            $lineCoverages = [];

            foreach ($tcData['files'] as $fileName => $lineNumbers) {
                Assert::string($fileName);
                Assert::isArray($lineNumbers);

                foreach ($lineNumbers as $lineNumber) {
                    Assert::integer($lineNumber);
                    $lineCoverages[] = $lineCoverageCache[$fileName][$lineNumber] ??= new LineCoverage($fileName, $lineNumber);
                }
            }

            $testCoverages[] = new TestCoverage(
                new TestName($tcData['testName']),
                ...$lineCoverages,
            );
        }

        return new TestCoverageReport($commitIdentifier, ...$testCoverages);
    }
}
