# M0 — Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make `al-falaq/laravel` an installable, auto-discovered, config-cacheable package whose container, typed config reader, factories, and clock seam are fully bound and tested — with no calculation code and no core-file changes.

**Architecture:** A single `AlFalaqServiceProvider` does container work only (`mergeConfigFrom`, singletons for stateless adapters, transient bindings for parameter-derived calculators) and publishes config in `boot()`. A lazy, typed `AlFalaqConfiguration` snapshot sits over `Illuminate\Contracts\Config\Repository`; two stateless factories translate config/arrays into core value objects; a `Clock` contract with `LaravelClock` is the only time source and is read at call time, never during registration or construction. Everything returns core types; nothing imports `Astro\`.

**Tech Stack:** PHP 8.2+, Laravel 12/13, `al-falaq/al-falaq` 0.5/0.6, Orchestra Testbench 10/11, PHPUnit 11/12/13, Laravel Pint, PHPStan max.

---

## Global constraints (inherit into every task)

- Branch: `feat/m0-foundation`. Never modify `/home/leonidas/.local/share/opencode/repos/github.com/Al-Falaq/al-falaq`.
- `declare(strict_types=1)` in every PHP file; PSR-4 `AlFalaq\Laravel\` → `src/`, `AlFalaq\Laravel\Tests\` → `tests/`.
- No `Astro\` import, no class under `AlFalaq\AlFalaq\`, no framework type passed into a core signature, no `env()` outside config, no closure/object in `config/alfalaq.php`.
- Core exceptions propagate unchanged; adapter input errors throw core `AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException` with the offending key in the message.
- `PrayerTimesCalculator` and `TimetableService` are **transient**; every other binding in §9 is a singleton.
- No clock read in `register()`, constructors, or factories.
- Commit after every task. Commit messages: `feat(m0): ...`.
- Reference: `DESIGN.md` §§4, 5, 7, 8, 9, 10, 13, 18, 19, 22, Appendix A/B.

## File structure (locked before tasks)

```
composer.json              Task 1  – package metadata, PSR-4, discovery manifest
phpunit.xml.dist           Task 1  – single tests/ suite
pint.json                  Task 1  – Laravel preset
phpstan.neon.dist          Task 1  – level max, src/
config/alfalaq.php         Task 2  – canonical §8.1 defaults
tests/TestCase.php         Task 2  – Testbench base
tests/DiscoveryTest.php    Task 3  – provider discovery + manifest
src/AlFalaqServiceProvider.php Task 3 (minimal), Task 7 (complete)
src/Contracts/AlFalaqConfiguration.php Task 4
src/AlFalaqConfiguration.php           Task 4
tests/ConfigurationTest.php            Task 4
src/Factories/CalculationParametersFactory.php Task 5
src/Factories/CoordinatesFactory.php            Task 5
tests/FactoryTest.php                           Task 5
src/Contracts/Clock.php       Task 6
src/Clock/LaravelClock.php    Task 6
tests/ClockTest.php           Task 6
tests/BindingTest.php         Task 7
tests/ConfigCacheTest.php     Task 7
tests/BoundaryTest.php        Task 7
README.md                     Task 8  – implementation-status note
```

Facade classes (`src/Facades/`) and their 5 aliases arrive together in M1/M3; M0 declares the provider only so no alias points at a missing class. `AlFalaqService`, `AlFalaqManager`, and all service/facade bindings also arrive in M1–M3.

---

### Task 1: Package bootstrap and dependency resolution

**Files:**
- Create: `composer.json`, `phpunit.xml.dist`, `pint.json`, `phpstan.neon.dist`

- [ ] **Step 1: Write `composer.json`**

```json
{
    "name": "al-falaq/laravel",
    "description": "Laravel bridge for al-falaq: configuration, clock, and container wiring only.",
    "keywords": ["islam", "prayer-times", "laravel", "qibla", "hijri"],
    "type": "library",
    "license": "MIT",
    "require": {
        "php": "^8.2",
        "al-falaq/al-falaq": "^0.5.0 || ^0.6.0",
        "illuminate/contracts": "^12.0 || ^13.0",
        "illuminate/support": "^12.0 || ^13.0"
    },
    "require-dev": {
        "laravel/framework": "^12.0 || ^13.0",
        "larastan/larastan": "^3.0",
        "laravel/pint": "^1.0",
        "orchestra/testbench": "^10.0 || ^11.0",
        "phpunit/phpunit": "^11.5 || ^12.0 || ^13.0"
    },
    "autoload": {
        "psr-4": {
            "AlFalaq\\Laravel\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "AlFalaq\\Laravel\\Tests\\": "tests/"
        }
    },
    "scripts": {
        "test": "phpunit --no-coverage",
        "pint": "pint --test",
        "stan": "phpstan analyse --no-progress"
    },
    "config": {
        "sort-packages": true
    },
    "extra": {
        "laravel": {
            "providers": [
                "AlFalaq\\Laravel\\AlFalaqServiceProvider"
            ]
        }
    },
    "minimum-stability": "stable",
    "prefer-stable": true
}
```

`larastan/larastan` is declared because PHPStan max must understand Laravel's container/facade types; it is a dev-only refinement allowed by DESIGN §4.2 ("final constraints are verified during implementation").

The five `extra.laravel.aliases` from DESIGN §4.2 are **not** declared in M0: their facade classes arrive in M1/M3, and an alias pointing at a missing class throws under Laravel's alias loader. The aliases are staged into the manifest together with their classes; M0 advertises the provider only.

- [ ] **Step 2: Write `phpunit.xml.dist`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
         cacheDirectory=".phpunit.cache"
         failOnRisky="true"
         failOnWarning="true">
    <testsuites>
        <testsuite name="al-falaq-laravel">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory suffix=".php">src</directory>
        </include>
    </source>
</phpunit>
```

- [ ] **Step 3: Write `pint.json` and `phpstan.neon.dist`**

`pint.json`:

```json
{
    "preset": "laravel"
}
```

`phpstan.neon.dist`:

```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    level: max
    paths:
        - src
        - tests
```

- [ ] **Step 4: Install dependencies and verify constraints**

Run: `composer install`
Expected: `composer.lock` written; `al-falaq/al-falaq` v0.5.0+, Laravel 13.x, Testbench 11.x, PHPUnit 11.5+ installed on PHP 8.4. If a needed Illuminate class is missing from `illuminate/support`, add the exact `illuminate/*` component to `require` in this same task and note it in the commit message (DESIGN §4.2).

Run: `composer validate --strict`
Expected: `./composer.json is valid` with no warnings.

- [ ] **Step 5: Commit**

```bash
git add composer.json composer.lock phpunit.xml.dist pint.json phpstan.neon.dist
git commit -m "feat(m0): bootstrap composer package and quality tooling"
```

---

### Task 2: Canonical config file and Testbench harness

