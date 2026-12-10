# M2 — Time & Caching Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship the last functional milestone of `al-falaq/laravel`: monthly timetables with an opt-in, version-aware cache, deterministic next-prayer resolution through the edge clock, and Sunnah night markers, exposed through the `AlFalaq` and `PrayerTimes` facades and the aggregate contract — with no calculation logic or core changes.

**Architecture:** M0/M1/M3 stay unchanged in responsibility. M2 adds one package class (`Caching\TimetableCache`) and extends `Services\PrayerTimesService`, which already owns the single-day calculator seam. Per D08, every calculation still derives a fresh `PrayerTimesCalculator` from the caller's `CalculationParameters`; the provider's `TimetableService` binding remains transient and calculator-free. The cache stores only compact `list<PrayerSchedule>` rows — provenance envelopes are never cached (§15.1). The contract grows by exactly four methods (`timetable()`, `timetableWithMetadata()`, `nextPrayer()`, `sunnah()`), taking the staged surface from 12 to **16 methods** (§11.6). No new facade or discovery alias is added: all five aliases were staged in M3.

**Tech Stack:** PHP 8.2+, Laravel 12/13, `al-falaq/al-falaq` ^0.5.0 || ^0.6.0 (v0.5.0 pinned), Orchestra Testbench 10/11, PHPUnit 11/12/13, PHPStan max + Larastan, Pint, Rector, Infection (95% MSI), 95% line coverage.

---

## Global constraints (inherit into every task)

