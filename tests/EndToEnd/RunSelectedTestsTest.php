<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests\EndToEnd;

use DaveLiddament\TestSelector\Tests\TempDirectory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

/**
 * Runs the commands from the README in a shell, with real coverage and a real PHPUnit.
 */
#[Ticket('011-end-to-end')]
final class RunSelectedTestsTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir().'/dits-run-'.bin2hex(random_bytes(8));
        mkdir($this->tempDir.'/src', 0o777, true);
        mkdir($this->tempDir.'/tests');

        $this->write('src/Calculator.php', <<<'PHP'
            <?php
            class Calculator
            {
                public function add(int $a, int $b): int
                {
                    return $a + $b;
                }

                public function subtract(int $a, int $b): int
                {
                    return $a - $b;
                }
            }
            PHP);
        $this->write('src/Greeter.php', <<<'PHP'
            <?php
            class Greeter
            {
                const INFORMAL = 'hi';

                public function greet(): string
                {
                    return 'hello';
                }
            }
            PHP);
        $this->write('tests/CalculatorTest.php', <<<'PHP'
            <?php
            use PHPUnit\Framework\Attributes\DataProvider;
            use PHPUnit\Framework\TestCase;

            class CalculatorTest extends TestCase
            {
                public static function numbers(): array
                {
                    return [[1], 'one (a+b)' => [1], "it's * [x]" => [2], '<info>two</info>' => [2]];
                }

                #[DataProvider('numbers')]
                public function testAdd(int $n): void
                {
                    self::assertSame($n + 1, (new Calculator())->add($n, 1));
                }

                public function testAddZero(): void
                {
                    self::assertSame(1, (new Calculator())->add(1, 0));
                }

                public function testSubtract(): void
                {
                    self::assertSame(1, (new Calculator())->subtract(2, 1));
                }
            }
            PHP);
        $this->write('tests/GreeterTest.php', <<<'PHP'
            <?php
            class GreeterTest extends \PHPUnit\Framework\TestCase
            {
                public function testGreet(): void
                {
                    self::assertSame('hello', (new Greeter())->greet());
                }
            }
            PHP);
        $this->write('bootstrap.php', sprintf(
            "<?php\nrequire %s;\nrequire __DIR__.'/src/Calculator.php';\nrequire __DIR__.'/src/Greeter.php';\n",
            var_export(\dirname(__DIR__, 2).'/vendor/autoload.php', true),
        ));
        $this->write('phpunit.xml', <<<'XML'
            <phpunit bootstrap="bootstrap.php" cacheResult="false">
                <testsuites><testsuite name="all"><directory>tests</directory></testsuite></testsuites>
                <source><include><directory>src</directory></include></source>
            </phpunit>
            XML);
        $this->write('.gitignore', "coverage/\ntcr.json\njunit.xml\n");

        $this->shell('git init && git config user.email test@test.com && git config user.name Test');
        $this->shell('git add . && git commit -m Initial');
        $this->shell('XDEBUG_MODE=coverage phpunit --coverage-xml=coverage && generate-tcr coverage > tcr.json');
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->tempDir);
    }

    #[Test]
    public function runsOnlyAffectedTestsWithAllTheirDataSets(): void
    {
        $this->replace('src/Calculator.php', '$a + $b', '$b + $a');

        self::assertSame([
            'testAdd with data set "<info>two</info>"',
            'testAdd with data set "it\'s * [x]"',
            'testAdd with data set "one (a+b)"',
            'testAdd with data set #0',
            'testAddZero',
        ], $this->runSelectedTests());
    }

    #[Test]
    public function runsNothingWhenNothingChanged(): void
    {
        self::assertSame([], $this->runSelectedTests());
    }

    #[Test]
    public function runsAllTestsInNewAndChangedTestClasses(): void
    {
        $this->replace('tests/GreeterTest.php', "'hello', ", "'hello', '' . ");
        $this->write('tests/NewTest.php', <<<'PHP'
            <?php
            namespace Some\Name\Space;
            class NewTest extends \PHPUnit\Framework\TestCase
            {
                public function testNew(): void
                {
                    self::assertTrue(true);
                }
            }
            PHP);

        self::assertSame(['testGreet', 'testNew'], $this->runSelectedTests());
    }

    #[Test]
    public function runsTestsOfAClassWhenItsConstantChanges(): void
    {
        $this->replace('src/Greeter.php', "'hi'", "'hi there'");

        self::assertSame(['testGreet'], $this->runSelectedTests());
    }

    #[Test]
    public function runsEverythingWhenPhpUnitConfigChanges(): void
    {
        $this->replace('phpunit.xml', '<testsuites>', '<php/><testsuites>');

        self::assertCount(7, $this->runSelectedTests());
    }

    #[Test]
    public function runsEverythingWhenDitsFails(): void
    {
        $this->write('tcr.json', 'not JSON');

        self::assertCount(7, $this->runSelectedTests());
    }

    #[Test]
    public function errorsAreKeptOutOfStdout(): void
    {
        self::assertSame('', $this->shell('echo "not JSON" | dits 2>/dev/null || true'));
        self::assertStringContainsString('Failed to parse', $this->shell('echo "not JSON" | dits || true'));
    }

    #[Test]
    public function dataSetNamesAreKeptAsTheyAre(): void
    {
        $this->replace('src/Calculator.php', '$a + $b', '$b + $a');

        self::assertStringContainsString('CalculatorTest::testAdd#<info>two</info>', $this->shell('dits -u < tcr.json'));
    }

    /**
     * @return list<string> names of the tests that PHPUnit ran
     */
    private function runSelectedTests(): array
    {
        $this->shell('phpunit --do-not-fail-on-empty-test-suite --log-junit junit.xml $(dits --format=phpunit-filter -u < tcr.json)');

        $junit = simplexml_load_file($this->tempDir.'/junit.xml');
        self::assertNotFalse($junit);

        $names = array_map(
            static fn (\SimpleXMLElement $testCase): string => (string) $testCase['name'],
            (array) $junit->xpath('//testcase'),
        );
        sort($names);

        return $names;
    }

    /**
     * Runs a command in the project, with phpunit and the dits commands on the PATH.
     */
    private function shell(string $command): string
    {
        $root = \dirname(__DIR__, 2);

        exec(sprintf( // @phpstan-ignore disallowed.function
            'cd %s && PATH=%s:"$PATH" && export XDEBUG_MODE=off && { %s; } 2>&1',
            escapeshellarg($this->tempDir),
            escapeshellarg($root.'/bin:'.$root.'/vendor/bin'),
            $command,
        ), $output, $exitCode);
        self::assertSame(0, $exitCode, implode("\n", $output));

        return implode("\n", $output);
    }

    private function write(string $fileName, string $content): void
    {
        file_put_contents($this->tempDir.'/'.$fileName, $content);
    }

    private function replace(string $fileName, string $old, string $new): void
    {
        $content = (string) file_get_contents($this->tempDir.'/'.$fileName);
        self::assertStringContainsString($old, $content);
        $this->write($fileName, str_replace($old, $new, $content));
    }
}