**Files:**
- Create: `config/alfalaq.php`, `tests/TestCase.php`

- [ ] **Step 1: Write `config/alfalaq.php` verbatim from DESIGN §8.1**

```php
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;

return [
    // Foundation: method presets, with explicit overrides.
    'method' => CalculationMethod::JAKIM->value,
    'madhab' => Madhab::SHAFI->value,
    'high_latitude_rule' => HighLatitudeRule::MIDDLE_OF_NIGHT->value,
    'polar_circle_rule' => PolarCircleRule::NEAREST_LATITUDE->value,
    'fajr_angle' => null,        // null = keep the method preset
    'isha' => null,              // ['type' => 'angle', 'angle' => 18.0] or ['type' => 'interval', 'minutes' => 90]
    'maghrib' => null,           // same shape, minutes after sunset
    'elevation_m' => 0.0,
    'ramadan' => false,          // only valid with UMM_AL_QURA; core validates
    'adjustments' => [],         // ['fajr' => 2, 'isha' => -1], minutes [-60, 60]

    // Location and display. Neither is inferred from the other.
    'coordinates' => [3.1390, 101.6869], // null to require per call
    'timezone' => 'Asia/Kuala_Lumpur',    // display/date interpretation only

    // Feature defaults.
    'qibla' => 'spherical',      // 'spherical' | 'wgs84'
    'calendar' => 'uqu',         // 'tabular' | 'uqu' | 'mabims:MY'
    'mabims_country' => MabimsCountry::MY->value,

    // Opt-in monthly timetable cache.
    'cache' => [
        'enabled' => false,
        'store' => null,         // null = default store
        'ttl' => null,           // null = version-keyed, no expiry needed
        'prefix' => 'alfalaq:',
    ],
];
```

- [ ] **Step 2: Write `tests/TestCase.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var Application */
    protected $app;

    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [AlFalaqServiceProvider::class];
    }

    /**
     * M0 declares no aliases; facade classes and their aliases arrive in M1/M3.
     *
     * @param  Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [];
    }
}
```

- [ ] **Step 3: Verify the config is pure data and syntactically valid**

Run: `php -l config/alfalaq.php && php -l tests/TestCase.php && php -r 'require "vendor/autoload.php"; var_export(require "config/alfalaq.php");' > /dev/null`
Expected: no syntax errors, no fatal error, no output to stderr. The `var_export` proves `config:cache` serialisability.

- [ ] **Step 4: Commit**

```bash
git add config/alfalaq.php tests/TestCase.php
git commit -m "feat(m0): add canonical config and Testbench harness"
```

---

### Task 3: Provider discovery (red → green)

**Files:**
- Test: `tests/DiscoveryTest.php`
- Create: `src/AlFalaqServiceProvider.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;

final class DiscoveryTest extends TestCase
{
    public function test_provider_is_registered_by_testbench(): void
    {
        self::assertNotNull($this->app->getProvider(AlFalaqServiceProvider::class));
    }

    public function test_discovery_manifest_declares_provider_and_no_unimplemented_aliases(): void
    {
        $path = dirname(__DIR__).'/composer.json';

        /** @var array{extra: array{laravel: array{providers: array<int, class-string>, aliases?: array<string, class-string>}}} $manifest */
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [AlFalaqServiceProvider::class],
            $manifest['extra']['laravel']['providers'],
        );
        // Facade aliases are staged into the manifest with their classes in M1/M3.
        self::assertArrayNotHasKey('aliases', $manifest['extra']['laravel']);
    }

    public function test_config_is_merged_at_registration(): void
    {
        self::assertSame('jakim', $this->app['config']->get('alfalaq.method'));
        self::assertFalse($this->app['config']->get('alfalaq.cache.enabled'));
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `vendor/bin/phpunit tests/DiscoveryTest.php`
Expected: FAIL — `Class "AlFalaq\Laravel\AlFalaqServiceProvider" not found`.

- [ ] **Step 3: Write the minimal provider**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use Illuminate\Support\ServiceProvider;

final class AlFalaqServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alfalaq.php' => config_path('alfalaq.php'),
        ], 'alfalaq-config');
    }
}
```

- [ ] **Step 4: Run it to verify it passes**

Run: `vendor/bin/phpunit tests/DiscoveryTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add tests/DiscoveryTest.php src/AlFalaqServiceProvider.php
git commit -m "feat(m0): register provider, merge config, publish tag"
```

---

### Task 4: Typed configuration reader (red → green)

**Files:**
- Test: `tests/ConfigurationTest.php`
- Create: `src/Contracts/AlFalaqConfiguration.php`, `src/AlFalaqConfiguration.php`
- Modify: `src/AlFalaqServiceProvider.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;

final class ConfigurationTest extends TestCase
{
    public function test_defaults_are_read_from_the_canonical_config(): void
    {
        $config = $this->app->make(ConfigurationContract::class);

        self::assertInstanceOf(AlFalaqConfiguration::class, $config);
        self::assertSame(CalculationMethod::JAKIM, $config->method());
        self::assertSame(Madhab::SHAFI, $config->madhab());
        self::assertSame('Asia/Kuala_Lumpur', $config->timezone()->getName());
        self::assertSame(3.1390, $config->coordinates()?->latitude);
        self::assertSame(MabimsCountry::MY, $config->mabimsCountry());
        self::assertSame('uqu', $config->calendarKey());
        self::assertSame('spherical', $config->qiblaModel());
        self::assertSame([
            'enabled' => false,
            'store' => null,
            'ttl' => null,
            'prefix' => 'alfalaq:',
        ], $config->cache());
    }

    public function test_first_level_override_leaves_sibling_keys_intact(): void
    {
        $this->app['config']->set('alfalaq.method', 'egyptian');

        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(CalculationMethod::EGYPTIAN, $config->method());
        self::assertSame(Madhab::SHAFI, $config->madhab());
    }

    public function test_invalid_enum_value_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.method', 'not-a-method');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.method');

        $this->app->make(ConfigurationContract::class)->method();
    }

    public function test_invalid_timezone_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.timezone', 'Mars/Olympus');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.timezone');

        $this->app->make(ConfigurationContract::class)->timezone();
    }

    public function test_invalid_coordinates_throw_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.coordinates', ['not-a-number', 101.6869]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.coordinates');

        $this->app->make(ConfigurationContract::class)->coordinates();
    }

    public function test_invalid_isha_rule_shape_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.isha', ['type' => 'degrees', 'angle' => 18.0]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.isha');

        $this->app->make(ConfigurationContract::class)->isha();
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `vendor/bin/phpunit tests/ConfigurationTest.php`
Expected: FAIL — contract interface not found.

- [ ] **Step 3: Write `src/Contracts/AlFalaqConfiguration.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Contracts\IshaRule;
use AlFalaq\AlFalaq\Prayer\Contracts\MaghribRule;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