- Branch: `feat/m2-time-caching`. Never modify `/home/leonidas/.local/share/opencode/repos/github.com/Al-Falaq/al-falaq`.
- `declare(strict_types=1)` in every PHP file; PSR-4 `AlFalaq\Laravel\` → `src/`, `AlFalaq\Laravel\Tests\` → `tests/`; one class per file; all concrete classes `final` (prefer `final readonly` for stateless adapters).
- No `AlFalaq\AlFalaq\Astro\` import, no class under `AlFalaq\AlFalaq\`, no Carbon or other framework type passed into a core signature, no `env()` or `config_path()` in `src/`, no `dd`/`dump`/`var_dump`.
- No clock read in `register()`, constructors or factories. `nextPrayer()` reads the clock only when `$now` is omitted; `timetable()` and `sunnah()` use the caller's explicit date inputs or the existing `CivilDateResolver` "today" seam.
- Core exceptions propagate unchanged. Cache failures are the only swallowed exceptions; they are logged through `Psr\Log\LoggerInterface` and calculation proceeds.
- Return only core value objects and core envelopes; no wrapper DTOs. Compact methods stay compact; provenance is opt-in through `timetableWithMetadata()`.
- Caching is **disabled by default** (`alfalaq.cache.enabled`); metadata envelopes are never cached.
- A caller-supplied `$cacheDiscriminator` joins the cache key. If the container's `TimetableService` binding is no longer the package's default and no discriminator is supplied, caching is bypassed for that call — no silent fallback (§15.4).
- Commit after every task. Commit messages: `feat(m2): ...` (plan commit uses `docs(m2): ...`).
- Gate after every task: `composer pint && composer stan && composer rector && composer test`. Final task also runs `composer ci`.
- Reference: `DESIGN.md` §§3.1, 5, 7, 9, 11, 12, 15, 16, 17, 18, 22, Appendix A/B; M3 plan for workflow conventions.

## File structure (locked before tasks)

```
docs/plans/2026-12-09-m2-time-caching.md        Task 0 – this plan + reviews
src/Caching/TimetableCache.php                  Task 1 – key, remember, bypass, degradation
src/Caching/DefaultTimetableMarker.php          Task 1 – contract-only default-binding detection
tests/TimetableCacheTest.php                    Task 1
src/AlFalaqServiceProvider.php                  Task 1 (cache binding + sentinel), Task 2
composer.json / composer.lock                   Task 1 (composer-runtime-api, psr/log)
src/Services/PrayerTimesService.php             Task 2 – four new operations
tests/PrayerTimesServiceTest.php                Task 2
src/Contracts/AlFalaqService.php                Task 3 – four new methods
src/Services/AlFalaqManager.php                 Task 3 – four delegations
tests/AlFalaqManagerTest.php                    Task 3
tests/GovernanceTest.php                        Task 3 – exact staged 16-method list
src/Facades/AlFalaq.php                         Task 4 – @method docblocks only
src/Facades/PrayerTimes.php                     Task 4 – @method docblocks only
tests/FacadeTest.php                            Task 4
tests/ClockTest.php / tests/ClockSpyTest.php    Task 2/5 – deterministic clock seam
tests/ParityTest.php                            Task 5 – M2 direct-core parity
README.md / DESIGN.md                           Task 5
```

No new facade classes, aliases, calendar services or M3 code changes. Do not implement M4 release docs here.

---

### Task 0: Land the plan and get an independent review

- [ ] **Step 1: Commit this plan**

```bash
git add docs/plans/2026-12-09-m2-time-caching.md
git commit -m "docs(m2): add self-reviewed time and caching implementation plan"
```

- [ ] **Step 2: Spawn an agent to review the plan**

Use a fresh `php-architect` subagent with the plan path, `DESIGN.md` §§11/12/15/18/22, the current M0/M1/M3 code and the installed core v0.5.0 source as context. Ask specifically for blockers, forward references, signature drift, cache-key correctness, custom-calculator bypass correctness and executable QA. Record the verdict and any fixes in a "Plan review" section below before Task 1.

- [ ] **Step 3: Commit review fixes, if any**

```bash
git add docs/plans/2026-12-09-m2-time-caching.md
git commit -m "docs(m2): apply plan review fixes"
```

---

### Task 1: TimetableCache

**Files:** Create `src/Caching/TimetableCache.php`, `tests/TimetableCacheTest.php`; modify `src/AlFalaqServiceProvider.php`, `composer.json`, `composer.lock`.

- [ ] **Step 1: Write the failing tests**

`tests/TimetableCacheTest.php` must cover:

1. Two identical inputs produce the same key; changing year, month, coordinates, any `CalculationParameters` field, `LibraryVersion::CURRENT`, `CalculationMethod::SOURCE_VERSION`, package version, prefix or discriminator changes the key. Compute keys with `TimetableCache::key(...)` and compare with `assertNotSame`.
2. `remember()` returns the computed `list<PrayerSchedule>` on a miss and the stored rows on a hit (use a fake `Illuminate\Contracts\Cache\Repository` counting `get`/`put` calls; assert one `put` then zero on the second call).
3. `cache.enabled = false` calls the calculator every time and never touches the store.
4. A malformed cached value (wrong type or not a list of `PrayerSchedule`) is discarded and recomputed.
5. Store `get()`/`put()` throwing `\RuntimeException` is logged and calculation still returns; assert `LoggerInterface::warning()` was called.
6. Both custom `TimetableService` forms bypass cache when no discriminator is supplied: replacing the `bind()` closure **and** overriding with `instance()`. With a discriminator the cache is used and its key differs from the default-binding key.
7. `null` TTL stores forever (`forever()` used), configured TTL is passed to `put()`.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter TimetableCacheTest` — expected failure: class not found / binding resolution exception.

- [ ] **Step 3: Add runtime dependencies**

In `composer.json`:

```json
"require": {
    "php": "^8.2",
    "al-falaq/al-falaq": "^0.5.0 || ^0.6.0",
    "composer-runtime-api": "^2.0",
    "illuminate/contracts": "^12.0 || ^13.0",
    "illuminate/support": "^12.0 || ^13.0",
    "psr/log": "^1.1 || ^2.0 || ^3.0"
}
```

Run `composer update --lock --no-interaction`; the added packages are virtual/already transitive, so no dependency versions should change.

- [ ] **Step 4: Write the cache and binding marker**

> **Superseded during implementation:** the boolean-flag marker and container-probing `usesDefaultCalculator()` sketched below were replaced by the WeakMap identity registry described in "Post-implementation review fixes". The shipped code is authoritative.

`src/Caching/DefaultTimetableMarker.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Caching;

/** Set by the package's default TimetableService binding so overrides are detectable. */
final class DefaultTimetableMarker
{
    public bool $used = false;
}
```

`src/Caching/TimetableCache.php`:

