<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\TestSelector;

use DaveLiddament\TestSelector\Coverage\TestName;

final readonly class Selection
{
    /**
     * @param list<TestName> $tests           tests in the TCR to run
     * @param list<string>   $testClasses     names, without namespace, of new and changed test classes. They may hold
     *                                        tests that aren't in the TCR, so all their tests must run.
     * @param string|null    $undeterminedFile a changed file whose effect is unknown, so the whole suite must run
     */
    public function __construct(
        public array $tests,
        public array $testClasses = [],
        public ?string $undeterminedFile = null,
    ) {
    }
}