interface AlFalaqConfiguration
{
    public function method(): CalculationMethod;

    public function madhab(): Madhab;

    public function highLatitudeRule(): HighLatitudeRule;

    public function polarCircleRule(): PolarCircleRule;

    public function fajrAngle(): ?float;

    public function isha(): ?IshaRule;

    public function maghrib(): ?MaghribRule;

    public function elevationM(): float;

    public function isRamadan(): bool;

    public function adjustments(): PrayerAdjustments;

    public function coordinates(): ?Coordinates;

    public function timezone(): \DateTimeZone;

    public function qiblaModel(): string;

    public function calendarKey(): string;

    public function mabimsCountry(): MabimsCountry;

    /**
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string}
     */
    public function cache(): array;
}
```

- [ ] **Step 4: Write `src/AlFalaqConfiguration.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Contracts\IshaRule;
use AlFalaq\AlFalaq\Prayer\Contracts\MaghribRule;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleMaghrib;
use AlFalaq\AlFalaq\Prayer\Strategies\IntervalIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\MinutesAfterSunsetMaghrib;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use Illuminate\Contracts\Config\Repository;

final class AlFalaqConfiguration implements ConfigurationContract
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(Repository $repository)
    {
        /** @var array<string, mixed> $values */
        $values = $repository->get('alfalaq', []);
        $this->values = $values;
    }

    public function method(): CalculationMethod
    {
        $value = $this->requireString('method');

        return CalculationMethod::tryFrom($value)
            ?? throw $this->invalid('method', $value);
    }

    public function madhab(): Madhab
    {
        $value = $this->requireString('madhab');

        return Madhab::tryFrom($value) ?? throw $this->invalid('madhab', $value);
    }

    public function highLatitudeRule(): HighLatitudeRule
    {
        $value = $this->requireString('high_latitude_rule');

        return HighLatitudeRule::tryFrom($value)
            ?? throw $this->invalid('high_latitude_rule', $value);
    }

    public function polarCircleRule(): PolarCircleRule
    {
        $value = $this->requireString('polar_circle_rule');

        return PolarCircleRule::tryFrom($value)
            ?? throw $this->invalid('polar_circle_rule', $value);
    }

    public function fajrAngle(): ?float
    {
        return $this->optionalFloat('fajr_angle');
    }

    public function isha(): ?IshaRule
    {
        $raw = $this->rawRule('isha');

        if ($raw === null) {
            return null;
        }

        return match ($raw['type']) {
            'angle' => new AngleIsha($this->ruleFloat('isha', $raw, 'angle')),
            'interval' => new IntervalIsha($this->ruleInt('isha', $raw, 'minutes')),
            default => throw $this->invalid('isha', $raw),
        };
    }

    public function maghrib(): ?MaghribRule
    {
        $raw = $this->rawRule('maghrib');

        if ($raw === null) {
            return null;
        }

        return match ($raw['type']) {
            'angle' => new AngleMaghrib($this->ruleFloat('maghrib', $raw, 'angle')),
            'interval' => new MinutesAfterSunsetMaghrib(
                $this->ruleInt('maghrib', $raw, 'minutes'),
            ),
            default => throw $this->invalid('maghrib', $raw),
        };
    }

    public function elevationM(): float
    {
        return $this->requireFloat('elevation_m');
    }

    public function isRamadan(): bool
    {
        $value = $this->values['ramadan'] ?? false;

        if (! is_bool($value)) {
            throw $this->invalid('ramadan', $value);
        }

        return $value;
    }

    public function adjustments(): PrayerAdjustments
    {
        $raw = $this->values['adjustments'] ?? [];

        if (! is_array($raw)) {
            throw $this->invalid('adjustments', $raw);
        }

        $adjustments = PrayerAdjustments::empty();

        foreach ($raw as $prayer => $minutes) {
            $case = is_string($prayer) ? Prayer::tryFrom($prayer) : null;

            if ($case === null || ! is_int($minutes)) {
                throw $this->invalid('adjustments', $raw);
            }

            $adjustments = $adjustments->with($case, $minutes);
        }

        return $adjustments;
    }

    public function coordinates(): ?Coordinates
    {
        $raw = $this->values['coordinates'] ?? null;

        if ($raw === null) {
            return null;
        }

        if (! is_array($raw)) {
            throw $this->invalid('coordinates', $raw);
        }

        return CoordinatesFactory::fromPair($raw, 'alfalaq.coordinates');
    }

    public function timezone(): \DateTimeZone
    {
        $name = $this->requireString('timezone');

        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            throw $this->invalid('timezone', $name);
        }
    }

    public function qiblaModel(): string
    {
        $model = $this->requireString('qibla');

        return match ($model) {
            'spherical', 'wgs84' => $model,
            default => throw $this->invalid('qibla', $model),
        };
    }

    public function calendarKey(): string
    {
        $key = $this->requireString('calendar');

        if ($key !== 'tabular' && $key !== 'uqu' && ! str_starts_with($key, 'mabims:')) {
            throw $this->invalid('calendar', $key);
        }

        if (str_starts_with($key, 'mabims:')) {
            $this->mabimsFromKey($key);
        }

        return $key;
    }

    public function mabimsCountry(): MabimsCountry
    {
        return $this->mabimsFromKey($this->requireString('mabims_country'));
    }

    /**
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string}
     */
    public function cache(): array
    {
        $raw = $this->values['cache'] ?? [];

        if (! is_array($raw)) {
            throw $this->invalid('cache', $raw);
        }

        $enabled = $raw['enabled'] ?? false;
        $store = $raw['store'] ?? null;
        $ttl = $raw['ttl'] ?? null;
        $prefix = $raw['prefix'] ?? 'alfalaq:';

        if (! is_bool($enabled) || ($store !== null && ! is_string($store))
            || ($ttl !== null && ! is_int($ttl)) || ! is_string($prefix)) {
            throw $this->invalid('cache', $raw);
        }

        return ['enabled' => $enabled, 'store' => $store, 'ttl' => $ttl, 'prefix' => $prefix];
    }

    private function mabimsFromKey(string $key): MabimsCountry
    {
        $code = str_starts_with($key, 'mabims:') ? substr($key, 7) : $key;

        return MabimsCountry::tryFrom(strtoupper($code))
            ?? throw $this->invalid('mabims_country', $key);
    }

    private function requireString(string $key): string
    {
        $value = $this->values[$key] ?? null;

        if (! is_string($value)) {
            throw $this->invalid($key, $value);
        }

        return $value;
    }

    private function requireFloat(string $key): float
    {
        $value = $this->values[$key] ?? null;

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $value);
        }

        return (float) $value;
    }

    private function optionalFloat(string $key): ?float
    {
        $value = $this->values[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $value);
        }

        return (float) $value;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rawRule(string $key): ?array
    {
        $raw = $this->values[$key] ?? null;

        if ($raw === null) {
            return null;
        }

        if (! is_array($raw) || ! isset($raw['type'])) {
            throw $this->invalid($key, $raw);
        }

        /** @var array<string, mixed> $raw */
        return $raw;
    }

    /** @param array<string, mixed> $raw */
    private function ruleFloat(string $key, array $raw, string $field): float
    {
        $value = $raw[$field] ?? null;

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $raw);
        }

        return (float) $value;
    }

    /** @param array<string, mixed> $raw */
    private function ruleInt(string $key, array $raw, string $field): int
    {
        $value = $raw[$field] ?? null;

        if (! is_int($value)) {
            throw $this->invalid($key, $raw);
        }

        return $value;
    }

    private function invalid(string $key, mixed $value): ValidationException
    {
        return new ValidationException(sprintf(
            'Invalid alfalaq.%s: %s.',
            $key,
            is_scalar($value) ? (string) $value : get_debug_type($value),
        ));
    }
}
```

`mabimsFromKey()` is the single resolver for both `calendar: 'mabims:MY'` and `mabims_country`, so the §8.3 grammar and the country scalar cannot drift apart.

- [ ] **Step 5: Bind the reader in `register()`**

Insert into `AlFalaqServiceProvider::register()` after `mergeConfigFrom`:

```php
        $this->app->singleton(
            \AlFalaq\Laravel\Contracts\AlFalaqConfiguration::class,
            fn (\Illuminate\Contracts\Container\Container $app): \AlFalaq\Laravel\AlFalaqConfiguration => new \AlFalaq\Laravel\AlFalaqConfiguration(
                $app->make(\Illuminate\Contracts\Config\Repository::class),
            ),
        );