```php
<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Caching;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LibraryVersion;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;

/** Opt-in, version-complete cache for compact monthly timetables. */
final readonly class TimetableCache
{
    public const DEFAULT_BINDING_KEY = 'alfalaq.timetable.default_binding';

    public function __construct(
        private Factory $cache,
        private Container $container,
        private LoggerInterface $logger,
        private string $packageVersion,
    ) {}

    /**
     * Build the canonical SHA-256 cache key for one timetable request.
     *
     * @return string Fully prefixed key.
     */
    public function key(
        Coordinates $coordinates,
        int $year,
        int $month,
        CalculationParameters $parameters,
        ?string $discriminator,
        string $prefix,
    ): string {
        $input = [
            'coordinates' => $coordinates->toArray(),
            'year' => $year,
            'month' => $month,
            'parameters' => $parameters->toArray(),
            'library_version' => LibraryVersion::CURRENT,
            'method_source_version' => CalculationMethod::SOURCE_VERSION,
            'package_version' => $this->packageVersion,
            'discriminator' => $discriminator,
        ];

        return $prefix.hash('sha256', (string) json_encode(self::sortRecursive($input), JSON_THROW_ON_ERROR));
    }

    /**
     * Return cached schedules or compute and store them.
     *
     * @param  \Closure(): list<PrayerSchedule>  $compute
     * @return list<PrayerSchedule>
     */
    public function remember(string $key, \Closure $compute, bool $enabled, ?string $storeName, ?int $ttl): array
    {
        if (! $enabled) {
            return $compute();
        }

        try {
            /** @var Repository $store */
            $store = $this->cache->store($storeName);
            $cached = $store->get($key);
        } catch (\Throwable $exception) {
            $this->logger->warning('alfalaq timetable cache read failed', ['exception' => $exception]);

            return $compute();
        }

        if (is_array($cached) && self::isValidRows($cached)) {
            /** @var list<PrayerSchedule> $cached */
            return $cached;
        }

        $computed = $compute();

        try {
            if ($ttl === null) {
                $store->forever($key, $computed);
            } else {
                $store->put($key, $computed, $ttl);
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('alfalaq timetable cache write failed', ['exception' => $exception]);
        }

        return $computed;
    }

    /**
     * Whether the container still uses the calculator-free binding the package registered.
     *
     * Only the Container contract's make() is used: the default binding sets the
     * marker when it runs, so both bind() and instance() overrides stay visible.
     */
    public function usesDefaultCalculator(): bool
    {
        $marker = $this->container->make(self::DEFAULT_BINDING_KEY);

        if (! $marker instanceof DefaultTimetableMarker) {
            return false;
        }

        $marker->used = false;
        $this->container->make(TimetableService::class);

        return $marker->used;
    }

    /** @param  array<mixed>  $value */
    private static function isValidRows(array $value): bool
    {
        if (! array_is_list($value) || $value === []) {
            return false;
        }

        foreach ($value as $row) {
            if (! $row instanceof PrayerSchedule) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<mixed>  $value @return array<mixed> */
    private static function sortRecursive(array $value): array
    {
        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortRecursive($item);
            }
        }

        return $value;
    }
}
```

- [ ] **Step 5: Bind the cache and the default-binding sentinel in the provider**

```php
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\Laravel\Caching\DefaultTimetableMarker;
use AlFalaq\Laravel\Caching\TimetableCache;
use Composer\InstalledVersions;
use Illuminate\Contracts\Container\Container;

// in register(), next to the other package singletons:
$marker = new DefaultTimetableMarker;
$this->app->instance(TimetableCache::DEFAULT_BINDING_KEY, $marker);
$this->app->bind(TimetableService::class, static function (Container $app) use ($marker): TimetableService {
    $marker->used = true;

    return TimetableService::default();
}); // replaces the existing bind
$this->app->singleton(
    TimetableCache::class,
    fn (Container $app): TimetableCache => new TimetableCache(
        $app->make(\Illuminate\Contracts\Cache\Factory::class),
        $app,
        $app->make(\Psr\Log\LoggerInterface::class),
        InstalledVersions::getPrettyVersion('al-falaq/laravel') ?? 'unknown',
    ),
);
```

Do not change any `register()` clock behaviour.

