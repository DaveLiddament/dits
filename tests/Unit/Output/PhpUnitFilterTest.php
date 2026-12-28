<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests\Unit\Output;

use DaveLiddament\TestSelector\Coverage\TestName;
use DaveLiddament\TestSelector\Output\PhpUnitFilter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[Ticket('009-dits-command')]
final class PhpUnitFilterTest extends TestCase
{
    #[Test]
    public function groupsTestsByClass(): void
    {
        self::assertSame(
            "--filter='^(App\\\\Tests\\\\FooTest::(testA|testB)|App\\\\Tests\\\\BarTest::(testC))(\\s|$)'",
            $this->createFilter('App\Tests\FooTest::testA', 'App\Tests\BarTest::testC', 'App\Tests\FooTest::testB'),
        );
    }

    #[Test]
    public function selectsEachDataProviderTestOnce(): void
    {
        self::assertSame(
            "--filter='^(FooTest::(testA))(\\s|$)'",
            $this->createFilter(
                'FooTest::testA#0',
                'FooTest::testA#one (a+b)',
                "FooTest::testA#it's",
                'FooTest::testA with data set #0',
            ),
        );
    }

    #[Test]
    public function filterMatchesNothingWhenNoTestsAreSelected(): void
    {
        self::assertSame("--filter='(?!)'", $this->createFilter());
    }

    #[Test]
    public function supportsNonAsciiNames(): void
    {
        self::assertSame("--filter='^(CaféTest::(testé))(\s|$)'", $this->createFilter('CaféTest::testé#0'));
    }

    #[Test]
    #[TestWith(['/app/tests/foo.phpt'], 'PHPT test')]
    #[TestWith(["FooTest::testA';echo"], 'method that would end the shell quoting')]
    #[TestWith(["Foo';echo;Test::testA"], 'class that would end the shell quoting')]
    public function returnsNullForNamesThatAreNotTestMethods(string $testName): void
    {
        self::assertNull($this->createFilter('FooTest::testA', $testName));
    }

    #[Test]
    public function selectsWholeClassesWhenMethodsMakeTheFilterTooLong(): void
    {
        $lengthOfOtherText = \strlen((string) $this->createFilter('FooTest::a', 'BarTest::testB')) - 1;
        $method = str_repeat('a', 20_000 - $lengthOfOtherText);

        self::assertSame(20_000, \strlen((string) $this->createFilter('FooTest::'.$method, 'BarTest::testB')));
        self::assertTrue("--filter='^(FooTest|BarTest)::'" === $this->createFilter('FooTest::a'.$method, 'BarTest::testB'));
    }

    #[Test]
    public function noFilterCanSelectTooManyClasses(): void
    {
        self::assertNull($this->createFilter(str_repeat('A', 20_000).'::testA'));
    }

    #[Test]
    public function selectsWholeTestClassesInAnyNamespace(): void
    {
        $filter = new PhpUnitFilter();

        self::assertSame("--filter='(^|\\\\)(NewTest|FooTest)::'", $filter->create([], ['NewTest', 'FooTest']));
        self::assertSame(
            "--filter='^(BarTest::(testB))(\s|$)|(^|\\\\)(FooTest)::'",
            $filter->create([new TestName('App\FooTest::testA'), new TestName('BarTest::testB')], ['FooTest']),
        );
    }

    #[Test]
    public function keepsWholeTestClassesWhenTheFilterIsTooLong(): void
    {
        $filter = (new PhpUnitFilter())->create([new TestName('BarTest::'.str_repeat('a', 20_000))], ['FooTest']);

        self::assertSame("--filter='^(BarTest)::|(^|\\\\)(FooTest)::'", $filter);
    }

    #[Test]
    #[TestWith(["Foo'Test"])]
    #[TestWith(['Foo Test'])]
    #[TestWith(['Foo-Test'])]
    public function returnsNullForTestFilesThatAreNotNamedAfterAClass(string $testClass): void
    {
        self::assertNull((new PhpUnitFilter())->create([], ['BarTest', $testClass]));
    }

    private function createFilter(string ...$testNames): ?string
    {
        return (new PhpUnitFilter())->create(array_map(
            static fn (string $testName): TestName => new TestName($testName),
            array_values($testNames),
        ));
    }
}
