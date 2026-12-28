<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Config;

use Webmozart\Assert\Assert;

final class ConfigLoader
{
    private const string DEFAULT_CONFIG_FILE = '.dits.php';

    private string $startDirectory;

    public function __construct(
        ?string $startDirectory = null,
    ) {
        /** @infection-ignore-all Equivalent mutant: getcwd() returns string in normal operation; cast handles edge case where it returns false */
        $this->startDirectory = $startDirectory ?? (string) getcwd();
    }

    /**
     * Loads config from the given path, or the project's .dits.php.
     *
     * - If $configPath is provided and the file doesn't exist, throws an error.
     * - If $configPath is null, looks for .dits.php in the current directory, then in each parent up to the git root.
     *   If missing, returns default config.
     */
    public function load(?string $configPath = null): DitsConfig
    {
        if (null !== $configPath) {
            Assert::fileExists($configPath, sprintf('Config file not found: %s', $configPath));

            return $this->loadFile($configPath);
        }

        $directory = $this->startDirectory;

        while (!file_exists($directory.'/'.self::DEFAULT_CONFIG_FILE)) {
            $parent = \dirname($directory);

            if ($parent === $directory || file_exists($directory.'/.git')) {
                return DitsConfig::create();
            }

            $directory = $parent;
        }

        return $this->loadFile($directory.'/'.self::DEFAULT_CONFIG_FILE);
    }

    private function loadFile(string $path): DitsConfig
    {
        $config = require $path;

        Assert::isInstanceOf($config, DitsConfig::class, sprintf(
            'Config file must return an instance of %s, got %s',
            DitsConfig::class,
            get_debug_type($config),
        ));

        return $config;
    }
}