- [ ] **Step 6: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'TimetableCacheTest|BindingTest'`, then:

```bash
git add src/Caching/TimetableCache.php src/Caching/DefaultTimetableMarker.php src/AlFalaqServiceProvider.php composer.json composer.lock tests/TimetableCacheTest.php
git commit -m "feat(m2): add version-aware timetable cache"
```

---

### Task 2: Extend PrayerTimesService

**Files:** Modify `src/Services/PrayerTimesService.php`, `src/AlFalaqServiceProvider.php`, `tests/PrayerTimesServiceTest.php`, `tests/ClockSpyTest.php`.

- [ ] **Step 1: Write the failing tests**

In `tests/PrayerTimesServiceTest.php` add:

1. `timetable(2025, 3, $coordinates, $parameters, 'discriminator')` equals direct `TimetableService::default()->monthly(...)`; with cache disabled by config this must not read the cache store.
2. `timetableWithMetadata()` equals direct `monthlyWithMetadata()` on every row's `toArray()`.
3. Invalid month (`13`) throws core `ValidationException`.
4. `nextPrayer($today, $tomorrow)` with `Date::setTestNow('2025-03-01 10:00:00')` equals direct `NextPrayerResolver::default()->resolve(..., 10:00 UTC)`, asserted via `assertEquals()` on the `NextPrayer` value object plus exact `prayer`, `at` (`DATE_ATOM`) and `inSeconds` checks (`NextPrayer` has no `toArray()`); an explicit non-UTC `$now` is converted to UTC and equals the direct call with that UTC instant.
5. `sunnah()` equals `SunnahCalculator::fromCalculator(PrayerTimesCalculator::defaultFor($params), $coords, $date, $params)->calculate()` by exact field assertions: `assertEquals()` on the `SunnahTimes` value objects plus `assertSame()` on each of `middleOfNight`, `firstThird`, `lastThird`, `fajr` and `maghrib` formatted as `DATE_ATOM`. `SunnahTimes` has no `toArray()` in v0.5.0.
6. Per-call coordinates/parameters change the timetable and Sunnah results (use a high-latitude location with `seventh_of_night`).

In `tests/ClockSpyTest.php` add: explicit `$now` makes zero clock calls; omitted `$now` makes exactly one.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter PrayerTimesServiceTest` — expected failure: undefined methods.

- [ ] **Step 3: Extend the service**

Add constructor dependencies: `TimetableService $timetable`, `NextPrayerResolver $nextPrayer`, `TimetableCache $cache`, `Clock $clock`. Implement the four methods with the exact §11.1 signatures:

```php
/** Resolve one calendar month of UTC prayer schedules, optionally cached. @return list<PrayerSchedule> */
public function timetable(
    int $year,
    int $month,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    ?string $cacheDiscriminator = null,
): array {
    $observer = $this->observer($coordinates);
    $resolved = $this->parameters($parameters);
    $settings = $this->configuration->cache();
    $key = $this->cache->key($observer, $year, $month, $resolved, $cacheDiscriminator, $settings['prefix']);
    $bypass = ! $this->cache->usesDefaultCalculator() && $cacheDiscriminator === null;

    return $this->cache->remember(
        $key,
        fn (): array => $this->timetable->monthly($observer, $year, $month, $resolved),
        $settings['enabled'] && ! $bypass,
        $settings['store'],
        $settings['ttl'],
    );
}
```

`timetableWithMetadata()` has the same arguments, always calls `monthlyWithMetadata()` (no cache), and returns `list<PrayerCalculationOutcome>`.

```php
/** Resolve the upcoming prayer across today and tomorrow with a fakeable clock. */
public function nextPrayer(PrayerSchedule $today, PrayerSchedule $tomorrow, ?\DateTimeInterface $now = null): NextPrayer
{
    $nowUtc = $now === null
        ? $this->clock->nowUtc()
        : \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'));

    return $this->nextPrayer->resolve($today, $tomorrow, $nowUtc);
}

/** Resolve Sunnah night markers for one observer and civil date. */
public function sunnah(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    CalculationParameters|array|null $parameters = null,
    ?\DateTimeZone $zone = null,
): SunnahTimes {
    $resolved = $this->parameters($parameters);

    return SunnahCalculator::fromCalculator(
        PrayerTimesCalculator::defaultFor($resolved),
        $this->observer($coordinates),
        $this->dates->resolve($date, $zone),
        $resolved,
    )->calculate();
}
```

Add prose docblocks on every new public method (`GovernanceTest` enforces it).

