<?php

declare(strict_types=1);

namespace DaveLiddament\TestSelector\Tests;

final class TempDirectory
{
    public static function remove(string $directory): void
    {
        $items = scandir($directory);
        if (false === $items) {
            return;
        }

        foreach (array_diff($items, ['.', '..']) as $item) {
            $path = $directory.'/'.$item;
            is_dir($path) ? self::remove($path) : unlink($path);
        }

        rmdir($directory);
    }
}