```

Add the imports `AlFalaq\Laravel\AlFalaqConfiguration`, `AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract`, `Illuminate\Contracts\Config\Repository`, `Illuminate\Contracts\Container\Container` and use the short names in the closure signature instead of FQCNs.

- [ ] **Step 6: Run the tests**

Run: `vendor/bin/phpunit tests/ConfigurationTest.php && vendor/bin/phpunit tests/DiscoveryTest.php`
Expected: PASS (5 + 3 tests).

- [ ] **Step 7: Commit**

```bash
git add src/Contracts/AlFalaqConfiguration.php src/AlFalaqConfiguration.php src/AlFalaqServiceProvider.php tests/ConfigurationTest.php
git commit -m "feat(m0): add typed lazy config reader and validation"
```

---

### Task 5: Factories (red → green)

**Files:**
- Test: `tests/FactoryTest.php`
- Create: `src/Factories/CalculationParametersFactory.php`, `src/Factories/CoordinatesFactory.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

final class FactoryTest extends TestCase
{
    public function test_parameters_factory_uses_the_configured_preset(): void
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $values = $parameters->toArray();

        self::assertSame('jakim', $values['method']);
        self::assertSame('shafi', $values['madhab']);
        self::assertSame(0.0, $values['elevation_m']);
    }

    public function test_parameters_factory_applies_call_overrides_on_top_of_config(): void
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from([
            'method' => 'egyptian',
            'madhab' => 'hanafi',
            'fajr_angle' => 19.5,
        ]);
        $values = $parameters->toArray();

        self::assertSame('egyptian', $values['method']);
        self::assertSame('hanafi', $values['madhab']);
        self::assertSame(19.5, $values['fajr_angle_degrees']);
    }

    public function test_parameters_factory_for_method_uses_that_presets_defaults(): void
    {
        $factory = $this->app->make(CalculationParametersFactory::class);

        self::assertSame(
            CalculationMethod::QATAR->value,
            $factory->for(CalculationMethod::QATAR)->toArray()['method'],
        );
        self::assertSame(
            CalculationMethod::KARACHI->value,
            $factory->for('karachi')->toArray()['method'],
        );
    }

    public function test_unknown_override_key_throws_validation_exception_naming_the_key(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameters.unknown_key');

        $this->app->make(CalculationParametersFactory::class)->from(['unknown_key' => 1]);
    }

    public function test_coordinates_factory_accepts_pairs_and_uses_config_default(): void
    {
        $factory = $this->app->make(CoordinatesFactory::class);

        self::assertSame(3.1390, $factory->from([3.1390, 101.6869])?->latitude);
        self::assertEquals(
            Coordinates::fromDegrees(1.3521, 103.8198),
            $factory->from(null, [1.3521, 103.8198]),
        );
        self::assertNull($factory->from(null));
    }

    public function test_coordinates_factory_rejects_non_numeric_pair(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(CoordinatesFactory::class)->from(['3.1390', '101.6869']);
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `vendor/bin/phpunit tests/FactoryTest.php`
Expected: FAIL — factory classes not found.

- [ ] **Step 3: Write `src/Factories/CalculationParametersFactory.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Factories;

use AlFalaq\AlFalaq\Prayer\Contracts\IshaRule;
use AlFalaq\AlFalaq\Prayer\Contracts\MaghribRule;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleMaghrib;
use AlFalaq\AlFalaq\Prayer\Strategies\IntervalIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\MinutesAfterSunsetMaghrib;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;

final readonly class CalculationParametersFactory
{
    private const KEYS = [
        'method', 'madhab', 'high_latitude_rule', 'polar_circle_rule',
        'fajr_angle', 'isha', 'maghrib', 'elevation_m', 'ramadan', 'adjustments',
    ];

    public function __construct(private AlFalaqConfiguration $configuration) {}

    /**
     * @param array<string, mixed> $overrides
     */
    public function from(array $overrides = []): CalculationParameters
    {
        $method = $this->methodFrom($overrides['method'] ?? null) ?? $this->configuration->method();
        $base = $method->defaultParameters();

        $configured = [
            'madhab' => $this->configuration->madhab(),
            'high_latitude_rule' => $this->configuration->highLatitudeRule(),
            'polar_circle_rule' => $this->configuration->polarCircleRule(),
            'fajr_angle' => $this->configuration->fajrAngle(),
            'isha' => $this->configuration->isha(),
            'maghrib' => $this->configuration->maghrib(),
            'elevation_m' => $this->configuration->elevationM(),
            'ramadan' => $this->configuration->isRamadan(),
            'adjustments' => $this->configuration->adjustments(),
        ];

        return $this->apply($base, array_merge($configured, $this->normalise($overrides)));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function for(string|CalculationMethod $method, array $overrides = []): CalculationParameters
    {
        return $this->from(array_merge($overrides, ['method' => $method]));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function normalise(array $overrides): array
    {
        foreach (array_keys($overrides) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new ValidationException(sprintf('Unknown parameters.%s override.', $key));
            }
        }

        $out = $overrides;

        if (isset($out['method'])) {
            $out['method'] = $this->methodFrom($out['method']);
        }
        if (isset($out['madhab'])) {
            $out['madhab'] = $this->enum($out['madhab'], Madhab::class, 'madhab');
        }
        if (isset($out['high_latitude_rule'])) {
            $out['high_latitude_rule'] = $this->enum(
                $out['high_latitude_rule'],
                HighLatitudeRule::class,
                'high_latitude_rule',
            );
        }
        if (isset($out['polar_circle_rule'])) {
            $out['polar_circle_rule'] = $this->enum(
                $out['polar_circle_rule'],
                PolarCircleRule::class,
                'polar_circle_rule',
            );
        }
        if (array_key_exists('fajr_angle', $out) && $out['fajr_angle'] !== null) {
            $out['fajr_angle'] = $this->floatValue($out['fajr_angle'], 'fajr_angle');
        }
        if (isset($out['isha'])) {
            $out['isha'] = $this->isha($out['isha']);
        }
        if (isset($out['maghrib'])) {
            $out['maghrib'] = $this->maghrib($out['maghrib']);
        }
        if (array_key_exists('elevation_m', $out) && $out['elevation_m'] !== null) {
            $out['elevation_m'] = $this->floatValue($out['elevation_m'], 'elevation_m');
        }
        if (array_key_exists('ramadan', $out) && ! is_bool($out['ramadan'])) {
            throw new ValidationException('Invalid parameters.ramadan: expected bool.');
        }
        if (array_key_exists('adjustments', $out)) {
            $out['adjustments'] = $this->adjustments($out['adjustments']);
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    private function apply(CalculationParameters $parameters, array $values): CalculationParameters
    {
        $madhab = $values['madhab'] ?? null;
        if ($madhab instanceof Madhab) {
            $parameters = $parameters->withMadhab($madhab);
        }

        $highLatitude = $values['high_latitude_rule'] ?? null;
        if ($highLatitude instanceof HighLatitudeRule) {
            $parameters = $parameters->withHighLatitudeRule($highLatitude);
        }

        $polarCircle = $values['polar_circle_rule'] ?? null;
        if ($polarCircle instanceof PolarCircleRule) {
            $parameters = $parameters->withPolarCircleRule($polarCircle);
        }

        $fajr = $values['fajr_angle'] ?? null;
        if (is_int($fajr) || is_float($fajr)) {
            $parameters = $parameters->withFajrAngle((float) $fajr);
        }

        $isha = $values['isha'] ?? null;
        if ($isha instanceof IshaRule) {
            $parameters = $parameters->withIshaRule($isha);
        }

        $maghrib = $values['maghrib'] ?? null;
        if ($maghrib instanceof MaghribRule) {
            $parameters = $parameters->withMaghribRule($maghrib);
        }

        $elevation = $values['elevation_m'] ?? null;
        if (is_int($elevation) || is_float($elevation)) {
            $parameters = $parameters->withElevationM((float) $elevation);
        }

        $ramadan = $values['ramadan'] ?? null;
        if (is_bool($ramadan)) {
            $parameters = $parameters->withRamadan($ramadan);
        }

        $adjustments = $values['adjustments'] ?? null;
        if ($adjustments instanceof PrayerAdjustments) {
            $parameters = $parameters->withAdjustments($adjustments);
        }

        return $parameters;
    }

    private function methodFrom(mixed $value): ?CalculationMethod
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof CalculationMethod) {
            return $value;
        }

        return $this->enum($value, CalculationMethod::class, 'method');
    }

    /**
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return T
     */
    private function enum(mixed $value, string $enum, string $key): \BackedEnum
    {
        if (! is_string($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected string.', $key));
        }

        return $enum::tryFrom($value)
            ?? throw new ValidationException(sprintf('Invalid parameters.%s: %s.', $key, $value));
    }

    private function floatValue(mixed $value, string $key): float
    {
        if (! is_int($value) && ! is_float($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected number.', $key));
        }

        return (float) $value;
    }

    private function isha(mixed $value): IshaRule
    {
        if (! is_array($value) || ! isset($value['type'])) {
            throw new ValidationException('Invalid parameters.isha: expected rule array.');
        }

        return match ($value['type']) {
            'angle' => new AngleIsha($this->floatValue($value['angle'] ?? null, 'isha.angle')),
            'interval' => new IntervalIsha($this->intValue($value['minutes'] ?? null, 'isha.minutes')),
            default => throw new ValidationException('Invalid parameters.isha.type.'),
        };
    }

    private function maghrib(mixed $value): MaghribRule
    {
        if (! is_array($value) || ! isset($value['type'])) {
            throw new ValidationException('Invalid parameters.maghrib: expected rule array.');
        }

        return match ($value['type']) {
            'angle' => new AngleMaghrib($this->floatValue($value['angle'] ?? null, 'maghrib.angle')),
            'interval' => new MinutesAfterSunsetMaghrib(
                $this->intValue($value['minutes'] ?? null, 'maghrib.minutes'),
            ),
            default => throw new ValidationException('Invalid parameters.maghrib.type.'),
        };
    }

    private function intValue(mixed $value, string $key): int
    {
        if (! is_int($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected int.', $key));
        }

        return $value;
    }

    private function adjustments(mixed $value): PrayerAdjustments
    {
        if (! is_array($value)) {
            throw new ValidationException('Invalid parameters.adjustments: expected array.');
        }

        $adjustments = PrayerAdjustments::empty();

        foreach ($value as $prayer => $minutes) {
            $case = is_string($prayer) ? Prayer::tryFrom($prayer) : null;

            if ($case === null || ! is_int($minutes)) {
                throw new ValidationException(sprintf('Invalid parameters.adjustments: %s.', (string) $prayer));
            }

            $adjustments = $adjustments->with($case, $minutes);
        }

        return $adjustments;
    }
}
```

- [ ] **Step 4: Write `src/Factories/CoordinatesFactory.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Factories;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

final class CoordinatesFactory
{
    /**
     * @param  array<int, mixed>|null  $value
     * @param  array<int, mixed>|null  $configDefault
     */
    public function from(Coordinates|array|null $value, ?array $configDefault = null): ?Coordinates
    {
        if ($value instanceof Coordinates) {
            return $value;
        }

        if ($value === null) {
            return $configDefault === null ? null : self::fromPair($configDefault, 'alfalaq.coordinates');
        }

        return self::fromPair($value, 'coordinates');
    }

    /**
     * Single source of truth for pair shape and numeric validation.
     *
     * @param  array<array-key, mixed>  $pair
     */
    public static function fromPair(array $pair, string $key = 'coordinates'): Coordinates
    {
        if (count($pair) !== 2 || ! array_key_exists(0, $pair) || ! array_key_exists(1, $pair)) {
            throw new ValidationException(sprintf('Invalid %s: expected [latitude, longitude].', $key));
        }

        foreach ($pair as $axis) {
            if (! is_int($axis) && ! is_float($axis)) {
                throw new ValidationException(sprintf('Invalid %s: expected numeric degrees.', $key));
            }
        }

        return Coordinates::fromDegrees($pair[0], $pair[1]);
    }
}
```

- [ ] **Step 5: Bind both factories as singletons in `register()`**

```php
        $this->app->singleton(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class);
        $this->app->singleton(\AlFalaq\Laravel\Factories\CoordinatesFactory::class);
```

Use imported short class names. Constructor injection supplies `AlFalaqConfiguration` automatically.

- [ ] **Step 6: Run the tests**

Run: `vendor/bin/phpunit tests/FactoryTest.php`
Expected: PASS (6 tests). If `withElevationM()` reports a core `ValidationException` for the configured `0.0`, check the wither's accepted type in core `src/Prayer/ValueObjects/CalculationParameters.php` and adjust the config reader's `elevationM()` return to match — do not relax validation.

- [ ] **Step 7: Commit**

```bash
git add src/Factories tests/FactoryTest.php src/AlFalaqServiceProvider.php
git commit -m "feat(m0): add parameter and coordinate factories"
```

---

### Task 6: Clock seam (red → green)

**Files:**
- Test: `tests/ClockTest.php`, `tests/ClockSpyTest.php`
- Create: `tests/Doubles/SpyClock.php`, `tests/Doubles/SpyClockProvider.php`
- Create: `src/Contracts/Clock.php`, `src/Clock/LaravelClock.php`
- Modify: `src/AlFalaqServiceProvider.php`

- [ ] **Step 1: Write the failing tests**

`tests/ClockTest.php` — keeps the default binding and freezes Laravel's test clock:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Support\Facades\Date;

final class ClockTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_laravel_clock_returns_an_immutable_zero_offset_utc_instant(): void
    {
        Date::setTestNow('2025-03-01 12:34:56');

        $now = $this->app->make(Clock::class)->nowUtc();

        self::assertInstanceOf(\DateTimeImmutable::class, $now);
        self::assertSame('2025-03-01 12:34:56', $now->format('Y-m-d H:i:s'));
        self::assertSame(0, $now->getOffset());
    }
}
```

`tests/ClockSpyTest.php` — registers the spy provider *after* the package provider so the spy's singleton replaces the package's `Clock` binding:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use AlFalaq\Laravel\Tests\Doubles\SpyClock;
use AlFalaq\Laravel\Tests\Doubles\SpyClockProvider;
use Illuminate\Foundation\Application;

final class ClockSpyTest extends TestCase
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [AlFalaqServiceProvider::class, SpyClockProvider::class];
    }

    protected function setUp(): void
    {
        SpyClock::$calls = 0;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        SpyClock::$calls = 0;
        parent::tearDown();
    }

    public function test_no_clock_read_happens_during_boot_or_service_construction(): void
    {
        self::assertInstanceOf(SpyClock::class, $this->app->make(Clock::class));

        $this->app->make(CalculationParametersFactory::class);
        $this->app->make(CoordinatesFactory::class);

        self::assertSame(0, SpyClock::$calls);
    }
}
```

