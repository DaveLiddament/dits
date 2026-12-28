<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests\Unit\Config;

use DaveLiddament\TestSelector\Config\ConfigLoader;
use DaveLiddament\TestSelector\Tests\TempDirectory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[Ticket('010-config')]
final class ConfigLoaderTest extends TestCase
{
    private ConfigLoader $loader;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->loader = new ConfigLoader();
        $this->tempDir = sys_get_temp_dir().'/dits-config-test-'.bin2hex(random_bytes(4));
        mkdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        TempDirectory::remove($this->tempDir);
    }

    #[Test]
    public function loadsExplicitConfigFile(): void
    {
        $config = $this->loader->load(__DIR__.'/Fixtures/valid-config.php');

        self::assertSame('lib/', $config->getSourceDir());
        self::assertSame('custom-sha', $config->getCommit());
        self::assertTrue($config->isIncludeUnstaged());
        self::assertSame('json', $config->getFormat());
    }

    #[Test]
    public function loadsMinimalConfigFile(): void
    {
        $config = $this->loader->load(__DIR__.'/Fixtures/minimal-config.php');

        self::assertSame('src/', $config->getSourceDir());
        self::assertNull($config->getCommit());
        self::assertFalse($config->isIncludeUnstaged());
        self::assertSame('list', $config->getFormat());
    }

    #[Test]
    public function throwsWhenExplicitConfigFileMissing(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Config file not found');

        $this->loader->load('/nonexistent/config.php');
    }

    #[Test]
    public function throwsWhenConfigReturnsWrongType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must return an instance of');

        $this->loader->load(__DIR__.'/Fixtures/invalid-config.php');
    }

    #[Test]
    public function returnsDefaultConfigWhenNoFileExists(): void
    {
        $loader = new ConfigLoader('/tmp/no-such-dir');
        $config = $loader->load(null);

        self::assertSame('src/', $config->getSourceDir());
        self::assertNull($config->getCommit());
    }

    #[Test]
    public function loadsDefaultDitsPhpWhenPresent(): void
    {
        $this->createDirectory('project');
        copy(__DIR__.'/Fixtures/valid-config.php', $this->tempDir.'/project/.dits.php');

        $config = (new ConfigLoader($this->tempDir.'/project'))->load(null);

        self::assertSame('lib/', $config->getSourceDir());
        self::assertTrue($config->isIncludeUnstaged());
    }

    #[Test]
    public function findsDitsPhpFromSubdirectory(): void
    {
        $this->createDirectory('project/.git');
        $this->createDirectory('project/src/Service');
        copy(__DIR__.'/Fixtures/valid-config.php', $this->tempDir.'/project/.dits.php');

        $config = (new ConfigLoader($this->tempDir.'/project/src/Service'))->load(null);

        self::assertSame('lib/', $config->getSourceDir());
    }

    #[Test]
    public function doesNotUseDitsPhpFromOutsideTheRepository(): void
    {
        $this->createDirectory('project/.git');
        $this->createDirectory('project/src');
        copy(__DIR__.'/Fixtures/valid-config.php', $this->tempDir.'/.dits.php');

        $config = (new ConfigLoader($this->tempDir.'/project/src'))->load(null);

        self::assertFalse($config->isIncludeUnstaged());
    }

    private function createDirectory(string $path): void
    {
        mkdir($this->tempDir.'/'.$path, 0o777, true);
    }
}
