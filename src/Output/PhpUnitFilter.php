<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Output;

use DaveLiddament\TestSelector\Coverage\TestName;

/**
 * Builds PHPUnit's --filter option for a set of tests.
 *
 * The result works both unquoted in `phpunit $(dits ...)` and when evaluated by a shell. In the first case the single
 * quotes reach PHPUnit, which takes them as the regex delimiters. It must not contain whitespace, because the shell
 * would split it into several arguments.
 */
final readonly class PhpUnitFilter
{
    /**
     * PCRE can't compile this kind of pattern beyond about 30,000 bytes. PHPUnit then runs no tests, without an error.
     */
    private const int MAX_LENGTH = 20_000;

    /**
     * Selects all data sets of a test that uses a data provider, because --filter knows them by different names than
     * the coverage report does.
     *
     * @param list<TestName> $tests
     * @param list<string>   $testClasses class names without namespace, of which every test is selected
     *
     * @return string|null null if no filter can select these tests, so the whole suite must run
     */
    public function create(array $tests, array $testClasses = []): ?string
    {
        if ([] === $tests && [] === $testClasses) {
            return $this->toOption('(?!)');
        }

        $methods = [];
        foreach ($tests as $test) {
            if (1 !== preg_match('/^([\w\\\\\x80-\xff]+)::([\w\x80-\xff]+)(?:#|\s|$)/', $test->testName, $matches)) {
                // PHPT tests are named after their file, and --filter never selects them.
                return null;
            }

            if (!\in_array($test->getShortClassName(), $testClasses, true)) {
                $methods[preg_quote($matches[1])][$matches[2]] = $matches[2];
            }
        }

        foreach ($testClasses as $testClass) {
            if (1 !== preg_match('/^[\w\x80-\xff]+$/', $testClass)) {
                return null;
            }
        }

        $patterns = [];
        foreach ($methods as $class => $classMethods) {
            $patterns[] = $class.'::('.implode('|', $classMethods).')';
        }

        $wholeClasses = [] === $testClasses ? [] : ['(^|\\\\)('.implode('|', $testClasses).')::'];

        $candidates = [] === $methods ? [$this->toOption(...$wholeClasses)] : [
            $this->toOption('^('.implode('|', $patterns).')(\s|$)', ...$wholeClasses),
            $this->toOption('^('.implode('|', array_keys($methods)).')::', ...$wholeClasses),
        ];

        foreach ($candidates as $candidate) {
            if (\strlen($candidate) <= self::MAX_LENGTH) {
                return $candidate;
            }
        }

        return null;
    }

    private function toOption(string ...$patterns): string
    {
        return "--filter='".implode('|', $patterns)."'";
    }
}