`tests/Doubles/SpyClock.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Contracts\Clock;

final class SpyClock implements Clock
{
    public static int $calls = 0;

    public function nowUtc(): \DateTimeImmutable
    {
        self::$calls++;

        return new \DateTimeImmutable('2025-03-01 12:34:56', new \DateTimeZone('UTC'));
    }
}
```

`tests/Doubles/SpyClockProvider.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

final class SpyClockProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, fn (Container $app): Clock => new SpyClock());
    }
}
```

Two separate test classes keep the spy binding from contaminating the default-clock test.

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/phpunit --filter Clock`
Expected: FAIL — `AlFalaq\Laravel\Contracts\Clock` not found.

- [ ] **Step 3: Write `src/Contracts/Clock.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

interface Clock
{
    /**
     * Explicit, zero-offset UTC instant at the application edge.
     */
    public function nowUtc(): \DateTimeImmutable;
}
```

- [ ] **Step 4: Write `src/Clock/LaravelClock.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Clock;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Support\Facades\Date;

final class LaravelClock implements Clock
{
    public function nowUtc(): \DateTimeImmutable
    {
        $now = Date::now('UTC')->toImmutable();

        if ($now->getOffset() !== 0) {
            throw new \RuntimeException('LaravelClock must return a zero-offset UTC instant.');
        }

        return $now;
    }
}
```

`Date::now()` honours Laravel's test clock, so tests can freeze time without touching the domain.

- [ ] **Step 5: Bind the clock as a singleton in `register()`**

```php
        $this->app->singleton(\AlFalaq\Laravel\Contracts\Clock::class, \AlFalaq\Laravel\Clock\LaravelClock::class);
