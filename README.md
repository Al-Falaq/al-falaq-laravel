# al-falaq-laravel

> **⚠️ Not production ready — work in progress.**
>
> This repository is still under active development. The implementation, API, and documentation are incomplete and may change without notice. If you have found this repo, please do not expect it to be usable yet, and do not rely on it in production.

A Laravel package that wraps the [al-falaq](https://github.com/al-falaq/al-falaq) Islamic astronomy library, providing typed configuration, factories, an edge clock, container bindings, and facades for the core services. M1 ships the prayer-times and Qibla front doors; higher-level helpers arrive in M2/M3.

It is a **thin adapter**: all astronomy is performed by al-falaq itself. This package only supplies Laravel-native configuration, dependency-injection bindings, clock handling at the application edge, and opt-in caching. No framework types, clock reads, or I/O are added to the core library.

## Implementation status

M0 (foundation) shipped: auto-discovered provider, publishable config, typed config reader, parameter/coordinate factories, edge clock seam, and all M0 container bindings. M1 ships single-day prayer times, Qibla, the aggregate `AlFalaqService` contract, and the `AlFalaq` / `PrayerTimes` / `Qibla` facades (see `DESIGN.md` §22). The `Crescent`/`Hijri` facades, monthly timetable and caching remain M2/M3. This package is not yet production-ready; do not depend on it until `v0.1.0` is tagged.

## Why this package exists

al-falaq is deliberately framework-agnostic: every service is built with `new` or a named factory, and the clock is always passed in explicitly. That is excellent for portability, but it leaves a Laravel developer to repeat the same wiring — parameters from config, a timezone for display, Carbon converted to a `DateTimeImmutable`, a cache key that includes calculation versions — in every project.

This package does that wiring once, idiomatically, and keeps the core's rules intact:

- **Configuration first** — one publishable `config/alfalaq.php` drives defaults.
- **Container-friendly** — typed services, singletons only where they are safe, per-call calculators where parameters vary.
- **Facades with a purpose** — `AlFalaq`, `PrayerTimes`, and `Qibla` are available now as thin front doors to the same services; `Crescent` and `Hijri` are planned for M3. They are not a parallel implementation. To mock one, swap a partial of its final service: `PrayerTimes::swap(Mockery::mock(app(PrayerTimesService::class))->makePartial())`.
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

## Installation

```bash
composer require al-falaq/laravel
```

The service provider is registered automatically through Laravel package discovery. The `AlFalaq`, `PrayerTimes`, and `Qibla` facade aliases are registered together with their classes; `Crescent`/`Hijri` arrive in M3. Publish the config only if you need to change defaults:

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

### The clock seam

"Today" is resolved at the application edge, never in the provider, a constructor, or a factory:

```php
use AlFalaq\Laravel\Contracts\Clock;

$nowUtc = app(Clock::class)->nowUtc();
```

Monthly timetables, caching, next-prayer helpers and the `Crescent`/`Hijri` facades arrive in M2/M3 (see `DESIGN.md` §22).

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

The package is tested with Orchestra Testbench against the supported Laravel versions. M0 tests cover config validation and caching, factory overrides and config wiring, container bindings (including transient parameter-derived calculators), the clock seam, auto-discovery, and architecture governance rules. M1 adds a parity suite asserting that every wrapper output is identical to a direct core call, facade-resolution and facade-mocking checks, and edge-date and per-call-parameter coverage. These are enforced gates, not examples.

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
- [al-falaq core documentation](https://github.com/al-falaq/al-falaq/tree/main/docs) — algorithms, applicability, provenance, and the framework-integration rules this package follows.

## License

MIT. See [LICENSE](LICENSE).

## Credits

Built on [al-falaq](https://github.com/al-falaq/al-falaq) — the offline, zero-dependency PHP 8.2+ Islamic astronomy library. This package is an independent adapter and is not part of the core library.
