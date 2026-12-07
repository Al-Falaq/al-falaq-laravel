# M1 — Prayer & Qibla Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship the first usable public API of `al-falaq/laravel`: single-day prayer times, Qibla, their opt-in metadata siblings, and the `AlFalaq` / `PrayerTimes` / `Qibla` facades, with parity and facade-mocking gates green.

**Architecture:** M0's config reader, factories, clock seam and container bindings stay unchanged in responsibility. M1 adds two focused stateless services, a small edge date resolver, an `AlFalaqService` aggregate contract implemented by `AlFalaqManager`, and three thin facades. All astronomy and all result objects come from `al-falaq/al-falaq` unchanged; the adapter only normalises inputs at the edge. Per D08, `PrayerTimesCalculator` is always created with `::defaultFor($parameters)` from the caller's parameters — never from the container's config-derived convenience binding — and Qibla's geodesy is selected per call from an allow-listed model.

**Tech Stack:** PHP 8.2+, Laravel 12/13, `al-falaq/al-falaq` ^0.5.0 || ^0.6.0, Orchestra Testbench 10/11, PHPUnit 11/12/13, PHPStan max + Larastan, Pint, Rector, Infection (95% MSI), 95% line coverage.

---

## Global constraints (inherit into every task)

- Branch: `feat/m1-prayer-qibla`. Never modify `/home/leonidas/.local/share/opencode/repos/github.com/Al-Falaq/al-falaq`.
- `declare(strict_types=1)` in every PHP file; PSR-4 `AlFalaq\Laravel\` → `src/`, `AlFalaq\Laravel\Tests\` → `tests/`; one class per file; all concrete classes `final`.
- No `AlFalaq\AlFalaq\Astro\` import, no class declared under `AlFalaq\AlFalaq\`, no framework type passed into a core signature, no `env()` or `config_path()` in `src/`, no `dd`/`dump`/`var_dump`.
- No clock read in `register()`, constructors or factories. The `Clock` seam is read only when the caller omits `$date`.
- Core exceptions propagate unchanged. Adapter input errors throw `AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException` naming the offending key.
- Return only core value objects; no wrapper DTOs. Compact methods stay compact; provenance is opt-in through `*WithMetadata()` siblings.
- Commit after every task. Commit messages: `feat(m1): ...`.
- Gate after every task: `composer pint && composer stan && composer rector && composer test`. Final task also runs `composer ci`.

## File structure (locked before tasks)

```
src/Contracts/AlFalaqService.php        Task 4 – aggregate M1 contract
src/Services/CivilDateResolver.php      Task 1 – edge date normalisation
src/Services/PrayerTimesService.php     Task 2 – single-day prayer times
src/Services/QiblaService.php           Task 3 – Qibla direction/distance
src/Services/AlFalaqManager.php        Task 4 – aggregate implementation
src/Facades/{AlFalaq,PrayerTimes,Qibla}.php Task 5 – thin front doors
src/Factories/CoordinatesFactory.php   Task 2 – add requireCoordinates()
src/AlFalaqServiceProvider.php         Task 4 – bind new services
composer.json                          Task 5 – M1 facade aliases
tests/TestCase.php                     Task 5 – aliases in Testbench
tests/DiscoveryTest.php                Task 5 – manifest assertion
tests/GovernanceTest.php               Task 4 (contract list) + Task 6 (gates)
tests/CivilDateResolverTest.php        Task 1
tests/PrayerTimesServiceTest.php       Task 2
tests/QiblaServiceTest.php             Task 3
tests/AlFalaqManagerTest.php           Task 4
tests/BindingTest.php                  Task 4 – new singleton bindings
tests/FacadeTest.php                   Task 5
tests/ParityTest.php                   Task 6
README.md                              Task 6
DESIGN.md                              Task 6 – stale `PrayerTimes::for()` example
docs/plans/2026-12-07-m1-prayer-qibla.md (this plan, Task 0)
```

Facades `Crescent` and `Hijri`, `MoonService`, `HijriService`, calendar registry, timetable, next-prayer, Sunnah and caching are M2/M3 — do not add them here.

---

### Task 0: Land the plan

- [ ] **Step 1: Commit this plan file**

```bash
git add docs/plans/2026-12-07-m1-prayer-qibla.md
git commit -m "docs(m1): add self-reviewed prayer and qibla implementation plan"
```

---

### Task 1: Edge date resolver

**Files:**
- Create: `src/Services/CivilDateResolver.php`
- Test: `tests/CivilDateResolverTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Services\CivilDateResolver;
use Illuminate\Support\Facades\Date;