```

- [ ] **Step 6: Run the tests**

Run: `vendor/bin/phpunit --filter Clock`
Expected: PASS (2 tests).

- [ ] **Step 7: Commit**

```bash
git add src/Contracts/Clock.php src/Clock/LaravelClock.php src/AlFalaqServiceProvider.php tests/ClockTest.php tests/ClockSpyTest.php tests/Doubles
git commit -m "feat(m0): add edge clock contract and Laravel clock"
```

---

### Task 7: Complete container bindings and M0 gates

**Files:**
- Modify: `src/AlFalaqServiceProvider.php`
- Test: `tests/BindingTest.php`, `tests/ConfigCacheTest.php`, `tests/BoundaryTest.php`

- [ ] **Step 1: Write the failing tests**

`tests/BindingTest.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Clock\LaravelClock;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use PHPUnit\Framework\Attributes\DataProvider;

final class BindingTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function singletonBindings(): array
    {
        return [
            'config reader' => [ConfigurationContract::class],
            'clock' => [Clock::class],
            'parameter factory' => [CalculationParametersFactory::class],
            'coordinate factory' => [CoordinatesFactory::class],
            'next prayer' => [NextPrayerResolver::class],
            'qibla' => [QiblaCalculator::class],
            'crescent' => [CrescentCalculator::class],
            'hijri converter' => [GregorianToHijriConverter::class],
        ];
    }

    /**
     * @param class-string $abstract
     */
    #[DataProvider('singletonBindings')]
    public function test_singleton_bindings_resolve_to_the_same_instance(string $abstract): void
    {
        $first = $this->app->make($abstract);
        $second = $this->app->make($abstract);

        self::assertSame($first, $second);
    }

    public function test_config_reader_resolves_to_the_package_implementation(): void
    {
        self::assertInstanceOf(AlFalaqConfiguration::class, $this->app->make(ConfigurationContract::class));
        self::assertInstanceOf(LaravelClock::class, $this->app->make(Clock::class));
    }

    public function test_prayer_calculator_and_timetable_are_transient(): void
    {
        self::assertNotSame(
            $this->app->make(PrayerTimesCalculator::class),
            $this->app->make(PrayerTimesCalculator::class),
        );
        self::assertNotSame(
            $this->app->make(TimetableService::class),
            $this->app->make(TimetableService::class),
        );
    }

    public function test_timetable_honours_per_call_parameters(): void
    {
        $timetable = $this->app->make(TimetableService::class);
        $factory = $this->app->make(CalculationParametersFactory::class);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $configParameters = $factory->from();
        $callParameters = $factory->from(['high_latitude_rule' => 'seventh_of_night']);

        $configFajr = $timetable->monthly($coordinates, 2025, 6, $configParameters)[14]
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');
        $callFajr = $timetable->monthly($coordinates, 2025, 6, $callParameters)[14]
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');
        $derivedFajr = PrayerTimesCalculator::defaultFor($callParameters)
            ->calculate($coordinates, CivilDate::fromYmd(2025, 6, 15), $callParameters)
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');

        self::assertNotSame($configFajr, $callFajr);
        self::assertSame($derivedFajr, $callFajr);
    }
}
```

`tests/ConfigCacheTest.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;