- [ ] **Step 4: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'PrayerTimesServiceTest|TimetableCacheTest|ClockSpyTest|ClockTest'`, then:

```bash
git add src/Services/PrayerTimesService.php src/AlFalaqServiceProvider.php tests/PrayerTimesServiceTest.php tests/ClockSpyTest.php
git commit -m "feat(m2): add timetable, next-prayer and sunnah services"
```

---

### Task 3: Grow the aggregate contract and manager

**Files:** Modify `src/Contracts/AlFalaqService.php`, `src/Services/AlFalaqManager.php`, `tests/AlFalaqManagerTest.php`, `tests/GovernanceTest.php`, `tests/BindingTest.php`.

- [ ] **Step 1: Extend tests first**

`AlFalaqManagerTest` must compare all four new manager methods with direct `PrayerTimesService` calls, including metadata rows and a fake-clock `nextPrayer()` result. `GovernanceTest::test_staged_contract_methods_match_m1_plus_m3()` becomes `test_staged_contract_methods_match_m1_m2_m3()` and its expected list gains `timetable`, `timetableWithMetadata`, `nextPrayer`, `sunnah` (16 names total). `BindingTest` adds `'timetable cache' => [TimetableCache::class]`.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter 'AlFalaqManagerTest|GovernanceTest|BindingTest'` — expected failure: undefined methods / contract mismatch.

- [ ] **Step 3: Add the four §11.1 signatures to the contract**

```php
/** Resolve one calendar month of UTC prayer schedules, optionally cached. @return list<PrayerSchedule> */
public function timetable(
    int $year,
    int $month,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    ?string $cacheDiscriminator = null,
): array;

/** Resolve the upcoming prayer across today and tomorrow with a fakeable clock. */
public function nextPrayer(
    PrayerSchedule $today,
    PrayerSchedule $tomorrow,
    ?\DateTimeInterface $now = null,
): NextPrayer;

/** Resolve Sunnah night markers for one observer and civil date. */
public function sunnah(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    CalculationParameters|array|null $parameters = null,
    ?\DateTimeZone $zone = null,
): SunnahTimes;

/** Resolve one calendar month of per-day provenance envelopes, never cached. @return list<PrayerCalculationOutcome> */
public function timetableWithMetadata(
    int $year,
    int $month,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    ?string $cacheDiscriminator = null,
): array;
```

Append them; do not touch existing signatures.

- [ ] **Step 4: Add four one-line delegations to `AlFalaqManager`**

Delegate all four to `PrayerTimesService`, with matching docblocks and the `?string $cacheDiscriminator` forwarded for `timetableWithMetadata()` even though it is unused by the service (frozen signature).

