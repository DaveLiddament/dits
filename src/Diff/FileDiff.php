<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Diff;

use Webmozart\Assert\Assert;

readonly class FileDiff
{
    /**
     * @param bool $isNew true if the file is added, false if it is removed. A renamed file is one of each.
     */
    public function __construct(
        public string $fileName,
        public bool $isNew = false,
    ) {
        Assert::notEmpty($fileName, 'File name must not be empty');
    }
}