final class CivilDateResolverTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_civil_date_is_used_verbatim(): void
    {
        $date = CivilDate::fromYmd(2025, 3, 1);

        self::assertSame($date, $this->app->make(CivilDateResolver::class)->resolve($date));
    }

    public function test_datetime_interface_reads_the_instants_own_zone(): void
    {
        // 20:30 UTC is 04:30 the next day in Kuala Lumpur. The resolver must
        // read 2025-03-01 from the instant's own zone, not from $zone.
        $instant = new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('UTC'));
        $resolved = $this->app->make(CivilDateResolver::class)->resolve(
            $instant,
            new \DateTimeZone('Asia/Kuala_Lumpur'),
        );

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_string_is_parsed_in_the_supplied_zone(): void
    {
        $resolved = $this->app->make(CivilDateResolver::class)->resolve(
            '2025-03-01 00:30:00',
            new \DateTimeZone('Asia/Kuala_Lumpur'),
        );

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_null_date_resolves_today_in_the_configured_zone(): void
    {
        // 20:30 UTC is already 04:30 the next day in Asia/Kuala_Lumpur.
        Date::setTestNow('2025-03-01 20:30:00');

        $resolved = $this->app->make(CivilDateResolver::class)->resolve(null);

        self::assertSame('2025-03-02', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_invalid_string_throws_validation_exception_naming_the_key(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.date');

        $this->app->make(CivilDateResolver::class)->resolve('not-a-date');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit --no-coverage --filter CivilDateResolverTest`
Expected: FAIL — `AlFalaq\Laravel\Services\CivilDateResolver` not found / `Illuminate\Contracts\Container\BindingResolutionException`.

- [ ] **Step 3: Write minimal implementation**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\Clock;

final class CivilDateResolver
{
    public function __construct(
        private readonly AlFalaqConfiguration $configuration,
        private readonly Clock $clock,
    ) {}

    public function resolve(\DateTimeInterface|string|CivilDate|null $date, ?\DateTimeZone $zone = null): CivilDate
    {
        if ($date instanceof CivilDate) {
            return $date;
        }

        $zone ??= $this->configuration->timezone();

        if ($date instanceof \DateTimeInterface) {
            return CivilDate::fromDateTime(\DateTimeImmutable::createFromInterface($date));
        }

        if (is_string($date)) {
            try {
                return CivilDate::fromDateTime(new \DateTimeImmutable($date, $zone));
            } catch (\Exception) {
                throw new ValidationException(sprintf('Invalid alfalaq.date: %s.', $date));
            }
        }

        return CivilDate::fromDateTime($this->clock->nowUtc()->setTimezone($zone));
    }
}
```

Then add its binding in `src/AlFalaqServiceProvider.php` inside `register()`, after the factory singletons:

```php
        $this->app->singleton(\AlFalaq\Laravel\Services\CivilDateResolver::class);
```

and add the matching import at the top:

```php
use AlFalaq\Laravel\Services\CivilDateResolver;
```

Use the short form in the binding once imported:

```php
        $this->app->singleton(CivilDateResolver::class);
```

- [ ] **Step 4: Run test to verify it passes**

Run: `composer pint && composer stan && composer test -- --filter CivilDateResolverTest`
Expected: Pint clean, PHPStan `[OK] No errors`, PHPUnit `OK (5 tests, ... assertions)`.

- [ ] **Step 5: Commit**

```bash
git add src/Services/CivilDateResolver.php src/AlFalaqServiceProvider.php tests/CivilDateResolverTest.php
git commit -m "feat(m1): add edge civil-date resolver"
```

---

### Task 2: Coordinates requirement and prayer-times service

**Files:**
- Modify: `src/Factories/CoordinatesFactory.php` (add `requireCoordinates()`)
- Create: `src/Services/PrayerTimesService.php`
- Test: `tests/PrayerTimesServiceTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Illuminate\Support\Facades\Date;

final class PrayerTimesServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_uses_configured_coordinates_date_and_parameters(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        $actual = $service->prayerTimes(date: $date)->toArray();
        $expected = PrayerTimesCalculator::defaultFor(
            $this->app->make(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class)->from(),
        )->calculate(Coordinates::fromDegrees(3.1390, 101.6869), $date,
            $this->app->make(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class)->from(),
        )->toArray();

        self::assertSame($expected, $actual);
    }

    public function test_per_call_parameters_select_the_calculator_strategy(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 6, 15);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $configured = $service->prayerTimes($coordinates, $date);
        $overridden = $service->prayerTimes(
            $coordinates,
            $date,
            ['high_latitude_rule' => 'seventh_of_night'],
        );

        self::assertNotSame(
            $configured->timeFor(Prayer::FAJR)->format('H:i:s'),
            $overridden->timeFor(Prayer::FAJR)->format('H:i:s'),
        );
    }

    public function test_metadata_sibling_returns_the_core_outcome(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class)->from();
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculateWithMetadata($coordinates, $date, $parameters)->toArray(),
            $service->prayerTimesWithMetadata(date: $date)->toArray(),
        );
    }

    public function test_missing_coordinates_are_rejected(): void
    {
        $this->app['config']->set('alfalaq.coordinates', null);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(PrayerTimesService::class)->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit --no-coverage --filter PrayerTimesServiceTest`
Expected: FAIL — `PrayerTimesService` not found.

- [ ] **Step 3: Add `requireCoordinates()` to the existing factory**

In `src/Factories/CoordinatesFactory.php`, add this method immediately after `from()`:

```php
    /**
     * @param  Coordinates|array<int, mixed>|null  $value
     * @param  array<int, mixed>|null  $configDefault
     */
    public function requireCoordinates(Coordinates|array|null $value, ?array $configDefault = null): Coordinates
    {
        return $this->from($value, $configDefault)
            ?? throw new ValidationException('Invalid coordinates: none supplied.');
    }
```

Its existing PHPDoc contract already declares `array<int, mixed>|null`; keep the new method's signature identical for `$value`/`$configDefault`.

- [ ] **Step 4: Write the service**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

final class PrayerTimesService
{
    public function __construct(
        private readonly AlFalaqConfiguration $configuration,
        private readonly CalculationParametersFactory $parameters,
        private readonly CoordinatesFactory $coordinates,
        private readonly CivilDateResolver $dates,
    ) {}

    /**
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule {
        $resolved = $this->parameters($parameters);

        return PrayerTimesCalculator::defaultFor($resolved)->calculate(
            $this->observer($coordinates),
            $this->dates->resolve($date, $zone),
            $resolved,
        );
    }

    /**
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome {
        $resolved = $this->parameters($parameters);

        return PrayerTimesCalculator::defaultFor($resolved)->calculateWithMetadata(
            $this->observer($coordinates),
            $this->dates->resolve($date, $zone),
            $resolved,
        );
    }

    /** @param  CalculationParameters|array<string, mixed>|null  $parameters */
    private function parameters(CalculationParameters|array|null $parameters): CalculationParameters
    {
        return $parameters instanceof CalculationParameters
            ? $parameters
            : $this->parameters->from(is_array($parameters) ? $parameters : []);
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates($coordinates, $this->configuration->coordinates());
    }
}
```

- [ ] **Step 5: Bind the service**

In `src/AlFalaqServiceProvider.php`, add the import:

```php
use AlFalaq\Laravel\Services\PrayerTimesService;
```

and add after the `CivilDateResolver` binding:

```php
        $this->app->singleton(PrayerTimesService::class);
```

- [ ] **Step 6: Verify**

Run: `composer pint && composer stan && composer test -- --filter 'PrayerTimesServiceTest|FactoryTest'`
Expected: clean; all tests pass, including existing `FactoryTest`.

- [ ] **Step 7: Commit**

```bash
git add src/Factories/CoordinatesFactory.php src/Services/PrayerTimesService.php src/AlFalaqServiceProvider.php tests/PrayerTimesServiceTest.php
git commit -m "feat(m1): add prayer-times service and coordinates requirement"
```

---

### Task 3: Qibla service

**Files:**
- Create: `src/Services/QiblaService.php`
- Test: `tests/QiblaServiceTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Services\QiblaService;

final class QiblaServiceTest extends TestCase
{
    public function test_defaults_to_configured_spherical_model(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
    }

    public function test_model_override_selects_wgs84(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_follows_configured_wgs84_model(): void
    {
        $this->app['config']->set('alfalaq.qibla', 'wgs84');
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
    }

    public function test_metadata_sibling_returns_the_core_outcome(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $service = $this->app->make(QiblaService::class);

        self::assertSame(
            QiblaCalculator::default()->calculateWithMetadata($coordinates)->toArray(),
            $service->qiblaWithMetadata($coordinates)->toArray(),
        );
    }

    public function test_unknown_model_throws_validation_exception(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('qibla');

        $this->app->make(QiblaService::class)->qibla([3.1390, 101.6869], 'flat');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit --no-coverage --filter QiblaServiceTest`
Expected: FAIL — `QiblaService` not found.

- [ ] **Step 3: Write the service**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

final class QiblaService
{
    public function __construct(
        private readonly AlFalaqConfiguration $configuration,
        private readonly CoordinatesFactory $coordinates,
    ) {}

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->calculator($model)->calculate($this->observer($coordinates));
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->calculator($model)->calculateWithMetadata($this->observer($coordinates));
    }

    private function calculator(?string $model): QiblaCalculator
    {
        $model ??= $this->configuration->qiblaModel();

        return match ($model) {
            'spherical' => QiblaCalculator::default(),
            'wgs84' => QiblaCalculator::wgs84(),
            default => throw new ValidationException(sprintf('Invalid qibla model: %s.', $model)),
        };
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates($coordinates, $this->configuration->coordinates());
    }
}
```

- [ ] **Step 4: Bind the service**

In `src/AlFalaqServiceProvider.php`, add the import:

```php
use AlFalaq\Laravel\Services\QiblaService;
```

and add after the `PrayerTimesService` binding:

```php
        $this->app->singleton(QiblaService::class);
```

- [ ] **Step 5: Verify**

Run: `composer pint && composer stan && composer test -- --filter QiblaServiceTest`
Expected: clean; 5 tests pass.

- [ ] **Step 6: Commit**

```bash
git add src/Services/QiblaService.php src/AlFalaqServiceProvider.php tests/QiblaServiceTest.php
git commit -m "feat(m1): add qibla service with per-call model selection"
```

---

### Task 4: Aggregate contract, manager and bindings

**Files:**
- Create: `src/Contracts/AlFalaqService.php`
- Create: `src/Services/AlFalaqManager.php`
- Modify: `src/AlFalaqServiceProvider.php`
- Modify: `tests/BindingTest.php`
- Modify: `tests/GovernanceTest.php`
- Test: `tests/AlFalaqManagerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;

final class AlFalaqManagerTest extends TestCase
{
    public function test_resolves_the_manager_as_the_aggregate_contract(): void
    {
        self::assertInstanceOf(AlFalaqManager::class, $this->app->make(AlFalaqService::class));
    }

    public function test_delegates_prayer_times_and_qibla_to_focused_services(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        self::assertSame(
            $this->app->make(\AlFalaq\Laravel\Services\PrayerTimesService::class)
                ->prayerTimes(date: $date)->toArray(),
            $manager->prayerTimes(date: $date)->toArray(),
        );
        self::assertSame(
            $this->app->make(\AlFalaq\Laravel\Services\QiblaService::class)->qibla()->toArray(),
            $manager->qibla()->toArray(),
        );
    }

    public function test_delegates_parameters_to_the_factory(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $overrides = ['madhab' => 'hanafi'];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $manager->parameters($overrides),
        );
        self::assertInstanceOf(CalculationParameters::class, $manager->parameters());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit --no-coverage --filter AlFalaqManagerTest`
Expected: FAIL — `AlFalaqService` contract not found.

- [ ] **Step 3: Write the M1 contract**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

interface AlFalaqService
{
    /** Resolve one day of prayer instants in UTC. */
    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule;

    /** Resolve one day of prayer instants with opt-in provenance. */
    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome;

    /** Resolve the Qibla bearing and distance for an observer. */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult;

    /** Resolve the Qibla bearing and distance with opt-in provenance. */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome;

    /** Resolve calculation parameters from the configured preset plus overrides. */
    public function parameters(array $overrides = []): CalculationParameters;
}
```

- [ ] **Step 4: Write the manager**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;

final class AlFalaqManager implements AlFalaqService
{
    public function __construct(
        private readonly PrayerTimesService $prayerTimes,
        private readonly QiblaService $qibla,
        private readonly CalculationParametersFactory $parameters,
    ) {}

    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule {
        return $this->prayerTimes->prayerTimes($coordinates, $date, $parameters, $zone);
    }

    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome {
        return $this->prayerTimes->prayerTimesWithMetadata($coordinates, $date, $parameters, $zone);
    }

    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->qibla->qibla($coordinates, $model);
    }

    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->qibla->qiblaWithMetadata($coordinates, $model);
    }

    /** @param  array<string, mixed>  $overrides */
    public function parameters(array $overrides = []): CalculationParameters
    {
        return $this->parameters->from($overrides);
    }
}
```

- [ ] **Step 5: Bind the aggregate**

In `src/AlFalaqServiceProvider.php`, add imports:

```php
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Services\AlFalaqManager;
```

and add after the `QiblaService` binding:

```php
        $this->app->singleton(AlFalaqService::class, AlFalaqManager::class);
```

- [ ] **Step 6: Extend the binding test**

In `tests/BindingTest.php`, add imports for `AlFalaqService`, `AlFalaqManager`, `CivilDateResolver`, `PrayerTimesService`, `QiblaService`; add these entries to `singletonBindings()`:

```php
            'date resolver' => [CivilDateResolver::class],
            'prayer-times service' => [PrayerTimesService::class],
            'qibla service' => [QiblaService::class],
            'aggregate contract' => [AlFalaqService::class],
```

and add a concrete-type assertion in `test_config_reader_resolves_to_the_package_implementation()`:

```php
        self::assertInstanceOf(AlFalaqManager::class, $this->app->make(AlFalaqService::class));
```

- [ ] **Step 7: Extend governance coverage**

In `tests/GovernanceTest.php`, add `use AlFalaq\Laravel\Contracts\AlFalaqService;` and add to `contracts()`:

```php
            AlFalaqService::class => [AlFalaqService::class],
```

- [ ] **Step 8: Verify**

Run: `composer pint && composer stan && composer test -- --filter 'AlFalaqManagerTest|BindingTest|GovernanceTest'`
Expected: clean; all pass.

- [ ] **Step 9: Commit**

```bash
git add src/Contracts/AlFalaqService.php src/Services/AlFalaqManager.php src/AlFalaqServiceProvider.php tests/AlFalaqManagerTest.php tests/BindingTest.php tests/GovernanceTest.php
git commit -m "feat(m1): add aggregate contract, manager and container bindings"
```

---

### Task 5: Facades and discovery aliases

**Files:**
- Create: `src/Facades/AlFalaq.php`, `src/Facades/PrayerTimes.php`, `src/Facades/Qibla.php`
- Modify: `composer.json`, `tests/TestCase.php`, `tests/DiscoveryTest.php`
- Test: `tests/FacadeTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Facades\Qibla;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
use Illuminate\Support\Facades\Facade;

final class FacadeTest extends TestCase
{
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    public function test_each_facade_resolves_its_container_key(): void
    {
        self::assertInstanceOf(AlFalaqManager::class, AlFalaq::getFacadeRoot());
        self::assertInstanceOf(PrayerTimesService::class, PrayerTimes::getFacadeRoot());
        self::assertInstanceOf(QiblaService::class, Qibla::getFacadeRoot());
    }

    public function test_facades_are_mockable(): void
    {
        $schedule = PrayerTimesCalculator::defaultFor(
            $this->app->make(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class)->from(),
        )->calculate(
            \AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates::fromDegrees(3.1390, 101.6869),
            CivilDate::fromYmd(2025, 3, 1),
            $this->app->make(\AlFalaq\Laravel\Factories\CalculationParametersFactory::class)->from(),
        );

        // Concrete services are final; double a partial of a real instance.
        PrayerTimes::swap(Mockery::mock($this->app->make(PrayerTimesService::class))->makePartial());
        PrayerTimes::shouldReceive('prayerTimes')->once()->andReturn($schedule);

        self::assertSame($schedule, PrayerTimes::prayerTimes());
    }

    public function test_aggregate_facade_uses_the_contract_key(): void
    {
        self::assertSame(AlFalaqService::class, (string) (new \ReflectionMethod(AlFalaq::class, 'getFacadeAccessor'))->invoke(null));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit --no-coverage --filter FacadeTest`
Expected: FAIL — facade classes not found.

- [ ] **Step 3: Write the three facades**

`src/Facades/AlFalaq.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static PrayerSchedule prayerTimes(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static PrayerCalculationOutcome prayerTimesWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static QiblaResult qibla(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, ?string $model = null)
 * @method static QiblaCalculationOutcome qiblaWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, ?string $model = null)
 * @method static CalculationParameters parameters(array $overrides = [])
 *
 * @see AlFalaqService
 */
final class AlFalaq extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AlFalaqService::class;
    }
}
```

`src/Facades/PrayerTimes.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static PrayerSchedule prayerTimes(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static PrayerCalculationOutcome prayerTimesWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array|null $parameters = null, ?\DateTimeZone $zone = null)
 *
 * @see PrayerTimesService
 */
final class PrayerTimes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PrayerTimesService::class;
    }
}
```

`src/Facades/Qibla.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\Laravel\Services\QiblaService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static QiblaResult qibla(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, ?string $model = null)
 * @method static QiblaCalculationOutcome qiblaWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, ?string $model = null)
 *
 * @see QiblaService
 */
final class Qibla extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return QiblaService::class;
    }
}
```

- [ ] **Step 4: Declare the M1 discovery aliases**

In `composer.json`, replace the `extra.laravel` block with:

```json
    "extra": {
        "laravel": {
            "providers": [
                "AlFalaq\\Laravel\\AlFalaqServiceProvider"
            ],
            "aliases": {
                "AlFalaq": "AlFalaq\\Laravel\\Facades\\AlFalaq",
                "PrayerTimes": "AlFalaq\\Laravel\\Facades\\PrayerTimes",
                "Qibla": "AlFalaq\\Laravel\\Facades\\Qibla"
            }
        }
    },
```

`Crescent` and `Hijri` stay absent until M3. Run `composer update --lock` afterwards so the lock content hash stays valid.

- [ ] **Step 5: Expose the same aliases to Testbench**

In `tests/TestCase.php`, add imports:

```php
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Facades\Qibla;
```

and replace the alias method body:

```php
    /**
     * M1 registers the three facades whose services now exist.
     *
     * @param  Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [
            'AlFalaq' => AlFalaq::class,
            'PrayerTimes' => PrayerTimes::class,
            'Qibla' => Qibla::class,
        ];
    }
```

- [ ] **Step 6: Update discovery assertions**

In `tests/DiscoveryTest.php`, rename `test_discovery_manifest_declares_provider_and_no_unimplemented_aliases()` to `test_discovery_manifest_declares_provider_and_m1_aliases()` and replace the alias assertion:

```php
        self::assertSame([
            'AlFalaq' => \AlFalaq\Laravel\Facades\AlFalaq::class,
            'PrayerTimes' => \AlFalaq\Laravel\Facades\PrayerTimes::class,
            'Qibla' => \AlFalaq\Laravel\Facades\Qibla::class,
        ], $manifest['extra']['laravel']['aliases']);

        // Crescent and Hijri arrive with their services in M3.
        self::assertArrayNotHasKey('Crescent', $manifest['extra']['laravel']['aliases']);
        self::assertArrayNotHasKey('Hijri', $manifest['extra']['laravel']['aliases']);
```

Update the PHPDoc shape above `json_decode` to include `aliases?: array<string, class-string>`, keeping the existing `providers` shape.

- [ ] **Step 7: Verify**

Run: `composer validate:strict && composer normalize:check && composer pint && composer stan && composer test -- --filter 'FacadeTest|DiscoveryTest'`
Expected: clean; all pass.

- [ ] **Step 8: Commit**

```bash
git add src/Facades composer.json composer.lock tests/TestCase.php tests/DiscoveryTest.php tests/FacadeTest.php
git commit -m "feat(m1): add prayer, qibla and aggregate facades with aliases"
```

---

### Task 6: Parity suite, docs and final gate

**Files:**
- Create: `tests/ParityTest.php`
- Modify: `README.md`, `DESIGN.md`

- [ ] **Step 1: Write the parity suite**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;

final class ParityTest extends TestCase
{
    private function coordinates(): Coordinates
    {
        return Coordinates::fromDegrees(3.1390, 101.6869);
    }

    private function date(): CivilDate
    {
        return CivilDate::fromYmd(2025, 3, 1);
    }

    public function test_parameters_match_the_factory(): void
    {
        $overrides = ['method' => 'egyptian', 'madhab' => 'hanafi', 'fajr_angle' => 19.5];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $this->app->make(AlFalaqService::class)->parameters($overrides),
        );
    }

    public function test_prayer_times_match_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = PrayerTimesCalculator::defaultFor($parameters)
            ->calculate($coordinates, $date, $parameters)
            ->toArray();

        self::assertSame($expected, $this->app->make(PrayerTimesService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
        self::assertSame($expected, $this->app->make(AlFalaqService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
    }

    public function test_prayer_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculateWithMetadata($coordinates, $date, $parameters)->toArray(),
            $this->app->make(PrayerTimesService::class)
                ->prayerTimesWithMetadata($coordinates, $date, $parameters)->toArray(),
        );
    }

    public function test_qibla_models_match_direct_core_calls(): void
    {
        $coordinates = $this->coordinates();

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(AlFalaqService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_qibla_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();

        self::assertSame(
            QiblaCalculator::wgs84()->calculateWithMetadata($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qiblaWithMetadata($coordinates, 'wgs84')->toArray(),
        );
    }
}
```

- [ ] **Step 2: Run test to verify**

Run: `vendor/bin/phpunit --no-coverage --filter ParityTest`
Expected: PASS — every wrapper output is identical to the direct core call.

- [ ] **Step 3: Update README**

- `README.md:13` — change the implementation-status paragraph to state that M1 (single-day prayer times, Qibla, aggregate contract and the three facades) is implemented on `feat/m1-prayer-qibla`; `Crescent`/`Hijri` and timetable/caching remain M2/M3.
- `README.md:23` — remove "(M1–M3)" from the facade bullet and say the three facades are available now, with `Crescent`/`Hijri` planned for M3.
- Replace the "Quick start" block with facade examples that use only M1 methods:

```php
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;

// Configured method, coordinates and timezone.
$schedule = AlFalaq::prayerTimes();

// Focused facade, explicit location/date and per-call parameters.
$schedule = PrayerTimes::prayerTimes(
    coordinates: Coordinates::fromDegrees(3.1390, 101.6869),
    date: CivilDate::fromYmd(2025, 3, 1),
    parameters: ['method' => 'jakim', 'madhab' => 'hanafi'],
);

$fajr = $schedule->forZone(new \DateTimeZone('Asia/Kuala_Lumpur'))
    ->timeFor(Prayer::FAJR)
    ->format('H:i');
```

Add a Qibla example and note that provenance is opt-in via `prayerTimesWithMetadata()` / `qiblaWithMetadata()`. Keep the clock-seam example (`app(Clock::class)->nowUtc()`) and the config section unchanged.

- `README.md` testing section — mention parity tests and facade mocking as enforced gates.

- [ ] **Step 4: Fix the stale DESIGN example**

In `DESIGN.md:572`, change `PrayerTimes::for(` to `PrayerTimes::prayerTimes(`. D17 makes `prayerTimes()` the single name; `for()` is not part of the contract.

- [ ] **Step 5: Run the full gate suite**

Run: `composer ci`
Expected: every command clean — audit, validate, normalize, dependency analysis, Pint, PHPStan max, Rector dry-run, 140+ tests, ≥95% line coverage, ≥95% MSI. If MSI falls below 95, strengthen the new tests with exact-value assertions (no baselines, no ignored mutants).

- [ ] **Step 6: Commit**

```bash
git add tests/ParityTest.php README.md DESIGN.md
git commit -m "feat(m1): add parity suite and update facade documentation"
```

---

## Exit criteria

- `composer ci` green on PHP 8.4, and the CI matrix green for PHP 8.2/Laravel 12 and PHP 8.3–8.4/Laravel 13.
- `AlFalaqService` declares exactly the five M1 methods; no M2/M3 method appears.
- `extra.laravel.aliases` declares exactly `AlFalaq`, `PrayerTimes`, `Qibla`.
- Wrapper outputs are identical to direct core calls; facades resolve and are mockable via a partial-instance swap of their final services.
- No core repository file is modified.
