<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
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

    /**
     * @return list<string>
     */
    public static function forbiddenCalls(string $source): array
    {
        $forbidden = ['dd', 'dump', 'ray', 'var_dump', 'print_r'];
        $tokens = token_get_all($source);
        $found = [];

        foreach ($tokens as $index => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            $name = strtolower(ltrim((string) $token[1], '\\'));

            if (! in_array($name, $forbidden, true)) {
                continue;
            }

            $next = $tokens[$index + 1] ?? null;

            if (is_string($next) && $next === '(') {
                $found[] = $name;
            }
        }

        return $found;
    }

    #[DataProvider('sourceFiles')]
    public function test_source_contains_no_debugging_calls(string $path): void
    {
        self::assertSame([], self::forbiddenCalls((string) file_get_contents($path)), sprintf('Debugging calls found in %s', $path));
    }

    public function test_forbidden_calls_detect_fully_qualified_names(): void
    {
        self::assertSame(['var_dump'], self::forbiddenCalls('<?php \var_dump($x);'));
        self::assertSame(['var_dump'], self::forbiddenCalls('<?php var_dump($x);'));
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

    /**
     * @return list<string>
     */
    public static function importedNames(string $source): array
    {
        $names = [];

        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+[A-Za-z0-9_]+)?\s*;/m', $source, $simple);

        foreach ($simple[1] as $name) {
            $names[] = $name;
        }

        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)\{([^}]+)\}\s*;/m', $source, $groups);

        foreach ($groups[1] as $index => $prefix) {
            foreach (explode(',', $groups[2][$index]) as $member) {
                $member = trim($member);
                $names[] = $prefix.(string) preg_replace('/\s+as\s+[A-Za-z0-9_]+$/', '', $member);
            }
        }

        return $names;
    }

    public function test_imported_names_cover_aliases_and_groups(): void
    {
        $source = <<<'PHP'
<?php

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\{Container\Container, Config\Repository};
PHP;

        $names = self::importedNames($source);

        self::assertContains(Repository::class, $names);
        self::assertContains(Container::class, $names);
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

                foreach (self::importedNames($source) as $import) {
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
            AlFalaqService::class => [AlFalaqService::class],
            Clock::class => [Clock::class],
        ];
    }

    private static function proseFrom(string|false $doc): string
    {
        if ($doc === false) {
            return '';
        }

        $summary = '';

        foreach (explode("\n", $doc) as $line) {
            $line = trim($line, " \t\r\n/*");

            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }

            $summary .= $line.' ';
        }

        return trim($summary);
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

            self::assertNotSame('', self::proseFrom($method->getDocComment()), sprintf('Missing prose summary on %s::%s().', $contract, $method->getName()));
        }
    }

    public function test_staged_contract_methods_match_m1_m2_m3(): void
    {
        $expected = [
            'prayerTimes', 'prayerTimesWithMetadata', 'qibla', 'qiblaWithMetadata', 'parameters',
            'calendar', 'crescentGeometry', 'crescentVerdicts', 'hijri',
            'crescentGeometryWithMetadata', 'crescentEvaluationWithMetadata', 'hijriWithMetadata',
            'timetable', 'timetableWithMetadata', 'nextPrayer', 'sunnah',
        ];
        $actual = array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(AlFalaqService::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual, 'The staged contract must contain exactly the M1+M2+M3 methods.');
    }

    public function test_services_and_facades_have_prose_docblocks(): void
    {
        $root = dirname(__DIR__).'/src';

        foreach (['Services/', 'Facades/'] as $prefix) {
            foreach (self::sourceFiles() as [$path]) {
                $relative = substr($path, strlen($root) + 1);

                if (! str_starts_with($relative, $prefix)) {
                    continue;
                }

                $class = 'AlFalaq\\Laravel\\'.str_replace('/', '\\', substr($relative, 0, -4));
                self::assertTrue(class_exists($class));

                $reflection = new ReflectionClass($class);
                self::assertNotSame('', self::proseFrom($reflection->getDocComment()), sprintf('Missing class summary on %s.', $class));

                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getDeclaringClass()->getName() !== $class || $method->isConstructor()) {
                        continue;
                    }

                    self::assertNotSame('', self::proseFrom($method->getDocComment()), sprintf('Missing prose summary on %s::%s().', $class, $method->getName()));
                }
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function markdownFiles(): array
    {
        $root = dirname(__DIR__);
        $files = [$root.'/README.md' => [$root.'/README.md']];

        // Only user-facing docs. docs/plans/ holds internal fragments that are
        // not standalone PHP files and must not be linted by this gate.
        foreach (glob($root.'/docs/*.md') ?: [] as $path) {
            $files[$path] = [$path];
        }

        return $files;
    }

    #[DataProvider('markdownFiles')]
    public function test_documented_php_snippets_are_syntactically_valid(string $path): void
    {
        $source = (string) file_get_contents($path);
        preg_match_all('/```php\n(.*?)```/s', $source, $matches);

        self::assertNotEmpty($matches[1], sprintf('%s has no PHP snippets to check.', $path));

        foreach ($matches[1] as $index => $snippet) {
            // Snippets normally omit the open tag; tolerate ones that include it.
            $snippet = preg_replace('/^\s*<\?php[ \t]*\R?/', '', $snippet) ?? $snippet;
            $temp = tempnam(sys_get_temp_dir(), 'alfalaq-snippet-');
            self::assertNotFalse($temp);

            try {
                file_put_contents($temp, "<?php\n".$snippet);
                exec('php -l '.escapeshellarg($temp).' 2>&1', $output, $exitCode);

                self::assertSame(0, $exitCode, sprintf('%s snippet %d is invalid: %s', $path, $index + 1, implode("\n", $output)));

                preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)\s*;/m', $snippet, $imports);

                foreach ($imports[1] as $import) {
                    self::assertTrue(
                        class_exists($import) || interface_exists($import) || enum_exists($import)
                            || trait_exists($import) || function_exists($import),
                        sprintf('%s snippet %d imports unknown symbol %s.', $path, $index + 1, $import),
                    );
                }
            } finally {
                unlink($temp);
                $output = [];
            }
        }
    }

    public function test_example_php_files_are_syntactically_valid(): void
    {
        $paths = glob(dirname(__DIR__).'/examples/*.php') ?: [];

        if ($paths === []) {
            self::markTestSkipped('No example PHP files have been added yet.');
        }

        foreach ($paths as $path) {
            exec('php -l '.escapeshellarg($path).' 2>&1', $output, $exitCode);

            self::assertSame(0, $exitCode, sprintf('Example %s is invalid: %s', $path, implode("\n", $output)));

            // Blade directives are inline HTML: lint checks only the PHP around them.
            if (! str_ends_with($path, '.blade.php')) {
                self::assertStringContainsString('declare(strict_types=1);', (string) file_get_contents($path));
            }

            $output = [];
        }
    }
}
