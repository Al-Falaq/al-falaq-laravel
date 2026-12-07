<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\Clock;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;

final class GovernanceTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function phpFiles(): array
    {
        $files = [];

        foreach (['src', 'tests'] as $directory) {
            $root = dirname(__DIR__).'/'.$directory;

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $files[$file->getPathname()] = [$file->getPathname()];
            }
        }

        return $files;
    }

    #[DataProvider('phpFiles')]
    public function test_every_php_file_declares_strict_types(string $path): void
    {
        self::assertStringContainsString('declare(strict_types=1);', (string) file_get_contents($path));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sourceFiles(): array
    {
        return array_filter(
            self::phpFiles(),
            static fn (array $case): bool => str_contains($case[0], '/src/'),
        );
    }

    #[DataProvider('sourceFiles')]
    public function test_source_contains_no_debugging_calls(string $path): void
    {
        $forbidden = ['dd', 'dump', 'ray', 'var_dump', 'print_r'];
        $tokens = token_get_all((string) file_get_contents($path));
        $found = [];

        foreach ($tokens as $index => $token) {
            if (! is_array($token) || $token[0] !== T_STRING || ! in_array(strtolower($token[1]), $forbidden, true)) {
                continue;
            }

            $next = $tokens[$index + 1] ?? null;

            if (is_string($next) && $next === '(') {
                $found[] = $token[1];
            }
        }

        self::assertSame([], $found, sprintf('Debugging calls found in %s', $path));
    }

    public function test_concrete_source_classes_are_final(): void
    {
        $root = dirname(__DIR__).'/src';

        foreach (self::sourceFiles() as [$path]) {
            $relative = substr($path, strlen($root) + 1, -4);
            $class = 'AlFalaq\\Laravel\\'.str_replace('/', '\\', $relative);

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || $reflection->isEnum()) {
                continue;
            }

            self::assertTrue($reflection->isFinal(), sprintf('%s must be final.', $class));
        }
    }

    public function test_layer_import_rules_are_respected(): void
    {
        $rules = [
            'Contracts/' => ['Illuminate\\', 'AlFalaq\\Laravel\\Facades\\', 'AlFalaq\\Laravel\\Services\\', 'AlFalaq\\Laravel\\Caching\\', 'AlFalaq\\Laravel\\Clock\\'],
            'Factories/' => ['AlFalaq\\Laravel\\Services\\', 'AlFalaq\\Laravel\\Facades\\', 'AlFalaq\\Laravel\\Caching\\', 'AlFalaq\\Laravel\\Clock\\'],
            'Services/' => ['AlFalaq\\Laravel\\Facades\\'],
            'Clock/' => ['AlFalaq\\AlFalaq\\'],
            'Caching/' => ['AlFalaq\\AlFalaq\\Astro\\'],
        ];
        $root = dirname(__DIR__).'/src';

        foreach (self::sourceFiles() as [$path]) {
            $relative = substr($path, strlen($root) + 1);

            foreach ($rules as $prefix => $forbidden) {
                if (! str_starts_with($relative, $prefix)) {
                    continue;
                }

                $source = (string) file_get_contents($path);
                preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)\s*;/m', $source, $matches);

                foreach ($matches[1] as $import) {
                    foreach ($forbidden as $banned) {
                        self::assertStringStartsNotWith($banned, $import, sprintf('%s imports forbidden %s in %s', $relative, $banned, $import));
                    }
                }
            }
        }
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function contracts(): array
    {
        return [
            AlFalaqConfiguration::class => [AlFalaqConfiguration::class],
            Clock::class => [Clock::class],
        ];
    }

    /**
     * @param  class-string  $contract
     */
    #[DataProvider('contracts')]
    public function test_public_contract_methods_have_prose_summaries(string $contract): void
    {
        $reflection = new ReflectionClass($contract);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $contract) {
                continue;
            }

            $doc = $method->getDocComment();
            self::assertIsString($doc, sprintf('Missing docblock on %s::%s().', $contract, $method->getName()));

            $summary = '';

            foreach (explode("\n", $doc) as $line) {
                $line = trim($line, " \t\r\n/*");

                if ($line === '' || str_starts_with($line, '@')) {
                    continue;
                }

                $summary .= $line.' ';
            }

            self::assertNotSame('', trim($summary), sprintf('Missing prose summary on %s::%s().', $contract, $method->getName()));
        }
    }

    public function test_readme_php_snippets_are_syntactically_valid(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__).'/README.md');
        preg_match_all('/```php\n(.*?)```/s', $readme, $matches);

        self::assertNotEmpty($matches[1], 'README has no PHP snippets to check.');

        foreach ($matches[1] as $index => $snippet) {
            $temp = tempnam(sys_get_temp_dir(), 'alfalaq-snippet-');
            self::assertNotFalse($temp);

            try {
                file_put_contents($temp, "<?php\n".$snippet);
                exec('php -l '.escapeshellarg($temp).' 2>&1', $output, $exitCode);

                self::assertSame(0, $exitCode, sprintf('README snippet %d is invalid: %s', $index + 1, implode("\n", $output)));

                preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)\s*;/m', $snippet, $imports);

                foreach ($imports[1] as $import) {
                    self::assertTrue(
                        class_exists($import) || interface_exists($import) || enum_exists($import)
                            || trait_exists($import) || function_exists($import),
                        sprintf('README snippet %d imports unknown symbol %s.', $index + 1, $import),
                    );
                }
            } finally {
                unlink($temp);
                $output = [];
            }
        }
    }
}
