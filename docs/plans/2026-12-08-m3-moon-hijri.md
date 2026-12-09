# M3 — Moon & Hijri Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship the moon-sighting and Hijri surface of `al-falaq/laravel`: `MoonService`, `HijriService`, a calendar registry, the `Crescent` / `Hijri` facades, the seven M3 methods on `AlFalaqService` and `AlFalaqManager`, and their parity/exception gates — without touching the core library.

**Architecture:** M0/M1 stay unchanged in responsibility. M3 adds three adapter classes (`CalendarRegistry`, `MoonService`, `HijriService`) that delegate to the core `CrescentCalculator` and `GregorianToHijriConverter` bindings already registered by M0, and grows the aggregate contract additively. All astronomy, calendars, verdicts, envelopes and exceptions come from `al-falaq/al-falaq` unchanged; the adapter only normalises keys, coordinates, dates and instants at the edge. Per §11.6, the contract after M3 contains exactly the five M1 methods plus the seven M3 methods; **M2 methods are not added on this branch** (M2 is deferred). The metadata sibling names come verbatim from §11.1: `crescentGeometryWithMetadata()`, `crescentEvaluationWithMetadata()`, `hijriWithMetadata()` — there is no `crescentVerdictsWithMetadata()`.

**Tech Stack:** PHP 8.2+, Laravel 12/13, `al-falaq/al-falaq` ^0.5.0 || ^0.6.0 (v0.5.0 pinned in the lock), Orchestra Testbench 10/11, PHPUnit 11/12/13, PHPStan max + Larastan, Pint, Rector, Infection (95% MSI), 95% line coverage.

---

## Global constraints (inherit into every task)

- Branch: `feat/m3-moon-hijri`. Never modify `/home/leonidas/.local/share/opencode/repos/github.com/Al-Falaq/al-falaq`.
- `declare(strict_types=1)` in every PHP file; PSR-4 `AlFalaq\Laravel\` → `src/`, `AlFalaq\Laravel\Tests\` → `tests/`; one class per file; all concrete classes `final` (prefer `final readonly` for stateless services).
- No `AlFalaq\AlFalaq\Astro\` import, no class declared under `AlFalaq\AlFalaq\`, no framework type (Carbon) passed into a core signature, no `env()` or `config_path()` in `src/`, no `dd`/`dump`/`var_dump`.
- No clock read in `register()`, constructors or factories. Crescent methods read the `Clock` only when the caller omits `$date`; `hijri()` never reads it (it needs an instant, not "today").
- Core exceptions propagate unchanged. Adapter input errors throw `AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException` naming `alfalaq.calendar`, `alfalaq.instant`, or `coordinates` as appropriate.
- Return only core value objects/envelopes/arrays of core verdicts; no wrapper DTOs, no recomputation of provenance.
- `sunset: true` deliberately has **no config fallback** for coordinates or parameters: the wrapper passes the caller's values (or null) to core so core's `ConfigurationException` propagates (D12).
- Commit after every task. Commit messages: `feat(m3): ...` (plan commit uses `docs(m3): ...`).
- Gate after every task: `composer pint && composer stan && composer rector && composer test`. Final task also runs `composer ci`.
- Reference: `DESIGN.md` §§3.1, 5, 7, 8.3, 9, 10, 11, 12, 16, 17, 18, 19, 22, Appendix A/B.

## File structure (locked before tasks)

```
docs/plans/2026-12-08-m3-moon-hijri.md   Task 0 – this plan + self-review
src/Services/CalendarRegistry.php        Task 1 – key → HijriCalendar
tests/CalendarRegistryTest.php           Task 1
src/Services/MoonService.php             Task 2 – crescent geometry/verdicts + envelopes
tests/MoonServiceTest.php                Task 2
src/Services/HijriService.php            Task 3 – instant → HijriDate + envelope
tests/HijriServiceTest.php               Task 3
tests/Doubles/FixedOffsetStore.php       Task 3 – OffsetStore seam test double
src/Contracts/AlFalaqService.php         Task 4 – add the seven M3 methods
src/Services/AlFalaqManager.php          Task 4 – delegate M3 methods
tests/AlFalaqManagerTest.php             Task 4
tests/GovernanceTest.php                 Task 4 (exact staged contract) + Task 5 (docblocks)
src/Facades/Crescent.php                 Task 5 – facade for MoonService
src/Facades/Hijri.php                    Task 5 – facade for HijriService
composer.json / composer.lock            Task 5 – five discovery aliases
tests/TestCase.php                       Task 5 – aliases in Testbench
tests/DiscoveryTest.php                  Task 5 – manifest assertions
tests/FacadeTest.php                     Task 5
tests/BindingTest.php                    Task 2/3/5 – new singleton bindings
tests/ClockSpyTest.php                   Task 2/3 – no clock read with explicit dates/instants
tests/ParityTest.php                     Task 6 – M3 parity for services and manager
README.md                                Task 6 – status, quick start, boundaries
DESIGN.md                                Task 6 – roadmap/staging note
```

Timetable, next-prayer, Sunnah, `TimetableCache` and their contract methods are M2 — do **not** add them here.

---

### Task 0: Land the self-reviewed plan

- [ ] **Step 1: Commit this plan**

```bash
git add docs/plans/2026-12-08-m3-moon-hijri.md
git commit -m "docs(m3): add self-reviewed moon and hijri implementation plan"
```

---

### Task 1: Calendar registry

**Files:** Create `src/Services/CalendarRegistry.php`, `tests/CalendarRegistryTest.php`.

- [ ] **Step 1: Write the failing test**

`tests/CalendarRegistryTest.php` must assert:

```php
final class CalendarRegistryTest extends TestCase
{
    #[DataProvider('supportedKeys')]
    public function test_supported_keys_resolve_to_core_calendars(string $key, string $expectedClass, ?string $expectedName = null): void
    {
        $calendar = $this->app->make(CalendarRegistry::class)->resolve($key);
        self::assertInstanceOf($expectedClass, $calendar);

        if ($expectedName !== null) {
            self::assertSame($expectedName, $calendar->name());
        }
    }