- [ ] **Step 5: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'AlFalaqManagerTest|GovernanceTest|BindingTest|FacadeTest'`, then:

```bash
git add src/Contracts/AlFalaqService.php src/Services/AlFalaqManager.php tests/AlFalaqManagerTest.php tests/GovernanceTest.php tests/BindingTest.php
git commit -m "feat(m2): grow the aggregate contract with time and cache methods"
```

---

### Task 4: Facade docblocks

**Files:** Modify `src/Facades/AlFalaq.php`, `src/Facades/PrayerTimes.php`, `tests/FacadeTest.php`.

- [ ] **Step 1: Extend the tests**

Assert that both facades still resolve their existing container keys and that `PrayerTimes::timetable(...)`/`AlFalaq::sunnah(...)` reach the service by swapping a partial mock of `PrayerTimesService`. No new alias assertion: `DiscoveryTest` must keep the exact five aliases from M3.

- [ ] **Step 2: Run it to verify it fails**

`vendor/bin/phpunit --no-coverage --filter FacadeTest` — expected failure on the new calls.

- [ ] **Step 3: Add `@method` docblocks**

Add the four M2 methods to `AlFalaq` and `PrayerTimes` docblocks with core return types (`list<PrayerSchedule>`, `NextPrayer`, `SunnahTimes`, `list<PrayerCalculationOutcome>`). Do not change `getFacadeAccessor()` or `composer.json`.

- [ ] **Step 4: Verify and commit**

`composer pint && composer stan && composer rector && composer test -- --filter 'FacadeTest|DiscoveryTest|GovernanceTest'`, then:

```bash
git add src/Facades/AlFalaq.php src/Facades/PrayerTimes.php tests/FacadeTest.php
git commit -m "feat(m2): document time and cache methods on facades"
```

---

### Task 5: Parity, documentation and final gate

**Files:** Modify `tests/ParityTest.php`, `README.md`, `DESIGN.md`.

- [ ] **Step 1: Extend the parity suite**

Add one direct-core parity test per M2 method:

- `test_timetable_matches_direct_core_call()` — `TimetableService::default()->monthly()` vs focused service and manager; run with cache disabled.
- `test_timetable_metadata_matches_direct_core_call()` — every row's `toArray()` compared.
- `test_next_prayer_matches_direct_core_call()` — fixed UTC `$now` and fake-clock omitted `$now`.
- `test_sunnah_matches_direct_core_call()` — direct `SunnahCalculator::fromCalculator()` result.

Also assert exact returned row count (31 for March 2025) and that all rows are core `PrayerSchedule` instances to avoid tautological comparisons.

- [ ] **Step 2: Update README**

- Implementation status: M2 now shipped; M0/M1/M2/M3 complete and M4 (release docs/tag) pending.
- Quick start: add a timetable example with named argument `cacheDiscriminator:`, a next-prayer example with explicit `$now`, and a Sunnah example; note caching is opt-in and metadata is opt-in via `timetableWithMetadata()`.
- Testing paragraph: mention cache key/invalidation, clock determinism and M2 parity gates.
- Keep the "not production ready until v0.1.0" warning.

- [ ] **Step 3: Update DESIGN**

- §22 roadmap: M2 **shipped**; M4 pending.
- §11.6 staging note: contract now has all 16 methods (M1+M2+M3); M4 only adds docs/release work.
- §15: confirm implementation details (cache key, custom-calculator sentinel, failure behaviour) match shipped code; no design signature changes.

- [ ] **Step 4: Run the full gate suite**

`composer ci` — expected: audit, strict validation, normalize, dependency analysis, Pint, PHPStan max, Rector dry-run, all tests, ≥95% line coverage, ≥95% MSI. Strengthen tests rather than adding baselines if coverage/MSI drops.

- [ ] **Step 5: Commit**

```bash
git add tests/ParityTest.php README.md DESIGN.md
git commit -m "feat(m2): extend parity suite and document timetable and cache APIs"
```

---

## Self-review (run before execution; result below)

Reviewer checks performed against `DESIGN.md`, the shipped M0/M1/M3 code, and the installed core v0.5.0 source:

1. **Staging:** M2 adds exactly four methods; the contract becomes 16 methods. Governance locks the exact list so no method is accidentally omitted or duplicated.
2. **Provenance:** only `timetableWithMetadata()` exists for metadata; it is never cached, matching §15.1. `timetable()` stays compact.
3. **D08:** timetable and Sunnah calculations derive `PrayerTimesCalculator::defaultFor($params)` per call; no singleton calculator is introduced. The provider binding stays calculator-free.
4. **Custom calculators:** *(superseded — see "Post-implementation review fixes")* the provider stores the exact binding closure under a package-owned sentinel key; `TimetableCache::usesDefaultCalculator()` compares closure identity. A custom binding without a discriminator bypasses cache (§15.4), and with one it changes the key.
5. **Cache key:** includes canonicalised coordinates, year/month, complete `CalculationParameters::toArray()`, `LibraryVersion::CURRENT`, `CalculationMethod::SOURCE_VERSION`, package version and discriminator; recursive key sorting makes array order irrelevant.
6. **Failure behaviour:** only cache reads/writes are caught and logged; calculation and core exceptions always propagate (§17). Malformed cached rows are discarded.
7. **Clock:** `nextPrayer()` reads `Clock` once only when `$now` is omitted; explicit instants are converted through `createFromInterface` and forced to zero-offset UTC for core. No clock read in registration, constructors or factories.
8. **No new aliases:** all five facades were already staged in M3; M2 only extends docblocks, avoiding discovery drift.
9. **Dependencies:** `composer-runtime-api` and `psr/log` are declared because the cache reads the installed package version and logs failures; dependency analysis must stay clean.
10. **Gates:** every new public method gets direct-core parity plus edge tests; cache bypass, key stability and clock tests are mutational-strong enough for the 95% MSI gate.

**Verdict:** `[OKAY]` — executable as ordered; no blocking issues identified.

## Plan review (agent)

A `php-architect` subagent reviewed the committed plan and returned **[REJECT]** with three blocking issues. All were fixed here before execution:

1. **Container contract mismatch:** `Illuminate\Contracts\Container\Container` has no `getBindings()`. Replaced closure-identity detection with a package-owned `DefaultTimetableMarker`: the default binding sets `used = true` when it runs, and `usesDefaultCalculator()` resets the marker, calls `make(TimetableService::class)` through the contract, and reads the flag.
2. **`instance()` overrides bypassed detection:** the old closure check missed `Container::instance()`, which only writes `$instances`. The marker approach sees both `bind()` and `instance()` overrides because the default closure never runs; Task 1 test 6 now covers both forms.
3. **Core API mismatch:** `SunnahTimes` (and `NextPrayer`) have no `toArray()` in v0.5.0. Task 2 tests now use `assertEquals` on the value objects plus exact field assertions on their public readonly properties.

Non-blocking reviewer notes also applied: every new contract/service method has a prose docblock summary, and the README example uses the frozen named argument `cacheDiscriminator:`.

**Verdict after fixes:** `[OKAY]` — no blocking issues remain; sequential task order is unchanged.

## Post-implementation review fixes

A dedicated branch review found no blocking issues but six valid notes, all fixed before the PR:

1. **Override detection hardened:** the boolean-marker probe missed `extend()` and contextual bindings. The provider now registers every instance its default binding creates in a WeakMap-backed `DefaultTimetableMarker`, and `TimetableCache::usesDefaultCalculator()` checks the injected instance's identity. Service-level tests cover `bind()`, `instance()`, `extend()` and contextual overrides.
2. **Golden cache key:** `TimetableCacheTest` pins an exact SHA-256 key, so dropping either calculation-version constant from the canonical input fails the suite. *(Superseded by the PR review fixes below: the expectation now derives from the installed constants so supported core 0.6.x stays green.)*
3. **Error-policy reconciliation:** DESIGN §17.2 no longer lists a missing discriminator as a `ValidationException`; §11.4 now states that it bypasses caching.
4. **Metadata caching pinned:** a recording-store test asserts `timetableWithMetadata()` never touches the cache.
5. **Dependency inventory:** DESIGN §4.2 lists `composer-runtime-api` and `psr/log` with their purposes.
6. **Class summaries:** `PrayerTimesService` and `AlFalaqManager` docblocks now describe the post-M2 responsibilities.

## PR review fixes

Automated PR review (Sourcery/CodeRabbit) raised further valid findings, all fixed before merge:

- Invalid UTF-8 discriminators are base64-encoded into the canonical key, and the key is built only when caching will actually be used.
- Cached rows are validated against the requested year/month: exact day count, ascending Fajr order and a middle-row month check; anything else is discarded and recomputed. Under `nearest_day` (the only rule producing duplicate/adjacent-month legal rows) both relaxations apply, with a Tromsø polar regression test.
- Logger failures are guarded so they cannot replace a computed timetable; cache writes reporting `false` are logged.
- The cache key's package component includes the installed source reference, so moving-branch updates invalidate stale rows.
- Non-positive configured TTLs are rejected as invalid `alfalaq.cache` config; TTL forwarding is asserted exactly.
- Service tests assert the actual discriminator-bearing key, a poisoned wrong-month entry is discarded end-to-end, facade delegation uses constrained arguments, manager comparisons use non-default inputs, and the manager's discriminator forwarding is asserted through a recording cache.
- The golden-key test derives its expectation from the installed core version constants, so it stays correct on supported core 0.6.x.
- README's next-prayer example uses an instant matching its schedules, Sunnah's omitted-date clock read is documented, and DESIGN states the discriminator is compact-only and must be distinct per custom calculator.
- Final CodeRabbit follow-ups: `TimetableCache::safeKey()` logs and neutralises canonical-serialisation failures so `PrayerTimesService` calculates without caching; cached rows are now validated against each expected civil day (allowing the previous UTC day at far-eastern longitudes and the next at far-western longitudes, and relaxing the check under `nearest_day`), so shifted sequences are rejected while valid UTC-boundary rows still hit. The dev lockfile was also refreshed to patched Laravel 13.46.0 after new advisories appeared.
