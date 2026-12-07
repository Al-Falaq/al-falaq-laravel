<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class BoundaryTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function sourceFiles(): array
    {
        $root = dirname(__DIR__).'/src';
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if (! $file instanceof \SplFileInfo) {
                continue;
            }

            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[$file->getPathname()] = [$file->getPathname()];
            }
        }

        return $files;
    }

    #[DataProvider('sourceFiles')]
    public function test_source_never_imports_internals_or_framework_types_into_core(string $path): void
    {
        $source = (string) file_get_contents($path);

        self::assertStringNotContainsString('use AlFalaq\\AlFalaq\\Astro\\', $source);
        self::assertStringNotContainsString('namespace AlFalaq\\AlFalaq', $source);
        self::assertStringNotContainsString('use Carbon\\', $source);
        self::assertStringNotContainsString('env(', $source);
        self::assertStringContainsString('declare(strict_types=1);', $source);
    }
}