    public static function supportedKeys(): array
    {
        return [
            'tabular' => ['tabular', TabularCalendar::class, 'tabular'],
            'uqu' => ['uqu', UmmAlQuraCalendar::class, 'uqu'],
            'mabims MY' => ['mabims:MY', MabimsCalendar::class, 'mabims'],
            'mabims id lowercase' => ['mabims:id', MabimsCalendar::class, 'mabims'],
            'mabims sg mixed case' => ['mabims:Sg', MabimsCalendar::class, 'mabims'],
            'mabims bn' => ['mabims:BN', MabimsCalendar::class, 'mabims'],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_unknown_keys_throw_a_validation_exception_naming_the_key(string $key): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.calendar');

        $this->app->make(CalendarRegistry::class)->resolve($key);
    }

    public static function invalidKeys(): array
    {
        return [
            'unknown authority' => ['ummalqura'],
            'bad country' => ['mabims:XX'],
            'empty country' => ['mabims:'],
            'uppercase prefix' => ['MABIMS:MY'],
        ];
    }

    public function test_mabims_key_keeps_the_country_distinct(): void
    {
        $calendar = $this->app->make(CalendarRegistry::class)->resolve('mabims:my');

        self::assertInstanceOf(MabimsCalendar::class, $calendar);
        self::assertSame(MabimsCountry::MY, $calendar->country());
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter CalendarRegistryTest` — expected failure: class not found / binding resolution exception.

- [ ] **Step 3: Write the registry**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Hijri\Strategies\MabimsCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\TabularCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\UmmAlQuraCalendar;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;

/** Resolves §8.3 calendar keys to core HijriCalendar strategies. */
final readonly class CalendarRegistry
{
    /** Resolve one calendar key; unknown keys are rejected, never defaulted. */
    public function resolve(string $key): HijriCalendar
    {
        return match ($key) {
            'tabular' => new TabularCalendar(),
            'uqu' => new UmmAlQuraCalendar(),
            default => $this->mabims($key),
        };
    }

    private function mabims(string $key): HijriCalendar
    {
        if (! str_starts_with($key, 'mabims:')) {
            throw new ValidationException(sprintf('Invalid alfalaq.calendar: %s.', $key));
        }

        $country = MabimsCountry::tryFrom(strtoupper(substr($key, 7)))
            ?? throw new ValidationException(sprintf('Invalid alfalaq.calendar: %s.', $key));

        return new MabimsCalendar($country);
    }
}
```

Bind it in `src/AlFalaqServiceProvider::register()` next to the other package services:

```php
use AlFalaq\Laravel\Services\CalendarRegistry;
// ...
$this->app->singleton(CalendarRegistry::class);
```

- [ ] **Step 4: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'CalendarRegistryTest|BindingTest'`, then:

```bash
git add src/Services/CalendarRegistry.php src/AlFalaqServiceProvider.php tests/CalendarRegistryTest.php
git commit -m "feat(m3): add hijri calendar registry"
```

---

### Task 2: MoonService

**Files:** Create `src/Services/MoonService.php`, `tests/MoonServiceTest.php`; modify `tests/BindingTest.php`, `tests/ClockSpyTest.php`.

- [ ] **Step 1: Write the failing test**

`tests/MoonServiceTest.php` must cover (all with configured KL coordinates unless stated):

1. `crescentGeometry()` and `crescentGeometryWithMetadata()` equal direct `CrescentCalculator::default()->atSunset(...)` / `atSunsetWithMetadata(...)` on `toArray()` for `CivilDate::fromYmd(2025, 3, 1)`.
2. `crescentVerdicts()` and `crescentEvaluationWithMetadata()` equal direct `evaluate()` / `evaluateWithMetadata()`; verdict keys are exactly `['yallop', 'odeh', 'mabims1992', 'neomabims2021']`.
3. Explicit `[3.1390, 101.6869]` and a `Coordinates` object produce the same geometry as the config default.
4. A `DateTimeImmutable` in UTC whose wall date differs in the configured zone is read in its **own** zone (compare with direct core call using the same instant).
5. `Date::setTestNow('2025-03-01 20:30:00')` makes the omitted-date call resolve `2025-03-02` in the configured KL zone; an explicit `CivilDate` makes zero clock calls (with `SpyClock` in a subclass using `SpyClockProvider`).
6. Malformed `['a', 101.6]` throws core `ValidationException` naming `coordinates`; `alfalaq.coordinates = null` with no per-call value throws naming `alfalaq.coordinates`.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter MoonServiceTest` — expected: class not found.

- [ ] **Step 3: Write the service**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Sunset crescent geometry and criterion verdicts, delegated to core. */
final readonly class MoonService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CoordinatesFactory $coordinates,
        private CivilDateResolver $dates,
        private CrescentCalculator $calculator,
    ) {}

    /**
     * Resolve sun/moon geometry at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     */
    public function crescentGeometry(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometry {
        return $this->calculator->atSunset($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve the four criterion verdicts at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     * @return array<string, CrescentVerdict>
     */
    public function crescentVerdicts(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): array {
        return $this->calculator->evaluate($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve sunset geometry with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     */
    public function crescentGeometryWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometryOutcome {
        return $this->calculator->atSunsetWithMetadata($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve geometry and all four verdicts with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  \DateTimeInterface|string|CivilDate|null  $date
     */
    public function crescentEvaluationWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentEvaluationOutcome {
        return $this->calculator->evaluateWithMetadata($this->observer($coordinates), $this->date($date, $zone));
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates($coordinates, $this->configuration->coordinates());
    }

    /** @param  \DateTimeInterface|string|CivilDate|null  $date */
    private function date(\DateTimeInterface|string|CivilDate|null $date, ?\DateTimeZone $zone): CivilDate
    {
        return $this->dates->resolve($date, $zone);
    }
}
```

Bind the service in the provider after `QiblaService`:

```php
use AlFalaq\Laravel\Services\MoonService;
// ...
$this->app->singleton(MoonService::class);
```

- [ ] **Step 4: Extend the existing tests**

- `tests/BindingTest.php`: add `use ...\Services\MoonService;` and `'moon service' => [MoonService::class]` to `singletonBindings()`.
- `tests/ClockSpyTest.php`: resolve `CalendarRegistry`, `MoonService` and `AlFalaqService` in the no-clock-read test; add a test where `MoonService::crescentGeometry()` with an explicit `CivilDate` makes zero clock calls and one with an omitted date makes exactly one. `HijriService` is added to the same test in Task 3, after that class exists.

- [ ] **Step 5: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'MoonServiceTest|CalendarRegistryTest|BindingTest|ClockSpyTest'`, then:

```bash
git add src/Services/MoonService.php src/AlFalaqServiceProvider.php tests/MoonServiceTest.php tests/BindingTest.php tests/ClockSpyTest.php
git commit -m "feat(m3): add moon service with crescent geometry and verdicts"
```

---

### Task 3: HijriService

**Files:** Create `src/Services/HijriService.php`, `tests/HijriServiceTest.php`, `tests/Doubles/FixedOffsetStore.php`; modify `tests/BindingTest.php`, `tests/ClockSpyTest.php`.

- [ ] **Step 1: Write the failing test**

`tests/HijriServiceTest.php` must cover:

1. `hijri()` and `hijriWithMetadata()` equal direct `GregorianToHijriConverter::default()->convert()` / `convertWithMetadata()` for a fixed `DateTimeImmutable` and `calendar: 'uqu'`, on `toArray()`/`toArray()`.
2. Calendar resolution: `null` uses config `uqu`; `'tabular'`, `'mabims:MY'` (case-insensitive code), and a prebuilt `HijriCalendar` instance are each accepted; unknown string throws `ValidationException` naming `alfalaq.calendar`.
3. Passing a mutable `DateTime` and a `DateTimeImmutable` with the same instant/zone gives identical results; a `DateTimeImmutable('2025-03-01 20:30', UTC)` uses the instant's own UTC date, not the KL config date.
4. A string instant is parsed in the configured KL zone, and `zone: new DateTimeZone('UTC')` changes the resolved civil date accordingly; relative strings (`'tomorrow'`, `'now'`) are rejected with a `ValidationException` naming `alfalaq.instant`.
5. `sunset: true` succeeds with explicit coordinates and explicit parameters (`['method' => 'jakim']`) and matches the direct core call with `changeAtSunset: true`.
6. `sunset: true` without coordinates throws core `ConfigurationException`; with coordinates but no parameters throws the same. Config coordinates/parameters must **not** be used as a fallback.
7. `FixedOffsetStore` (returns a fixed `1`) is passed verbatim: wrapper output equals a direct core call with the same store, and the metadata envelope reports the caller offset source.
8. `hijri()` never reads the clock even when a test clock is swapped in (use `SpyClock` provider subclass).

`tests/Doubles/FixedOffsetStore.php` implements `AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore` with a constructor `int $days = 1` and `offsetDaysFor(HijriDate $date, HijriCalendar $calendar): int`.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter HijriServiceTest` — expected: class not found.

- [ ] **Step 3: Write the service**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriCalculationOutcome;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Instant → Hijri date, delegated to core with edge-only key/instant parsing. */
final readonly class HijriService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CalendarRegistry $calendars,
        private CalculationParametersFactory $parameters,
        private CoordinatesFactory $coordinates,
        private GregorianToHijriConverter $converter,
    ) {}

    /**
     * Convert one instant into a Hijri date.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijri(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriDate {
        return $this->converter->convert(
            $this->instant($instant, $zone),
            $this->calendar($calendar),
            $this->observer($coordinates),
            $this->parameters($parameters),
            $sunset,
            $offsets,
        );
    }

    /**
     * Convert one instant into a Hijri date with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijriWithMetadata(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriCalculationOutcome {
        return $this->converter->convertWithMetadata(
            $this->instant($instant, $zone),
            $this->calendar($calendar),
            $this->observer($coordinates),
            $this->parameters($parameters),
            $sunset,
            $offsets,
        );
    }

    private function calendar(string|HijriCalendar|null $calendar): HijriCalendar
    {
        return $calendar instanceof HijriCalendar
            ? $calendar
            : $this->calendars->resolve($calendar ?? $this->configuration->calendarKey());
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): ?Coordinates
    {
        // No config fallback: core decides what sunset: true requires.
        return $this->coordinates->from($coordinates);
    }

    /** @param  CalculationParameters|array<string, mixed>|null  $parameters */
    private function parameters(CalculationParameters|array|null $parameters): ?CalculationParameters
    {
        if ($parameters === null) {
            return null;
        }

        return $parameters instanceof CalculationParameters
            ? $parameters
            : $this->parameters->from($parameters);
    }

    private function instant(\DateTimeInterface|string $instant, ?\DateTimeZone $zone): \DateTimeImmutable
    {
        if ($instant instanceof \DateTimeImmutable) {
            return $instant;
        }

        if ($instant instanceof \DateTimeInterface) {
            // createFromInterface() preserves the instant's own zone.
            return \DateTimeImmutable::createFromInterface($instant);
        }

        $value = trim($instant);

        if (preg_match('/[[:cntrl:]]/', $instant) === 1
            || preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$~', $value, $matches) !== 1
            || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            throw new ValidationException(sprintf(
                'Invalid alfalaq.instant: %s. Provide an absolute YYYY-MM-DD date.',
                self::safe($value),
            ));
        }

        try {
            return new \DateTimeImmutable($value, $zone ?? $this->configuration->timezone());
        } catch (\Exception) {
            throw new ValidationException(sprintf('Invalid alfalaq.instant: %s.', self::safe($value)));
        }
    }

    /** Strip control characters so untrusted values cannot forge log lines. */
    private static function safe(string $value): string
    {
        return (string) preg_replace('/[[:cntrl:]]/', '', $value);
    }
}
```

Bind `HijriService::class` as a singleton in the provider after `MoonService`.

- [ ] **Step 4: Extend the existing tests**

- `tests/BindingTest.php`: add `'hijri service' => [HijriService::class]` and a `MoonService`/`HijriService` concrete-class assertion in `test_config_reader_resolves_to_the_package_implementation()`.
- `tests/ClockSpyTest.php`: add `HijriService` to the no-clock-read construction list and assert a `hijri()` call with an explicit instant still makes zero clock calls.

- [ ] **Step 5: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'HijriServiceTest|MoonServiceTest|BindingTest|ClockSpyTest'`, then:

```bash
git add src/Services/HijriService.php src/AlFalaqServiceProvider.php tests/HijriServiceTest.php tests/Doubles/FixedOffsetStore.php tests/BindingTest.php tests/ClockSpyTest.php
git commit -m "feat(m3): add hijri service with calendar and sunset frames"
```

---

### Task 4: Grow the aggregate contract and manager

**Files:** Modify `src/Contracts/AlFalaqService.php`, `src/Services/AlFalaqManager.php`, `tests/AlFalaqManagerTest.php`, `tests/GovernanceTest.php`.

- [ ] **Step 1: Write/extend the failing tests**

In `tests/AlFalaqManagerTest.php` add:

```php
public function test_delegates_m3_operations_to_focused_services(): void
{
    $manager = $this->app->make(AlFalaqService::class);
    $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
    $date = CivilDate::fromYmd(2025, 3, 1);
    $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));

    self::assertSame(
        $this->app->make(MoonService::class)->crescentGeometry($coordinates, $date)->toArray(),
        $manager->crescentGeometry($coordinates, $date)->toArray(),
    );
    self::assertSame(
        $this->app->make(MoonService::class)->crescentVerdicts($coordinates, $date),
        $manager->crescentVerdicts($coordinates, $date),
    );
    self::assertSame(
        $this->app->make(MoonService::class)->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
        $manager->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
    );
    self::assertSame(
        $this->app->make(MoonService::class)->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
        $manager->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
    );
    self::assertSame(
        $this->app->make(HijriService::class)->hijri($instant, 'uqu')->toArray(),
        $manager->hijri($instant, 'uqu')->toArray(),
    );
    self::assertSame(
        $this->app->make(HijriService::class)->hijriWithMetadata($instant, 'uqu')->toArray(),
        $manager->hijriWithMetadata($instant, 'uqu')->toArray(),
    );
    self::assertSame('uqu', $manager->calendar('uqu')->name());
}
```

In `tests/GovernanceTest.php` add a `test_staged_contract_methods_match_m1_plus_m3()`:

```php
$expected = [
    'prayerTimes', 'prayerTimesWithMetadata', 'qibla', 'qiblaWithMetadata', 'parameters',
    'calendar', 'crescentGeometry', 'crescentVerdicts', 'hijri',
    'crescentGeometryWithMetadata', 'crescentEvaluationWithMetadata', 'hijriWithMetadata',
];
$actual = array_map(
    static fn (ReflectionMethod $method): string => $method->getName(),
    (new ReflectionClass(AlFalaqService::class))->getMethods(ReflectionMethod::IS_PUBLIC),
);
sort($expected);
sort($actual);
self::assertSame($expected, $actual, 'M2 methods must not appear before M2 is implemented.');
```

Rename `test_m1_services_and_facades_have_prose_docblocks()` to `test_services_and_facades_have_prose_docblocks()` so the new services/facades are covered.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter 'AlFalaqManagerTest|GovernanceTest'` — expected: calls to undefined manager methods.

- [ ] **Step 3: Extend the contract**

Add imports for `HijriCalendar`, `OffsetStore`, `HijriCalculationOutcome`, `HijriDate`, `CrescentEvaluationOutcome`, `CrescentGeometry`, `CrescentGeometryOutcome`, `CrescentVerdict`, and append the seven methods using the **exact** §11.1 signatures:

```php
public function calendar(string $key): HijriCalendar;

/** @param Coordinates|array<int, mixed>|null $coordinates */
public function crescentGeometry(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    ?\DateTimeZone $zone = null,
): CrescentGeometry;

/** @return array<string, CrescentVerdict> */
public function crescentVerdicts(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    ?\DateTimeZone $zone = null,
): array;

public function hijri(
    \DateTimeInterface|string $instant,
    string|HijriCalendar|null $calendar = null,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    bool $sunset = false,
    ?OffsetStore $offsets = null,
    ?\DateTimeZone $zone = null,
): HijriDate;

public function crescentGeometryWithMetadata(...): CrescentGeometryOutcome; // same args as crescentGeometry
public function crescentEvaluationWithMetadata(...): CrescentEvaluationOutcome; // same args as crescentGeometry
public function hijriWithMetadata(...): HijriCalculationOutcome; // same args as hijri
```

Every method needs a one-line prose docblock (`GovernanceTest` enforces it). Do not add `timetable()`, `nextPrayer()` or `sunnah()`.

- [ ] **Step 4: Extend the manager**

Add `CalendarRegistry $calendars`, `MoonService $moon`, `HijriService $hijri` to the promoted constructor and implement the seven methods as one-line delegations with matching docblocks/signatures.

- [ ] **Step 5: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'AlFalaqManagerTest|GovernanceTest|FacadeTest'`, then:

```bash
git add src/Contracts/AlFalaqService.php src/Services/AlFalaqManager.php tests/AlFalaqManagerTest.php tests/GovernanceTest.php
git commit -m "feat(m3): grow the aggregate contract with moon and hijri methods"
```

---

### Task 5: Facades and discovery aliases

**Files:** Create `src/Facades/Crescent.php`, `src/Facades/Hijri.php`; modify `composer.json`, `composer.lock`, `tests/TestCase.php`, `tests/DiscoveryTest.php`, `tests/FacadeTest.php`.

- [ ] **Step 1: Write/extend the failing tests**

In `tests/FacadeTest.php`:

```php
public function test_each_m3_facade_resolves_its_container_key(): void
{
    self::assertInstanceOf(MoonService::class, Crescent::getFacadeRoot());
    self::assertInstanceOf(HijriService::class, Hijri::getFacadeRoot());
}

public function test_crescent_facade_is_mockable(): void
{
    Crescent::swap(Mockery::mock($this->app->make(MoonService::class))->makePartial());
    $geometry = $this->app->make(MoonService::class)->crescentGeometry();

    Crescent::shouldReceive('crescentGeometry')->once()->andReturn($geometry);

    self::assertSame($geometry, Crescent::crescentGeometry());
}

public function test_hijri_facade_uses_the_service_key(): void
{
    self::assertSame(HijriService::class, (new \ReflectionMethod(Hijri::class, 'getFacadeAccessor'))->invoke(null));
}
```

In `tests/DiscoveryTest.php`, assert the alias map contains exactly the five aliases in the composer-normalized order `AlFalaq`, `Crescent`, `Hijri`, `PrayerTimes`, `Qibla`, delete the old "Crescent and Hijri arrive in M3" negative assertions, and rename the test to `test_discovery_manifest_declares_provider_and_all_aliases()`.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter 'FacadeTest|DiscoveryTest'` — expected: facade classes not found.

- [ ] **Step 3: Write the facades**

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\Laravel\Services\MoonService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static CrescentGeometry crescentGeometry(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static array<string, CrescentVerdict> crescentVerdicts(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static CrescentGeometryOutcome crescentGeometryWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static CrescentEvaluationOutcome crescentEvaluationWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 *
 * @see MoonService
 */
final class Crescent extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MoonService::class;
    }
}
```

`src/Facades/Hijri.php` mirrors it: `@method static HijriDate hijri(\DateTimeInterface|string $instant, string|HijriCalendar|null $calendar = null, Coordinates|array|null $coordinates = null, CalculationParameters|array|null $parameters = null, bool $sunset = false, ?OffsetStore $offsets = null, ?\DateTimeZone $zone = null)` plus the `hijriWithMetadata()` sibling returning `HijriCalculationOutcome`, `@see HijriService`, and `getFacadeAccessor()` returning `HijriService::class`. Add matching `@method` docblocks for the seven new methods to the `AlFalaq` facade without changing its accessor.

- [ ] **Step 4: Declare the aliases**

`composer.json` `extra.laravel.aliases` becomes:

```json
"aliases": {
    "AlFalaq": "AlFalaq\\Laravel\\Facades\\AlFalaq",
    "Crescent": "AlFalaq\\Laravel\\Facades\\Crescent",
    "Hijri": "AlFalaq\\Laravel\\Facades\\Hijri",
    "PrayerTimes": "AlFalaq\\Laravel\\Facades\\PrayerTimes",
    "Qibla": "AlFalaq\\Laravel\\Facades\\Qibla"
}
```

Run `composer update --lock` so the lock content hash stays valid.

- [ ] **Step 5: Expose aliases to Testbench**

Add imports for `Crescent` and `Hijri` in `tests/TestCase.php`, extend `getPackageAliases()` with `'Crescent' => Crescent::class` and `'Hijri' => Hijri::class`, and update its comment to "M3 registers all five facades".

- [ ] **Step 6: Verify and commit**

`composer validate:strict && composer normalize:check && composer pint && composer stan && composer rector && composer test -- --filter 'FacadeTest|DiscoveryTest|GovernanceTest'`, then:

```bash
git add src/Facades composer.json composer.lock tests/TestCase.php tests/DiscoveryTest.php tests/FacadeTest.php
git commit -m "feat(m3): add crescent and hijri facades with discovery aliases"
```

---

### Task 6: Parity suite, documentation and final gate

**Files:** Modify `tests/ParityTest.php`, `README.md`, `DESIGN.md`.

- [ ] **Step 1: Extend the parity suite**

Add to `tests/ParityTest.php` one test per M3 public method:

- `test_calendar_keys_match_core_calendars()`: `calendar('tabular')`, `calendar('uqu')`, `calendar('mabims:MY')`, `calendar('mabims:id')` return the matching core strategy class, and `name()`/`country()` match direct construction.
- `test_crescent_geometry_matches_direct_core_call()`: `MoonService` and `AlFalaqService` results equal `CrescentCalculator::default()->atSunset(...)->toArray()`.
- `test_crescent_verdicts_match_direct_core_call()`: identical verdict arrays, exact key order, and at least one exact `toArray()` field assertion (e.g. `criterion`/`zone`) to survive mutation testing.
- `test_crescent_metadata_matches_direct_core_calls()`: both metadata siblings equal the direct core `toArray()` (including `schema_version`, `sources` and `status`).
- `test_hijri_matches_direct_core_call()`: compact and metadata results equal direct `convert()` / `convertWithMetadata()` with the same calendar.
- `test_hijri_sunset_frame_matches_direct_core_call()`: explicit coordinates + parameters, `sunset: true`, compared with a direct core call using `changeAtSunset: true`.

- [ ] **Step 2: Update README**

- Line 7: state that M3 (moon geometry, verdicts, Hijri, five facades) ships now; M2 (timetable/caching/next-prayer/Sunnah) remains pending.
- Line 13: replace "arrive in M2/M3" with an accurate M3-shipped / M2-pending status; keep the "not production-ready until v0.1.0" warning.
- Line 23 and the discovery paragraph: all five facades are available; no "planned for M3" wording remains.
- Quick start: add a `Crescent`/`Hijri` example using only implemented methods, e.g. `AlFalaq::crescentVerdicts()[...]` and `AlFalaq::hijri(now('Asia/Kuala_Lumpur'), calendar: 'mabims:MY')`; note that provenance is opt-in via the three new `*WithMetadata()` siblings (`crescentGeometryWithMetadata()`, `crescentEvaluationWithMetadata()`, `hijriWithMetadata()`) and that `sunset: true` requires explicit coordinates and parameters.
- Keep the clock-seam and config sections unchanged; add M3 parity/exception propagation to the testing paragraph.

- [ ] **Step 3: Update DESIGN**

- §22: mark M3 as shipped and M2 as deferred (this branch adds no M2 method).
- §11.6: add a short staging note that M3 was implemented ahead of M2 and that the contract currently contains the M1+M3 methods only; M2 will add its four methods when implemented.
- §21: leave planned docs alone; do not create `docs/api.md` in M3.

- [ ] **Step 4: Run the full gate suite**

`composer ci` — expected: audit, strict validation, normalize, dependency analysis, Pint, PHPStan max, Rector dry-run, all tests, ≥95% line coverage, ≥95% MSI. If MSI/coverage falls below target, add exact-value assertions or missing edge-path tests (no baselines, no ignored mutants).

- [ ] **Step 5: Commit**

```bash
git add tests/ParityTest.php README.md DESIGN.md
git commit -m "feat(m3): extend parity suite and document moon and hijri APIs"
```

---

## Self-review (run before execution; result below)

Reviewer checks performed against `DESIGN.md`, the shipped M0/M1 code, and the installed core v0.5.0 source:

1. **Scope:** M0/M1 are complete and green on `main`; M2 is deliberately deferred. The contract must therefore be M1+M3 (12 methods), not M1+M2+M3 (16). A governance test locks the exact list so M2 cannot leak in silently.
2. **Sibling names:** §11.1 defines `crescentEvaluationWithMetadata()`, not `crescentVerdictsWithMetadata()`. The plan follows §11.1 exactly; §11.6's "their siblings" is read against the frozen §11.1 baseline.
3. **Sunset frame:** Config coordinates/parameters must not be used as a fallback when `sunset: true`, otherwise core's `ConfigurationException` would never fire and D12 would be broken. `HijriService::observer()` uses `CoordinatesFactory::from($value)` with no config default; `parameters()` returns null when omitted.
4. **Clock:** Hijri conversion takes an instant, never "today", so it must not consult `Clock`. Crescent methods consult it only via `CivilDateResolver` when `$date` is null; `ClockSpyTest` is extended to assert both paths.
5. **Input normalisation:** `DateTimeImmutable` is passed through, `DateTimeInterface` is converted via `createFromInterface()` (no `setTimezone()`), strings are restricted to an absolute `YYYY-MM-DD` prefix and parsed in the explicit `$zone`/config zone. Carbon never reaches core.
6. **Core seams:** M0 already binds `CrescentCalculator` and `GregorianToHijriConverter` as overridable singletons. MoonService/HijriService inject those bindings rather than constructing calculators, preserving §9's override seam. `CalendarRegistry` is package-owned and stateless.
7. **Calendar grammar:** Per-call keys are validated again in the registry even though the config reader validates defaults; `mabims:CODE` is case-insensitive only for the country code, with no silent fallback. `MabimsCountry::tryFrom(strtoupper(...))` matches the existing config reader and §8.3's `fromString()` semantics.
8. **Provenance:** Metadata methods call the matching core sibling once; no recomputation, no key rewriting, no clock read, no warning-code invention (§16).
9. **Discovery:** The five aliases are staged with their classes; `composer.lock` hash is refreshed and `DiscoveryTest` asserts the exact map. Facade mocking uses partial instances of final services.
10. **Gates:** New tests include direct-core parity for every new method, exception paths, calendar key variants, instant handling, and clock expectations so 95% coverage and 95% MSI remain achievable without baselines.
11. **Docs:** README and DESIGN will state M3 shipped / M2 pending; no unsupported timetable or caching example will be added.

**Review fixes applied before execution:**

- **Forward reference fixed:** Task 2 no longer touches `HijriService` in `ClockSpyTest`; Task 3 now owns that addition and lists `tests/ClockSpyTest.php` in its files and commit.
- **Sibling count corrected:** Task 6 documents three new metadata siblings, matching the frozen §11.1 baseline (not four).

**Parallelism map:** `SEQUENTIAL: Task0 -> Task1 -> Task2 -> Task3 -> Task4 -> Task5 -> Task6` (each task consumes the previous task's classes/bindings/contract; no independent group can be reordered).

**Verdict:** `[OKAY]` — no blocking issues. The plan is internally consistent with the frozen signatures, the staged-contract rule, and the installed core API. Approved for execution.

---

## Post-execution review fixes

A final branch review found no blocking issues but four minor gaps, all fixed before the PR:

1. `MoonService::observer()` now reads `alfalaq.coordinates` only when the caller omits coordinates, matching the M1 services. A malformed config value can no longer break a valid explicit-coordinate call (new regression test added).
2. Tests now prove explicit coordinates and explicit calendar keys beat different config defaults, rather than mirroring the shipped defaults: `MoonServiceTest`, `ParityTest`, `HijriServiceTest`.
3. `CalendarRegistryTest` and `ParityTest` now assert the country for non-MY MABIMS keys (ID/SG/BN), so a table-mapping regression cannot pass silently.
4. `DESIGN.md` §17.2 now lists the invalid `string` date/instant as a bridge-side `ValidationException` case.

### PR review fixes

All seven unique automated PR findings were valid and were fixed before merge:

- `CalendarRegistry` sanitises control characters in validation messages; documented with a regression test.
- `HijriService` resolves an application-bound `OffsetStore` when the caller omits one, while an explicit `$offsets` still wins (§7.1 step 8 / §11.4); tests cover both paths and use distinctive offset values.
- `CivilDateResolver` now accepts only absolute date/time grammar, so relative suffixes such as `2025-03-01 +1 day` are rejected by the crescent APIs.
- `HijriService` inspects `DateTimeImmutable::getLastErrors()` so PHP-normalised impossible times (`24:00`) are rejected; `23:59:59` remains valid.
- `CarbonImmutable` is normalised to a native `DateTimeImmutable` before core, while native `DateTimeImmutable` instances (including the recording test double) stay verbatim.
- The identity test now requires the three field reads core performs on the original instant; the offset-store test uses a distinctive value.
