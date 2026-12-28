<?php

declare(strict_types=1);

namespace Fixtures\Service;

class Logger
{
    public function log(string $message): string
    {
        return 'LOG: '.$message;
    }
}
