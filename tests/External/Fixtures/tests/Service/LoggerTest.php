<?php

declare(strict_types=1);

namespace Fixtures\Tests\Service;

use Fixtures\Service\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[Ticket('002-phpunit-coverage-parser')]
final class LoggerTest extends TestCase
{
    #[Test]
    public function log(): void
    {
        self::assertSame('LOG: hello', (new Logger())->log('hello'));
    }
}
