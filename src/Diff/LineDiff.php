<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Diff;

use Webmozart\Assert\Assert;

readonly class LineDiff
{
    /**
     * @param bool $isInsertion true if lines were inserted after this line, false if the line was changed or removed
     */
    public function __construct(
        public string $fileName,
        public int $lineNumber,
        public bool $isInsertion = false,
    ) {
        Assert::notEmpty($fileName, 'File name must not be empty');
        Assert::positiveInteger($lineNumber, 'Line number must be positive');
    }
}