use function Orchestra\Testbench\artisan;

final class ConfigCacheTest extends TestCase
{
    public function test_config_file_contains_only_serialisable_data(): void
    {
        $path = dirname(__DIR__).'/config/alfalaq.php';
        $source = (string) file_get_contents($path);

        self::assertStringNotContainsString('function (', $source);
        self::assertStringNotContainsString('fn(', $source);
        self::assertStringNotContainsString('env(', $source);

        $values = require $path;
        $temp = tempnam(sys_get_temp_dir(), 'alfalaq-config-');
        self::assertNotFalse($temp);

        try {
            file_put_contents($temp, '<?php return '.var_export($values, true).';');
            self::assertSame($values, require $temp);
        } finally {
            unlink($temp);
        }
    }

    public function test_config_cache_command_succeeds_and_provider_still_resolves(): void
    {
        try {
            self::assertSame(0, artisan($this, 'config:cache'));

            self::assertSame(
                CalculationMethod::JAKIM,
                $this->app->make(ConfigurationContract::class)->method(),
            );
        } finally {
            self::assertSame(0, artisan($this, 'config:clear'));
        }
    }
}
```

`tempnam()` is used instead of a `data://` stream because `allow_url_include` is disabled by default; a real temp file round-trip proves `var_export` serialisability.

`tests/BoundaryTest.php`:

```php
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
```

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/phpunit --filter 'BindingTest|ConfigCacheTest|BoundaryTest'`
Expected: FAIL — transient assertions fail; singleton bindings for core services are missing.

- [ ] **Step 3: Complete `src/AlFalaqServiceProvider.php`**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\Laravel\Clock\LaravelClock;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

final class AlFalaqServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq');

        $this->app->singleton(
            ConfigurationContract::class,
            fn (Container $app): ConfigurationContract => new AlFalaqConfiguration(
                $app->make(Repository::class),
            ),
        );
        $this->app->singleton(Clock::class, LaravelClock::class);
        $this->app->singleton(CalculationParametersFactory::class);
        $this->app->singleton(CoordinatesFactory::class);

        $this->app->singleton(
            NextPrayerResolver::class,
            fn (): NextPrayerResolver => NextPrayerResolver::default(),
        );
        $this->app->singleton(
            QiblaCalculator::class,
            fn (Container $app): QiblaCalculator => $app->make(ConfigurationContract::class)->qiblaModel() === 'wgs84'
                ? QiblaCalculator::wgs84()
                : QiblaCalculator::default(),
        );
        $this->app->singleton(
            CrescentCalculator::class,
            fn (): CrescentCalculator => CrescentCalculator::default(),
        );
        $this->app->singleton(
            GregorianToHijriConverter::class,
            fn (): GregorianToHijriConverter => GregorianToHijriConverter::default(),
        );

        // D08: parameter-derived calculators must never be singletons. This binding
        // is a config-derived convenience only; per-call calculations must use
        // ::defaultFor($params) with the caller's parameters.
        $this->app->bind(
            PrayerTimesCalculator::class,
            fn (Container $app): PrayerTimesCalculator => PrayerTimesCalculator::defaultFor(
                $app->make(CalculationParametersFactory::class)->from(),
            ),
        );
        // No injected calculator: core TimetableService::monthly() derives its
        // strategies from the per-call CalculationParameters (D08). M1 services
        // must pass parameters from CalculationParametersFactory::from().
        $this->app->bind(
            TimetableService::class,
            fn (): TimetableService => TimetableService::default(),
        );
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alfalaq.php' => config_path('alfalaq.php'),
        ], 'alfalaq-config');
    }
}
```

`OffsetStore` is intentionally not bound: §7.1 binds it only when the host application supplies one, and M3's `HijriService` will resolve it optionally. No clock read, file read, or calculation occurs here.

- [ ] **Step 4: Run the M0 suite**

Run: `vendor/bin/phpunit`
Expected: PASS (Discovery 3 + Configuration 5 + Factory 6 + Clock 2 + Binding 10 + ConfigCache 2 + Boundary = one per source file).

If `config:cache` in Testbench cannot find `bootstrap/cache`, create that directory under the Testbench skeleton or replace the second `ConfigCacheTest` method with a shell check (`vendor/bin/testbench config:cache && vendor/bin/testbench config:clear`) run explicitly in Task 8 — do not delete the serialisability test.

- [ ] **Step 5: Commit**

```bash
git add src/AlFalaqServiceProvider.php tests/BindingTest.php tests/ConfigCacheTest.php tests/BoundaryTest.php
git commit -m "feat(m0): bind all M0 container keys and add gate tests"
```

---

### Task 8: Quality gate and documentation sync

**Files:**
- Modify: `README.md`

- [ ] **Step 1: Run all four gates**

Run: `vendor/bin/phpunit`
Expected: all tests PASS.

Run: `vendor/bin/pint --test`
Expected: no style violations. If Pint reports changes, run `vendor/bin/pint` once, review the diff, then re-run `--test`.

Run: `vendor/bin/phpstan analyse --no-progress`
Expected: no errors at level max across both `src/` and `tests/`. Fix real type errors by narrowing (instanceof checks, typed `@var`, explicit `@param` shapes). Never add a blanket ignore and never lower the level. The base `TestCase` narrows `$app` to `Application` so tests can call `$this->app->make()` safely.

Run: `composer validate --strict`
Expected: `./composer.json is valid`.

Run: `git status --short` and confirm no file under the core repository was touched and no `AlFalaq\AlFalaq\` namespace was added.

- [ ] **Step 2: Add an implementation-status note to `README.md`**

Append a short section after the existing introduction:

```markdown
## Implementation status

