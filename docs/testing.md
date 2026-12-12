# Testing

The suite uses Orchestra Testbench and asserts that every wrapper output equals the documented direct core call. Tests are enforced gates, not illustrative examples (DESIGN §18). No test modifies the core repository.

## Running the gates

```bash
# Every local gate, in CI order:
COMPOSER_PROCESS_TIMEOUT=1200 composer ci
```

| Gate | Command | Threshold |
|---|---|---|
| Dependency audit | `composer audit:deps` | clean; advisories are never disabled |
| Manifest hygiene | `composer validate:strict`, `composer normalize:check`, `composer deps:analyse` | clean, lock hash valid |
| Style and modernisation | `composer pint`, `composer rector` (dry-run) | clean |
| Static analysis | `composer stan` | PHPStan max + Larastan over `src/` and `tests/` |
| Unit/integration | `composer test` | all green |
| Line coverage | `composer test:coverage && composer coverage:check` | **95% minimum** |
| Mutation score | `composer infection` | **95% MSI minimum** |

CI repeats these on PHP 8.2 / Laravel 12 (`prefer-lowest`, Testbench 10), PHP 8.3 and 8.4 / Laravel 13 (`prefer-stable`, Testbench 11), plus a PHP 8.4 quality job. See `.github/workflows/ci.yml` and DESIGN §18.1. If coverage or MSI drops, strengthen the tests rather than adding baselines or weakening assertions.

## Fake clock

"Today" is resolved only at the application edge. `LaravelClock` reads `Illuminate\Support\Facades\Date::now('UTC')`, so tests freeze time through Laravel's Date facade:

```php
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Facades\PrayerTimes;
use Illuminate\Support\Facades\Date;

Date::setTestNow('2025-03-01 10:00:00');
$schedule = PrayerTimes::prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
```

Rules asserted by `ClockTest` and `ClockSpyTest`:

- `nextPrayer($today, $tomorrow)` with an explicit `$now` makes **zero** clock reads; omitting `$now` makes **exactly one**.
- `sunnah()` reads the clock only when `$date` is omitted; a supplied date makes zero reads.
- Crescent methods read the clock only when the date is omitted; `hijri()` always takes an explicit instant.
- No clock read occurs in provider registration, constructors or factories, and none occurs inside a core calculation.
- An explicit non-UTC instant is converted with `DateTimeImmutable::createFromInterface()->setTimezone(UTC)` before reaching core; the returned `NextPrayer` is asserted by value plus exact `prayer`, `at` (`DATE_ATOM`) and `inSeconds` fields.

## Mocking facades

Concrete services are `final`, so `shouldReceive()` alone cannot double them. Swap a partial Mockery mock of the resolved instance:

```php
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Mockery;

PrayerTimes::swap(Mockery::mock(app(PrayerTimesService::class))->makePartial());
```

Facade tests assert the expected container key for all five aliases (`AlFalaq`, `PrayerTimes`, `Qibla`, `Crescent`, `Hijri`) and that mocked calls reach the focused service with the expected arguments. `DiscoveryTest` keeps the exact five aliases; M4 adds none.

## Direct-core parity

`ParityTest` compares each wrapper method with the direct core call for representative inputs, including metadata envelopes:

- single-day prayer times and Qibla against the core calculator calls;
- crescent geometry, verdicts and their envelopes against `CrescentCalculator`;
- Hijri conversion and envelopes against `GregorianToHijriConverter`;
- timetables and per-day envelopes against `TimetableService::monthly()`/`monthlyWithMetadata()` (with caching disabled);
- next prayer against `NextPrayerResolver::resolve()` and Sunnah against `SunnahCalculator::fromCalculator()`.

Where a core value object has no `toArray()` (for example `NextPrayer` and `SunnahTimes` in v0.5.0), assert equality on the value object plus exact public readonly fields. Assert row counts and element types too, so comparisons cannot pass vacuously.

## Cache tests

`TimetableCacheTest` and the service tests cover:

- key stability for identical inputs and key changes for coordinates, year, month, every `CalculationParameters` field, `LibraryVersion::CURRENT`, `CalculationMethod::SOURCE_VERSION`, package version, prefix and discriminator;
- base64 encoding of every non-null discriminator, including invalid UTF-8, and a golden key derived from the installed version constants so supported core 0.6.x stays green;
- one `put`/`forever()` on a miss, zero on a hit, and no store access when caching is disabled;
- bypass for `bind()`, `instance()`, `extend()` and contextual overrides without a discriminator, and opt-in with a distinct discriminator;
- rejection of malformed rows, wrong-month and shifted sequences, with a Tromsø polar regression for legal `NEAREST_DAY` output;
- store read/write failure, a write reporting `false`, a throwing logger and key-serialisation failure all degrading to a fresh calculation without swallowing core exceptions;
- non-positive TTL config rejection and exact TTL forwarding;
- `timetableWithMetadata()` never touching the cache store.

Do not weaken these regressions: each one documents a bug a reviewer previously caught.

## Governance and documentation checks

`GovernanceTest` enforces strict types, no debug calls, final concrete classes, layer import rules, prose docblocks, the exact 16 staged `AlFalaqService` method names, and PHP snippet syntax/import validity in `README.md` and top-level `docs/*.md`. `docs/plans/` is excluded because its fenced snippets are internal fragments, not standalone files. `examples/*.php` files are linted for syntax; non-Blade examples must also declare `strict_types=1`. Blade directives are inline HTML, so their lint covers only surrounding PHP.

A new API slice is done only when all of these hold (DESIGN §18.3): every test green on the matrix; Pint and PHPStan max clean; `composer validate --strict` clean; a parity test for every new public method; README + DESIGN + changelog updated in the same commit; and no core file modified.
