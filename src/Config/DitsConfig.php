<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Config;

final class DitsConfig
{
    private string $sourceDir = 'src/';
    private ?string $commit = null;
    private bool $includeUnstaged = false;
    private string $format = 'list';
    private ?string $output = null;
    /** @var list<string> files in most projects that don't affect tests, and tcr.json, the README's name for the TCR */
    private array $ignoredPaths = [
        '*.md',
        '.editorconfig',
        '.gitattributes',
        '.github/',
        '.gitignore',
        'LICENCE',
        'LICENSE',
        'docs/',
        'tcr.json',
    ];

    private function __construct()
    {
    }

    public static function create(): self
    {
        return new self();
    }

    public function sourceDir(string $sourceDir): self
    {
        $this->sourceDir = $sourceDir;

        return $this;
    }

    public function commit(string $commit): self
    {
        $this->commit = $commit;

        return $this;
    }

    public function includeUnstaged(): self
    {
        $this->includeUnstaged = true;

        return $this;
    }

    public function format(string $format): self
    {
        $this->format = $format;

        return $this;
    }

    public function getSourceDir(): string
    {
        return $this->sourceDir;
    }

    public function getCommit(): ?string
    {
        return $this->commit;
    }

    public function isIncludeUnstaged(): bool
    {
        return $this->includeUnstaged;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function output(string $output): self
    {
        $this->output = $output;

        return $this;
    }

    public function getOutput(): ?string
    {
        return $this->output;
    }

    /**
     * Adds files that don't affect tests, so that changing them doesn't run the whole suite.
     *
     * @param string ...$paths Relative to the project root. A path ending in "/" is a directory. Others are fnmatch()
     *                         patterns, in which "*" doesn't match "/".
     */
    public function ignore(string ...$paths): self
    {
        /** @infection-ignore-all Equivalent mutant: array_values is only needed for type narrowing */
        $this->ignoredPaths = [...$this->ignoredPaths, ...array_values($paths)];

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getIgnoredPaths(): array
    {
        return $this->ignoredPaths;
    }
}
