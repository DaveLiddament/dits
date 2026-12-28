<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Coverage;

use Webmozart\Assert\Assert;

readonly class TestName
{
    public function __construct(
        public string $testName,
    ) {
        Assert::notEmpty($testName, 'Test name must not be empty');
    }

    /**
     * @return string test class without its namespace
     */
    public function getShortClassName(): string
    {
        $class = explode('::', $this->testName)[0];

        return substr((string) strrchr('\\'.$class, '\\'), 1);
    }
}