M0 (foundation) is implemented on branch `feat/m0-foundation`: auto-discovered provider, publishable config, typed config reader, parameter/coordinate factories, edge clock seam, and all M0 container bindings. Facade classes and their aliases arrive with the facades in M1–M3, so no alias points at a missing class. Calculator facades and public API methods also arrive in M1–M3 (see `DESIGN.md` §22). This package is not yet production-ready; do not depend on it until `v0.1.0` is tagged.
```

- [ ] **Step 3: Commit**

```bash
git add README.md phpstan.neon.dist
git commit -m "docs(m0): record foundation status and pass quality gates"
```

---

## Self-review (run before execution; see end of file for result)

- **Spec coverage:** §4 discovery/config/cache constraints → Tasks 1, 2, 7; §7 register/boot → Tasks 3, 7; §8 config → Tasks 2, 4; §9 container table → Task 7; §10 clock → Task 6; §13 factories → Task 5; §18.2 Discovery/Configuration/ConfigCache/Boundary → Tasks 3, 4, 7; Clock → Task 6. Parity/Facade/Timezone/Hijri/Cache groups are M1–M3 and intentionally absent.
- **Placeholder scan:** none — every code step has full file contents.
- **Type consistency:** `AlFalaqConfiguration` contract vs implementation method names match; both factories consume `Contracts\AlFalaqConfiguration`; `Clock::nowUtc(): \DateTimeImmutable` is identical in contract, implementation, and spy.
- **Dependency DAG:** 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8. Every consumed class is produced by an earlier task.
- **QA:** each task has a concrete command and expected result.

### Executability verdict: `[OKAY]`

Re-read from disk after writing. Verified references: all core FQCNs and factory methods (`NextPrayerResolver::default()`, `QiblaCalculator::default()/wgs84()`, `CrescentCalculator::default()`, `GregorianToHijriConverter::default()`, `PrayerTimesCalculator::defaultFor()`, `TimetableService::__construct(?PrayerTimesCalculatorInterface)`) exist in core v0.5.0; enum cases and `MabimsCountry::MY` exist; `larastan/larastan` v3 and `orchestra/testbench` v10/v11 are published; Context7 confirmed `extra.laravel` discovery, first-level `mergeConfigFrom`, `publishes()` tags, Testbench `getPackageProviders()`/`getPackageAliases()`, and `artisan()`.

Three blockers were found and fixed inline before execution:
1. Task 4's private `rule()` returned `IshaRule|MaghribRule|null` into two narrower public return types — split into typed `isha()`/`maghrib()` plus `rawRule()`.
2. Task 6 mixed the spy and default clock bindings in one class — split into `ClockTest` and `ClockSpyTest`.
3. Task 7's `ConfigCacheTest` required a `data://` stream (blocked by `allow_url_include=0`) and resolved the concrete class instead of the bound contract — switched to a temp-file round-trip and `ConfigurationContract`, with `config:clear` in `finally`.

**Parallelism map:** `SEQUENTIAL: Task1 → Task2 → Task3 → Task4 → Task5 → Task6 → Task7 → Task8` — every task consumes classes or config produced by the previous ones. No parallelizable pairs in M0.

### Post-execution sync (plan brought back in line with shipped code)

The steps above now reflect what is actually on branch `feat/m0-foundation`, including these execution adaptations and review fixes:

1. PHPUnit 13 removed docblock `@dataProvider`; tests use `#[DataProvider(...)]` attributes.
2. Paths use `dirname(__DIR__)` — `dirname(__DIR__, 2)` overshot the package root.
3. Task 2's config serialisability check requires `vendor/autoload.php` first.
4. PHPStan max found real errors: `rawRule()` needed a typed `@var`, `apply()` needed `instanceof` narrowing, `CoordinatesFactory::from()` needed an iterable value type, and `normalise()` dropped an already-narrowed `is_string()` check.
5. **Review fix — D08:** `TimetableService` is bound to `TimetableService::default()` (no injected calculator) so core derives strategies from per-call `CalculationParameters`; a 60°N regression test asserts the caller's `high_latitude_rule` changes Fajr. The `PrayerTimesCalculator` binding is documented as a config-derived convenience only.
6. **Review fix — aliases:** the five facade aliases were removed from `extra.laravel`; they are staged with their classes in M1/M3. `DiscoveryTest` now asserts no aliases in M0.
7. **Review fix — coordinates:** validation was unified in `CoordinatesFactory::fromPair()` (now public static with an error-key argument); `AlFalaqConfiguration::coordinates()` delegates to it so malformed config names `alfalaq.coordinates`.
8. **Review fix — analysis coverage:** `phpstan.neon.dist` analyses `tests/` too; the base `TestCase` narrows `$app`, `ConfigCacheTest` uses Testbench's `artisan()` helper, and `BoundaryTest` narrows `SplFileInfo`.
9. **Review fix — docs:** README now states quality gates are enforced, not planned.

Evidence for the review fixes: `/tmp/opencode/repro_timetable.php` printed `22:53` vs `00:44`; `/tmp/opencode/repro_config.php` printed `Invalid latitude: expected finite float, got string` before the fix and `Invalid alfalaq.coordinates: expected numeric degrees` after; the alias threw `ErrorException: Class "AlFalaq\Laravel\Facades\PrayerTimes" not found`.

### CI governance enforcement (post-M0)

`.github/workflows/ci.yml` enforces four jobs: quality gates, a three-leg Laravel/PHP matrix, line coverage, and mutation score. Local equivalents are wired as Composer scripts (`composer ci` runs all of them).

- **Coverage:** PHPUnit writes Clover XML; `tools/check-coverage.php` fails below **95%** lines (PHPUnit 13 has no XML threshold element). Baseline was 72.72%; after branch-focused tests it is 99.30% (282/284).
- **Mutation:** `infection.json5` + `composer infection` enforce **min-msi=90**. Baseline was 89%; after strengthening assertions it is ~90.84% (248/273 killed, 100% mutation coverage).
- **Architecture/docs:** `tests/GovernanceTest.php` enforces strict types, no debug calls, final concrete classes, layer import rules, prose summaries on contract methods, and `php -l` on README PHP snippets. Kept as PHPUnit tests rather than introducing Pest — the suite is PHPUnit and mixing runners in one suite is forbidden.
- **Manifest/deps:** `composer normalize --dry-run` and `shipmonk/composer-dependency-analyser` (with a narrow config for the Illuminate split packages provided by `laravel/framework` in dev).
- **Modernisation:** Rector with the PHP 8.4 set in dry-run mode; its two suggestions (arrow function, readonly factory) were applied.
- **PHPStan:** level max over `src/` and `tests/`, plus `checkMissingCallableSignature`, `checkTooWideThrowTypesInProtectedAndPublicMethods`, and `exceptions.reportUncheckedExceptionDeadCatch`.
- **Deliberate omission:** `DeferrableProvider` is not implemented — DESIGN §7 requires config merging and facade-facing bindings on every boot.

Verified locally: `XDEBUG_MODE=off composer ci` exits 0 with 133 tests, 99.30% line coverage and MSI above the 90% gate.
