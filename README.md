# al-falaq-laravel

> **v0.1.0 — approved for release.**
>
> The al-falaq core team signed off on 2026-12-12. The tag is pushed only after a green `main` run; see [docs/release-checklist.md](docs/release-checklist.md). For the release notes, see [CHANGELOG.md](CHANGELOG.md); for support, see [DESIGN.md](DESIGN.md) §4.

A Laravel package that wraps the [al-falaq](https://github.com/al-falaq/al-falaq) Islamic astronomy library, providing typed configuration, factories, an edge clock, container bindings, and facades for the core services. M1 ships the prayer-times and Qibla front doors; M3 adds moon-sighting geometry, criterion verdicts and Hijri conversion; M2 adds monthly timetables with opt-in caching, next-prayer and Sunnah helpers. M4 ships the release documentation and examples; v0.1.0 is approved by the al-falaq core team for tagging from a green `main`.

It is a **thin adapter**: all astronomy is performed by al-falaq itself. This package only supplies Laravel-native configuration, dependency-injection bindings, clock handling at the application edge, and opt-in monthly-timetable caching. No framework types, clock reads, or I/O are added to the core library.

## Implementation status

M0 (foundation) shipped: auto-discovered provider, publishable config, typed config reader, parameter/coordinate factories, edge clock seam, and all M0 container bindings. M1 ships single-day prayer times, Qibla, the aggregate `AlFalaqService` contract, and the `AlFalaq` / `PrayerTimes` / `Qibla` facades. M3 ships the calendar registry, `MoonService`, `HijriService`, the `Crescent` / `Hijri` facades, and seven additional aggregate methods. M2 ships monthly timetables, the opt-in version-aware `TimetableCache`, next-prayer resolution and Sunnah markers, bringing the aggregate contract to all 16 methods (see `DESIGN.md` §22). M4 ships the API/caching/testing documentation, minimal examples and the `v0.1.0` changelog. The `v0.1.0` release is signed off by the al-falaq core team; the tag follows a green `main` run as recorded in [docs/release-checklist.md](docs/release-checklist.md). See [CHANGELOG.md](CHANGELOG.md) for release notes.

## Why this package exists

al-falaq is deliberately framework-agnostic: every service is built with `new` or a named factory, and the clock is always passed in explicitly. That is excellent for portability, but it leaves a Laravel developer to repeat the same wiring — parameters from config, a timezone for display, Carbon converted to a `DateTimeImmutable`, a cache key that includes calculation versions — in every project.

This package does that wiring once, idiomatically, and keeps the core's rules intact:

- **Configuration first** — one publishable `config/alfalaq.php` drives defaults.
- **Container-friendly** — typed services, singletons only where they are safe, per-call calculators where parameters vary.
- **Facades with a purpose** — `AlFalaq`, `PrayerTimes`, `Qibla`, `Crescent` and `Hijri` are available now as thin front doors to the same services. They are not a parallel implementation. To mock one, swap a partial of its final service: `PrayerTimes::swap(Mockery::mock(app(PrayerTimesService::class))->makePartial())`.
- **Framework-accurate time** — Carbon is converted to core value objects at the edge; the core never sees Carbon or PHP's default timezone.
- **Deterministic caching** — optional monthly-timetable caching keyed by the complete inputs *and* the calculation versions, so an algorithm change can never serve a stale row.
- **Your results stay core results** — every public method returns the original al-falaq value objects and envelopes; provenance is opt-in through explicit `*WithMetadata()` siblings.

See [DESIGN.md](DESIGN.md) for the founding design, boundaries, API surface, compatibility policy, and acceptance criteria.

## Requirements

| Requirement | Supported |
|---|---|
| PHP | 8.2+ (PHP 8.3+ with Laravel 13) |
| Laravel | 12.x, 13.x |
| Core library | `al-falaq/al-falaq` `^0.5.0 \|\| ^0.6.0` |
| Composer | 2.x |

The package requires only the Illuminate components it actually uses plus the core library. It never makes al-falaq require Laravel.

**Supported versions** ([DESIGN.md](DESIGN.md) §4, §20): Laravel 13 is the primary target (PHP 8.3–8.5) and Laravel 12 is supported (PHP 8.2–8.4); Laravel 11 and older are not supported. The package's own PHP floor is `^8.2` because that is the core floor and Laravel 12 accepts it — Composer naturally resolves PHP 8.3+ for Laravel 13 users. Support covers the current and previous major only; dropping a major is a minor (pre-1.0) or major (post-1.0) event with at least one minor deprecation cycle. Core ranges widen additively, and removing support for a core minor is breaking. The narrower CI-verified "tested against" matrix is in [CHANGELOG.md](CHANGELOG.md).

## Installation

```bash
composer require al-falaq/laravel
```

The service provider is registered automatically through Laravel package discovery. All five facade aliases (`AlFalaq`, `PrayerTimes`, `Qibla`, `Crescent`, `Hijri`) are registered together with their classes. Publish the config only if you need to change defaults:

```bash
php artisan vendor:publish --tag=alfalaq-config
```

## Quick start

### Single-day prayer times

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

Per-call parameters always derive the calculator through `PrayerTimesCalculator::defaultFor($parameters)`; the container's config-derived calculator binding is a convenience only.

### Qibla

```php
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Facades\Qibla;

$qibla = Qibla::qibla(Coordinates::fromDegrees(3.1390, 101.6869));
$direction = $qibla->direction; // degrees from true north
$precise = Qibla::qibla(model: 'wgs84');
```

Provenance is opt-in: use `AlFalaq::prayerTimesWithMetadata()`, `PrayerTimes::prayerTimesWithMetadata()`, `AlFalaq::qiblaWithMetadata()` or `Qibla::qiblaWithMetadata()` when you need the core outcome envelope. The compact methods stay compact and return only core value objects.

### Moon sighting and Hijri

```php
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\Crescent;
use AlFalaq\Laravel\Facades\Hijri;

// Sunset geometry and the four criterion verdicts at the configured location.
$geometry = Crescent::crescentGeometry(date: '2025-03-01');
$verdicts = Crescent::crescentVerdicts(date: '2025-03-01');
$yallop = $verdicts['yallop']->toArray();

// Calendar keys: 'tabular', 'uqu' or 'mabims:<CODE>' (MY, ID, SG, BN).
$hijri = Hijri::hijri(now('Asia/Kuala_Lumpur'), calendar: 'mabims:MY');

// The sunset frame needs an explicit observer and calculation parameters.
$sunsetHijri = AlFalaq::hijri(
    now('Asia/Kuala_Lumpur'),
    calendar: 'uqu',
    coordinates: [3.1390, 101.6869],
    parameters: ['method' => 'jakim'],
    sunset: true,
);
```

Provenance for these operations is opt-in through `crescentGeometryWithMetadata()`, `crescentEvaluationWithMetadata()` and `hijriWithMetadata()`. With `sunset: true`, omitting coordinates or parameters propagates the core `ConfigurationException` — the package never substitutes config defaults for an explicit sunset frame.

### Timetables, next prayer and Sunnah

```php
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;

// Monthly schedules; caching is opt-in via config('alfalaq.cache.enabled').
$month = PrayerTimes::timetable(
    2025,
    3,
    coordinates: [3.1390, 101.6869],
    parameters: ['method' => 'jakim'],
    cacheDiscriminator: 'my-mosque',
);

// Per-day provenance is opt-in and is never cached.
$withMetadata = AlFalaq::timetableWithMetadata(2025, 3);

$today = PrayerTimes::prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
$tomorrow = PrayerTimes::prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));
$next = AlFalaq::nextPrayer($today, $tomorrow, new \DateTimeImmutable('2025-03-01 10:00:00', new \DateTimeZone('UTC')));
$sunnah = PrayerTimes::sunnah(date: CivilDate::fromYmd(2025, 3, 1));
```

`nextPrayer()` resolves "now" through the edge clock only when the third argument is omitted; pass an explicit instant for deterministic tests. A caller-supplied `cacheDiscriminator` joins the version-complete cache key; if an application replaces the default `TimetableService` binding, caching is bypassed unless a discriminator is supplied.

### The clock seam

"Today" is resolved at the application edge, never in the provider, a constructor, or a factory:

```php
use AlFalaq\Laravel\Contracts\Clock;

$nowUtc = app(Clock::class)->nowUtc();
```

Crescent methods read the clock only when you omit the date; Hijri conversion always takes an explicit instant and never reads it. Among the M2 operations, `nextPrayer()` reads the clock only when `$now` is omitted and `sunnah()` reads it when `$date` is omitted, so pass explicit values for deterministic results. Timetable caching is off by default and is never applied to metadata envelopes. See `DESIGN.md` §22 for the remaining M4 release work.

## Configuration

```php
// config/alfalaq.php (after publishing)
return [
    'method' => \AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod::JAKIM->value,
    'madhab' => \AlFalaq\AlFalaq\Prayer\Enums\Madhab::SHAFI->value,
    'timezone' => 'Asia/Kuala_Lumpur',      // display/date interpretation only
    'coordinates' => [3.1390, 101.6869],    // null to require per call
    'qibla' => 'spherical',                 // or 'wgs84'
    'calendar' => 'uqu',                    // 'tabular' | 'uqu' | 'mabims:MY'
    'cache' => [
        'enabled' => false,
        'store' => null,
        'ttl' => null,                      // null = version-keyed, no TTL needed
        'prefix' => 'alfalaq:',
    ],
];
```

Every value is a plain scalar or array, so `php artisan config:cache` is safe. The full config contract and the rules for overriding it are documented in [DESIGN.md](DESIGN.md).

## What this package deliberately does not do

- It does not implement, correct, or duplicate any astronomy.
- It does not change any core result, exception, warning code, status meaning, or `toArray()` shape.
- It does not read the clock during registration, construction, or inside a core calculation; it resolves "today" from the edge clock only when you omit the date argument.
- It does not infer a timezone or coordinates from a location string.
- It does not add framework classes to the core library or make Laravel a core dependency.
- It does not ship CLI, ICS/CSV export, locale packs, or PSR-15/Symfony adapters — those belong to their own packages.

## Testing and quality

The package is tested with Orchestra Testbench against the supported Laravel versions. M0 tests cover config validation and caching, factory overrides and config wiring, container bindings (including transient parameter-derived calculators), the clock seam, auto-discovery, and architecture governance rules. M1 adds a parity suite asserting that every wrapper output is identical to a direct core call, facade-resolution and facade-mocking checks, and edge-date and per-call-parameter coverage. M3 extends parity to calendars, crescent geometry/verdicts/envelopes and Hijri conversion, and adds calendar-key, instant-normalisation, sunset-frame and core-exception propagation tests. M2 extends parity to timetables, per-day envelopes, next prayer and Sunnah markers, and adds cache-key stability/invalidation, custom-calculator bypass, cache-failure degradation and fake-clock determinism tests. These are enforced gates, not examples.

Quality gates are enforced locally and in GitHub Actions (`.github/workflows/ci.yml`):

| Gate | Command | Threshold |
|---|---|---|
| Manifest hygiene | `composer validate:strict`, `composer normalize:check`, `composer deps:analyse` | clean |
| Style and modernisation | `composer pint`, `composer rector` | clean |
| Static analysis | `composer stan` | PHPStan max + Larastan, `src/` and `tests/` |
| Architecture and docs | `composer test` | `GovernanceTest`: strict types, no debug calls, final classes, layering, contract docblocks, README PHP snippet syntax and imports |
| Line coverage | `composer test:coverage && composer coverage:check` | **95% minimum** |
| Mutation score | `composer infection` | **95% MSI minimum** |

The CI matrix covers PHP 8.2/Laravel 12 (`prefer-lowest`), PHP 8.3/Laravel 13 and PHP 8.4/Laravel 13 (`prefer-stable`). `composer ci` runs every gate locally.

## Documentation

- [DESIGN.md](DESIGN.md) — founding design document: scope, boundaries, architecture, public API, configuration, caching, testing, versioning, and acceptance criteria.
- [docs/api.md](docs/api.md) — full reference for the 16-method aggregate contract, focused services, facades, return types and error behaviour.
- [docs/caching.md](docs/caching.md) — opt-in timetable cache: canonical key, custom-calculator rule, row validation and failure behaviour.
- [docs/testing.md](docs/testing.md) — fake clock, facade mocking, direct-core parity, cache regressions and the `composer ci` gates.
- [CHANGELOG.md](CHANGELOG.md) — release history and the CI-verified "tested against" matrix.
- [examples/](examples/) — minimal controller, queued job and Blade display snippets.
- [al-falaq core documentation](https://github.com/al-falaq/al-falaq/tree/main/docs) — algorithms, applicability, provenance, and the framework-integration rules this package follows.

## License

MIT. See [LICENSE](LICENSE).

## Credits

Built on [al-falaq](https://github.com/al-falaq/al-falaq) — the offline, zero-dependency PHP 8.2+ Islamic astronomy library. This package is an independent adapter and is not part of the core library.
