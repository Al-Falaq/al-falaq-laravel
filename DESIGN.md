# al-falaq/laravel — Founding Design Document

| Field | Value |
|---|---|
| **Status** | Founding design — accepted for implementation planning. It authorizes code in **this repository only**; it changes nothing in `al-falaq/al-falaq`. |
| **Version** | 1.0 (design baseline) |
| **Date** | 2026-12-07 |
| **Package** | `al-falaq/laravel`, namespace `AlFalaq\Laravel\` |
| **Owner / maintainer** | **al-falaq core team** (recorded 2026-12-07). The core project's P1.7 Definition of Ready requires an explicit maintenance owner; an abandoned adapter is worse than a documented recipe. Core-team acceptance of this ownership is confirmed before v0.1.0 is tagged. |
| **Governing sources** | `docs/design/2026-12-04-p1-global-support-and-interoperability.md` (§2, §3, §8, §10, §11, §13–§15), `docs/artifacts/2026-11-11-project-improvement-report.md` (P1 workstream 12, P1.7), `docs/artifacts/2026-12-05-release-b-design-gate-adr.md`, `docs/integrations.md`, `docs/user/integration.md` in `al-falaq/al-falaq`. |
| **Audience** | Laravel developers who want al-falaq to feel native to their application; core maintainers reviewing this bridge for compatibility. |

---

## 1. Purpose

al-falaq is intentionally a zero-dependency, offline, stateless PHP library. Every service is constructed with plain `new` or a named factory, and every instant is passed in explicitly. That discipline is the reason it runs the same in plain PHP, Laravel, Symfony, and WordPress — but it also means every Laravel application rewrites the same small amount of glue:

- read a calculation method and mosque preferences from `config/`;
- turn them into an immutable `CalculationParameters`;
- decide which civil day "today" is in the *observer's* zone, not PHP's;
- convert Carbon to `DateTimeImmutable` / `CivilDate` before crossing into the domain;
- render UTC schedules in a display zone;
- key cached monthly timetables by *complete* inputs plus calculation versions;
- expose all of that through a container binding and a facade that can be mocked in tests.

This package supplies that glue once. It is a **bridge**, not a second library: it owns configuration, wiring, clock handling at the edge, and opt-in caching. Every numeric answer comes from al-falaq, and every public result is an al-falaq value object or outcome envelope.

### 1.1 Success criteria (user-facing)

A Laravel developer can:

1. `composer require al-falaq/laravel` and use it without manual provider registration.
2. Configure calculation defaults in one published config file.
3. Ask `AlFalaq::prayerTimes(...)` or inject a typed service and receive the **same** `PrayerSchedule` the core would return.
4. Work naturally with Carbon without ever passing Carbon into the domain.
5. Read provenance through explicit `WithMetadata` methods when auditing is needed.
6. Mock a facade in tests by swapping a partial of its final service: `PrayerTimes::swap(Mockery::mock(app(PrayerTimesService::class))->makePartial())`. `shouldReceive()` alone cannot double a final class.
7. Upgrade the core library and never receive a timetable computed by an older algorithm.

---

## 2. Scope and non-goals

### 2.1 In scope (v1.0)

- Auto-discovered service provider and publishable configuration.
- Typed configuration reader and immutable `CalculationParameters` factory.
- Explicit container bindings; singletons only for genuinely stateless core services.
- Laravel-native clock seam, read only at application edges.
- Services for prayer times, monthly timetables, next prayer, Sunnah markers, Qibla, crescent visibility, and Hijri conversion.
- One primary facade plus focused facades, all delegating to those services.
- Opt-in, version-aware caching of monthly timetables via Laravel's cache.
- Testbench-based test suite and CI matrix.

### 2.2 Out of scope (deliberately)

| Excluded | Where it belongs |
|---|---|
| Any astronomy, policy, or value object | `al-falaq/al-falaq` core |
| Changes to core signatures, results, warning codes, status meanings, schema `1.1`, or `toArray()` key order | Never — frozen by core Release A |
| `Astro/` imports, custom strategy implementations, ΔT providers | Core `@internal` engine; explicit core wiring only |
| CLI, ICS/CSV export, locale/translation packs, PSR-15 adapter, Symfony adapter | Their own packages in the `al-falaq` organization |
| Blade components, Livewire traits, Eloquent casts, Artisan commands | Possible **future** companion packages, not this bridge's v1.0 |
| Framework types or clock reads inside core `src/` | Forbidden by core design §2.1 and §3 |
| Inferring zone from coordinates, or choosing an authority silently | Forbidden by core design §5, §8, §15.5 |
| New warning codes or status meanings | Forbidden by core design §2.4 |

### 2.3 The one architectural promise

> **This package is a configuration and clock adapter. It never becomes a calculation layer.**

If a feature requires new astronomy, it goes to the core through its own ADR and release. If it requires Laravel ergonomics, it goes here. This split is the core's package-boundary decision (report decision 2, design §2.5) and is the condition under which this repository exists at all.

---

## 3. Alignment with the core project

The core project has already reserved a place for this package. The following table states how this design satisfies each existing statement, rather than redefining it.

| Core statement | Source | How this package satisfies it |
|---|---|---|
| Bridges contain "configuration and clock wiring only" | Design §3, table row `Bridges` | Provider, config reader, parameter/coordinate factories, clock seam, cache adapter. No calculation code. |
| Must not contain framework types in `src/`, nor a framework as a core dependency | Design §3; report P1.7 | `al-falaq/al-falaq` remains `require: php`-only. This package depends on it; never the reverse. |
| Bridges state supported framework versions | Design §10; report P1.7 | §4 of this document: Laravel 12 and 13, pinned ranges, CI matrix. |
| A smoke test or executable snippet is required | Design §10, §13 | Testbench smoke test asserting discovery, bindings, and facade delegation (§18). |
| A named maintenance owner is required | Design §10, §13 | Recorded as **al-falaq core team** in the header; core-team sign-off confirmed before v0.1.0 is tagged. |
| Adapters remain independently versioned | Design §3, §11 | Own SemVer, own changelog, own release tags; no core version impact. |
| Clock is never read inside the domain | Design §2.1; `docs/user/integration.md` | Clock binding is read only by `nextPrayer()` and "today" helpers, at the adapter edge. |
| No new warning code, status meaning, or legacy shape change | Design §2.4, §15.2 | Exceptions and envelopes are propagated verbatim; no wrapping that changes meaning. |
| Provenance is opt-in siblings, compact methods unchanged | `docs/integrations.md` | Explicit `*WithMetadata()` methods; compact methods remain the default. |
| `applicability` is built at core orchestration boundaries | Core applicability rule | Read from `metadata->toArray()['applicability']`; never recomputed here. |
| Userland does not import `Astro/` | Core `AGENTS.md`, design §2.9 | Static test forbids `Astro\` imports in this package. |
| Monthly timetable cache key includes the calculation version | `docs/user/integration.md`, Laravel section | §15: version-aware key includes `LibraryVersion::CURRENT` and `CalculationMethod::SOURCE_VERSION`. |
| A shared singleton is safe only with identical high-latitude and polar rules | `docs/user/integration.md` | `PrayerTimesCalculator` is created per parameters, never a global singleton (§9). |

### 3.1 Decision register

Decisions that future contributors must not silently reverse.

| ID | Decision | Rationale |
|---|---|---|
| D01 | All astronomy delegates to the core; no numeric constants or algorithms in this repo. | Package boundary; parity by construction. |
| D02 | Public return types are core value objects and envelopes. | One vocabulary across frameworks; no wrapper DTOs to drift. |
| D03 | Package namespace is `AlFalaq\Laravel\` (see §6). | Framework-per-package namespaces scale to `AlFalaq\Symfony\`, `AlFalaq\WordPress\`. |
| D04 | Laravel 12 and 13 supported; PHP floor 8.2. | Matches core's PHP floor; covers the two Laravel versions still in support. |
| D05 | Core constraint `^0.5.0 \|\| ^0.6.0`; v1.0 must not require P1.2 civil-time types. | v0.5.0 is the latest tag and contains all needed APIs; 0.6 additions are additive. |
| D06 | No clock read in provider registration, constructors, factories, or the core calculation. The adapter resolves "today" from the injected edge clock only when a caller omits the date argument. | Core's determinism rule; Octane-safe; keeps the compact core call pure. |
| D07 | Carbon is accepted at the edge and converted immediately to core types. | Developer ergonomics without leaking framework types into the domain. |
| D08 | `PrayerTimesCalculator` is resolved per `CalculationParameters`, never a singleton. | Core guide: a shared singleton changes strategies for per-request parameters. |
| D09 | Stateless core services may be container singletons. | They hold no request state; safe under Octane. |
| D10 | Monthly timetable caching is opt-in and version-keyed. | Deterministic output, no stale rows after an upgrade; no TTL required. |
| D11 | Provenance is exposed only through explicit `WithMetadata` methods. | Matches core's opt-in sibling rule; JSON shape stays frozen. |
| D12 | Core exceptions propagate unchanged; no catch-and-guess. | Core `docs/user/errors.md` discipline; saves integrators from silent policy changes. |
| D13 | Facades are thin front doors to injected services; mockable and IDE-documented. | Laravel convention; one implementation behind every alias. |
| D14 | Configuration contains only scalars/arrays; no closures, enum objects, or resources. | `config:cache` serializability. |
| D15 | First tagged release is `0.1.0`, matching the core register's optional-package baseline. | No core SemVer impact. |
| D16 | The §11.1 contract is staged across milestones: each method is declared in the milestone that produces its delegate, with a concrete signature; an introduced signature is frozen until an explicit amendment. | Milestones are additive and the package must be implementable at every gate; a pinned-core advance is the only reason to change an introduced signature (§11.6). |
| D17 | `prayerTimes()` is the only aggregate/facade name for a single-day schedule; there is no `prayers()` alias. | `prayers()` names the set of prayers, not their times, and is misleading here. Aliases are permitted only when a core or framework name makes them unavoidable, never as cosmetic alternatives. |

---

## 4. Compatibility matrix and dependency policy

### 4.1 Supported versions

| Laravel | PHP | Testbench | Status |
|---|---|---|---|
| 13.x (current major, released 2026-03-17; PHP 8.3–8.5) | 8.3, 8.4, 8.5 | `orchestra/testbench:^11.0` | Primary target |
| 12.x (PHP 8.2–8.5; security fixes until 2027-02-24) | 8.2, 8.3, 8.4 | `orchestra/testbench:^10.0` | Supported |
| 11.x and older | — | — | Not supported |

The package's own PHP floor is `^8.2` because that is the core library's floor and Laravel 12 accepts it. Composer resolution will naturally require PHP 8.3+ for Laravel 13 users.

### 4.2 Planned Composer constraints

```json
{
  "require": {
    "php": "^8.2",
    "composer-runtime-api": "^2.0",
    "al-falaq/al-falaq": "^0.5.0 || ^0.6.0",
    "illuminate/contracts": "^12.0 || ^13.0",
    "illuminate/support": "^12.0 || ^13.0",
    "psr/log": "^1.1 || ^2.0 || ^3.0"
  },
  "require-dev": {
    "laravel/framework": "^12.0 || ^13.0",
    "orchestra/testbench": "^10.0 || ^11.0",
    "phpunit/phpunit": "^11.5 || ^12.0 || ^13.0"
  },
  "extra": {
    "laravel": {
      "providers": ["AlFalaq\\Laravel\\AlFalaqServiceProvider"],
      "aliases": {
        "AlFalaq": "AlFalaq\\Laravel\\Facades\\AlFalaq",
        "PrayerTimes": "AlFalaq\\Laravel\\Facades\\PrayerTimes",
        "Qibla": "AlFalaq\\Laravel\\Facades\\Qibla",
        "Crescent": "AlFalaq\\Laravel\\Facades\\Crescent",
        "Hijri": "AlFalaq\\Laravel\\Facades\\Hijri"
      }
    }
  }
}
```

Final constraints are verified during implementation with `composer validate --strict` and a two-leg CI matrix. If a needed Illuminate helper turns out to live in `illuminate/foundation`, it is declared there explicitly — never smuggled in by relying on the host application. `composer-runtime-api` provides `Composer\InstalledVersions` for the timetable-cache package-version key component, and `psr/log` types the logger used when a cache store fails.

### 4.3 Core version discipline

- v1.0 of this package targets the **shipped** v0.5.0 API: `PrayerTimesCalculator`, `TimetableService`, `NextPrayerResolver`, `SunnahCalculator`, `QiblaCalculator`, `CrescentCalculator`, `GregorianToHijriConverter`, the three Hijri calendars, the metadata siblings, and `SharedKernel` value objects.
- Core P1.5's root facade `AlFalaq\AlFalaq\AlFalaq` and P1.2's `LocalDateContext` / `LocalWallTime` are **not** dependencies of v1.0. When they ship, this package may *opt into* them in a minor release; it must not require them before then.
- A core minor that changes an algorithm is handled by the cache key (§15) and a changelog note here; no wrapper API changes.
- A core major requires a major release of this package if any public return type changes; otherwise only the constraint widens.
- When the allowed core range advances (for example P1.2 civil-time types or the P1.5 root facade on 0.6.0), an §11 signature may change only through the §11.6 growth policy — never by silent drift.

---

## 5. Architecture overview

```
Laravel application
  │
  ├── Facades (AlFalaq, PrayerTimes, Qibla, Crescent, Hijri)
  │        │  getFacadeAccessor() → container key
  │        ▼
  ├── Service container
  │        ├── AlFalaqServiceProvider (register / boot)
  │        ├── AlFalaqConfiguration (typed, validated config reader)
  │        ├── Clock contract → LaravelClock (read at edge only)
  │        ├── CalculationParametersFactory → core CalculationParameters
  │        ├── CoordinatesFactory → core Coordinates
  │        ├── AlFalaqService (aggregate interface) → AlFalaqManager
  │        ├── PrayerTimesService / QiblaService / MoonService / HijriService
  │        ├── CalendarRegistry (calendar key → core HijriCalendar)
  │        └── TimetableCache (opt-in, version-aware)
  │
  ▼
al-falaq/al-falaq  (Prayer / Qibla / Moon / Hijri / SharedKernel services)
```

**Dependency direction is one-way.** Core never imports this package; this package imports only core public namespaces. No class in this package extends a core class, implements a core SPI, or reaches into `Astro/`.

### 5.1 Layering rules

| Layer | May depend on | May not depend on |
|---|---|---|
| `Facades\` | Illuminate `Facade`, container keys | Calculation logic, core internals |
| `Contracts\` | Core value objects if a signature needs them | Illuminate concrete classes, facades |
| `Services\` | Contracts, config reader, factories, core public services | Facades, HTTP layer, Eloquent |
| `Factories\` | Config reader, core value objects | Services, clock |
| `Caching\` | Illuminate cache contract, core version constants | Astronomy, clock |
| `Clock\` | Laravel time helpers at the edge | Domain types beyond `DateTimeImmutable` |
| `Provider` | Illuminate service provider, all of the above | Calculation logic |

Services are `final`, constructor-injected, and have no static state. The manager is a composition surface, not a god class: advanced operations (custom strategies, model configuration) stay on core services and are reachable by resolving them from the container.

---

## 6. Namespace decision (D03)

The core design reserves `AlFalaq\Bridge\*` as the namespace family for optional bridges (design §3 and §11), alongside `al-falaq/laravel` as the package name. This package uses **`AlFalaq\Laravel\`** instead, for three reasons:

1. **Package-owned namespaces are independently versioned.** The core register marks `AlFalaq\Bridge\*` as *reserved, external scope, no core SemVer impact*. No shipped core class lives there. Choosing the concrete namespace in the adapter does not alter core code, core API inventory, or core behavior.
2. **Symmetry across bridges.** `AlFalaq\Laravel\`, `AlFalaq\Symfony\`, `AlFalaq\WordPress\` give each adapter a stable root without a shared `Bridge` package that would couple their release cycles.
3. **Clarity for IDEs and auto-discovery.** Aliases and container keys read naturally: `AlFalaq\Laravel\Facades\AlFalaq`, `AlFalaq\Laravel\Services\PrayerTimesService`.

Compatibility safeguards:

- This package never declares a class under `AlFalaq\AlFalaq\*`; the core root namespace remains exclusively core-owned.
- It does not preempt `AlFalaq\Bridge\Laravel\*`. If core maintainers require the reserved namespace, this package can add `class_alias` shims in a **minor** release without moving its implementation or changing core.
- The alias `AlFalaq` at the global facade level is opt-out: publishing an empty alias list or removing it from `extra.laravel.aliases` is supported. Container-key injection (`AlFalaqService`) is the stable, alias-independent API.
- A follow-up note should be sent to core maintainers to register `AlFalaq\Laravel\*` alongside the reserved row in the core compatibility inventory. That is an additive documentation change in core, not a requirement for this package to function.

---

## 7. Bootstrap lifecycle

### 7.1 `register()`

The provider does **only** container work:

1. `mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq')`. Note Laravel merges only the **first level**, so nested blocks such as `cache` are replaced wholesale by a published config — documented, not hidden.
2. Bind `AlFalaqConfiguration` as a singleton over `Illuminate\Contracts\Config\Repository`, validating values lazily on first read.
3. Bind the `Clock` contract to `LaravelClock`.
4. Bind `CalculationParametersFactory` and `CoordinatesFactory` as singletons (stateless).
5. Bind stateless core services as singletons: `QiblaCalculator::default()`, `CrescentCalculator::default()`, `GregorianToHijriConverter::default()`, `NextPrayerResolver::default()`.
6. Bind `PrayerTimesCalculator` and core `TimetableService` as **transient** factories that derive their calculator from the requested parameters (D08). Never register `PrayerTimesCalculator::default()` as a singleton.
7. Bind this package's services and the `AlFalaqService` aggregate to `AlFalaqManager`.
8. Bind an `OffsetStore` only if the application supplies one under the package's contract key; otherwise Hijri conversion proceeds without corrections, exactly as core does.

No clock read, file read, network call, or calculation happens in `register()`.

### 7.2 `boot()`

1. `publishes([...config/alfalaq.php => config_path('alfalaq.php')], 'alfalaq-config')`.
2. Optional translation/view publishing is explicitly deferred to future packages, not silently added.
3. No route registration, no global middleware, no event listeners.

### 7.3 Auto-discovery

`extra.laravel.providers` and `extra.laravel.aliases` are declared as in §4.2. Manual registration remains supported for applications that disable discovery.

### 7.4 Long-lived workers (Octane / RoadRunner / queues)

- All singletons are stateless: config reader (immutable snapshot), factories, stateless core services, cache wrapper.
- Per-request parameters are created per call from config plus overrides; no calculator holds user state between requests.
- A fake clock can be bound per test or per request; the default clock is read at call time, never cached.
- Cached values live in Laravel's configured cache store, never in a process-local static array.

### 7.5 Configuration caching

The config file contains only scalars, arrays, and enum `->value` expressions (which evaluate to strings). No closures, objects, resources, or `env()` calls outside the config file. A CI test runs `config:cache` and resolves the provider in the cached state.

---

## 8. Configuration contract

### 8.1 Canonical file (proposed `config/alfalaq.php`)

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

### 8.2 Resolution rules

1. **Method preset first.** `CalculationMethod::from($config['method'])->defaultParameters()` produces the immutable base. `NONE` throws from core; the provider does not catch or substitute a default — the application must supply explicit parameters.
2. **Overrides second.** Only core withers are used (`withMadhab()`, `withElevationM()`, `withAdjustments()`, and the equivalent validated setters). The package never reconstructs policy by hand and never writes to a core object.
3. **Per-call overrides win.** Every service method accepts `CalculationParameters|array|null`; an array is merged on top of config through the same factory. A fully constructed `CalculationParameters` is used verbatim.
4. **Ramadan and adjustments stay core-validated.** `isRamadan` with a non-Umm-al-Qura method and out-of-range offsets produce the core exceptions unchanged (D12).
5. **Coordinates are optional in config.** If absent, location-bearing methods require them per call; no zone or authority is inferred from a location string.
6. **Timezone is display/date interpretation only.** It never feeds astronomy and never becomes a `Coordinates` value.
7. **Enums are resolved here, not stored.** Invalid scalar values produce a `ValidationException` at config read time with the key name in the message — the same exception type the core uses for invalid input.

### 8.3 Calendar key grammar

`'tabular'`, `'uqu'`, `'mabims:<CODE>'` where `<CODE>` is resolved case-insensitively through `MabimsCountry::fromString()` (`MY`, `ID`, `SG`, `BN`). Unknown keys throw; there is no silent fallback. The shipped `uqu` key keeps its core meaning and `generated_table` provenance — this package must never describe it as an official Saudi table.

---

## 9. Container bindings

| Binding key | Lifetime | Implementation | Note |
|---|---|---|---|
| `AlFalaq\Laravel\Contracts\AlFalaqService` | singleton | `AlFalaqManager` | Stable injection point |
| `AlFalaq\Laravel\Contracts\Clock` | singleton | `LaravelClock` | Fake in tests; read at call time |
| `AlFalaq\Laravel\Contracts\AlFalaqConfiguration` | singleton | `AlFalaqConfiguration` | Lazy typed reader |
| `AlFalaq\Laravel\Factories\CalculationParametersFactory` | singleton | same | Stateless |
| `AlFalaq\Laravel\Factories\CoordinatesFactory` | singleton | same | Stateless |
| `AlFalaq\Laravel\Services\CivilDateResolver` | singleton | same | Edge date normalisation; reads Clock only for the omitted date |
| `AlFalaq\Laravel\Services\PrayerTimesService` | singleton | same | Holds no calculator state |
| `AlFalaq\Laravel\Services\QiblaService` | singleton | same | Delegates to injected calculator |
| `AlFalaq\Laravel\Services\CalendarRegistry` | singleton | same | Stateless §8.3 calendar key registry |
| `AlFalaq\Laravel\Services\MoonService` | singleton | same | Delegates to injected calculator |
| `AlFalaq\Laravel\Services\HijriService` | singleton | same | Delegates to injected converter |
| `AlFalaq\Laravel\Caching\TimetableCache` | singleton | same | Reads Laravel cache contract |
| `AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator` | transient | `PrayerTimesCalculator::defaultFor($params)` | **Never singleton** (D08) |
| `AlFalaq\AlFalaq\Prayer\Services\TimetableService` | transient | derived from parameters | Same caveat |
| `AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver` | singleton | `::default()` | Stateless |
| `AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator` | singleton | `::default()` or `::wgs84()` per config | Stateless |
| `AlFalaq\AlFalaq\Moon\Services\CrescentCalculator` | singleton | `::default()` | Stateless |
| `AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter` | singleton | `::default()` | Stateless |

Applications may override any core binding with their own instance (test doubles included); all package services depend on the core's *contracts* where they exist, so an override is a first-class seam.

---

## 10. Clock boundary

```php
namespace AlFalaq\Laravel\Contracts;

interface Clock
{
    /** Explicit, zero-offset UTC instant at the application edge. */
    public function nowUtc(): \DateTimeImmutable;
}
```

- `LaravelClock` delegates to Laravel's time source and normalises to UTC (`now('UTC')->toImmutable()`), then asserts zero offset before passing it to core.
- The clock is consulted **only** by `nextPrayer()` (when `$now` is omitted) and the edge helpers that resolve "today" when a caller omits `$date` on `prayerTimes()`, `sunnah()`, or the crescent methods. With an explicit date or instant, Qibla, crescent geometry, Hijri conversion, and the compact core calculation never read it (D06).
- No clock read occurs in `register()`, in any constructor, or in a factory.
- Tests bind a fake `Clock`; production code never type-hints Carbon from the domain side.
- If the host application uses `psr/clock`, an optional adapter may be bound by the application; the package does not require `psr/clock` (core's documented integration rule).

---

## 11. Public API surface

All signatures below are the **proposed stable (1.0.0) API**. The first tag (0.1.0) implements the staged subset listed in §11.6. Return types are core types — no wrapper DTOs (D02).

### 11.1 The aggregate contract and manager

```php
namespace AlFalaq\Laravel\Contracts;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriCalculationOutcome;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\NextPrayer;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\SunnahTimes;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

interface AlFalaqService
{
    /** Omitting $date opts into edge-only "today" resolution in $zone (or the config timezone). */
    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule;

    /** @return list<PrayerSchedule> */
    public function timetable(
        int $year,
        int $month,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        ?string $cacheDiscriminator = null,
    ): array;

    /** Omitting $now reads the injected Clock at the edge. */
    public function nextPrayer(
        PrayerSchedule $today,
        PrayerSchedule $tomorrow,
        ?\DateTimeInterface $now = null,
    ): NextPrayer;

    public function sunnah(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): SunnahTimes;

    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult;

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

    public function calendar(string $key): HijriCalendar;

    /** @param array<string, mixed> $overrides */
    public function parameters(array $overrides = []): CalculationParameters;

    // Opt-in provenance siblings (D11):
    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome;

    /** @return list<PrayerCalculationOutcome> */
    public function timetableWithMetadata(
        int $year,
        int $month,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        ?string $cacheDiscriminator = null,
    ): array;

    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome;

    public function crescentGeometryWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometryOutcome;

    public function crescentEvaluationWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentEvaluationOutcome;

    public function hijriWithMetadata(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriCalculationOutcome;
}
```

This is the complete stable-API signature baseline: every parameter is named and typed, and there are no `...` placeholders or `prayers()` alias (D16, D17). The contract is **staged** — a method exists on `AlFalaqService` only from the milestone that produces its delegate (§11.6). `AlFalaq\Laravel\Services\AlFalaqManager` implements the currently declared subset by delegating to the focused services below, and grows with the contract. Advanced core operations remain accessible by resolving the core service from the container; the manager intentionally does not grow a method for every core capability.

### 11.2 Focused services

| Service | Responsibility | Core delegate |
|---|---|---|
| `Services\PrayerTimesService` | single-day schedule, display conversion, monthly timetable, next prayer, Sunnah markers | `PrayerTimesCalculator`, `TimetableService`, `NextPrayerResolver`, `SunnahCalculator` |
| `Services\QiblaService` | direction + distance, model selection | `QiblaCalculator::default()` / `::wgs84()` |
| `Services\CalendarRegistry` | §8.3 key → Hijri calendar strategy | `TabularCalendar`, `UmmAlQuraCalendar`, `MabimsCalendar` |
| `Services\MoonService` | sunset geometry and criterion verdicts | `CrescentCalculator` |
| `Services\HijriService` | instant → Hijri date, calendar resolution, optional `OffsetStore` | `GregorianToHijriConverter` |

### 11.3 Facades

| Facade class | Alias | Resolves |
|---|---|---|
| `AlFalaq\Laravel\Facades\AlFalaq` | `AlFalaq` | `AlFalaqService` → `AlFalaqManager` |
| `AlFalaq\Laravel\Facades\PrayerTimes` | `PrayerTimes` | `PrayerTimesService` |
| `AlFalaq\Laravel\Facades\Qibla` | `Qibla` | `QiblaService` |
| `AlFalaq\Laravel\Facades\Crescent` | `Crescent` | `MoonService` |
| `AlFalaq\Laravel\Facades\Hijri` | `Hijri` | `HijriService` |

Each facade implements `protected static function getFacadeAccessor(): string` returning the container key and carries `@method` docblocks for IDE completion. The concrete services are final (governance rule), so mocking uses a partial instance via `Facade::swap(Mockery::mock($instance)->makePartial())`; `shouldReceive()` alone cannot double a final class. `prayerTimes()` is the single name for the single-day operation — there is no `prayers()` alias (D17). Focused facades are aliases for discoverability — they contain no separate logic (D13).

### 11.4 Input normalisation rules

| Input | Rule |
|---|---|
| `Coordinates` | Used verbatim. |
| `[lat, lon]` | Converted with `Coordinates::fromDegrees()`; bools/strings rejected. |
| `CivilDate` | Used verbatim. |
| `DateTimeInterface` (Carbon included) | `CivilDate::fromDateTime($value)` reads the instant's own zone — **no `setTimezone()` before this call**. |
| `string` date or instant | Parsed with an explicit zone from config or the `$zone` argument; PHP's default timezone is never consulted. |
| `?DateTimeZone $zone` | Used to parse string inputs and resolve "today" at the edge; never passed into a core calculation. |
| `?string $model` (`qibla*`) | `spherical` (config default) or `wgs84`; selects the core calculator at the edge. |
| `?string $cacheDiscriminator` (compact `timetable()` only) | Joined to the cache key; without it, caching is bypassed when an application overrides the `TimetableService` binding (§15.4). `timetableWithMetadata()` accepts it for signature symmetry but never caches and ignores it. |
| `bool $sunset` (`hijri*`) | Maps to core `changeAtSunset: true`; explicit coordinates and parameters are required (§12). |
| `?OffsetStore $offsets` (`hijri*`) | Verbatim when supplied; otherwise an application-bound `OffsetStore` is used if present. Config never supplies one implicitly. |
| `CalculationParameters` | Used verbatim; no factory re-derivation. |
| `array` parameters | Applied by `CalculationParametersFactory` on top of the configured preset. |
| `string\|HijriCalendar` calendar | Resolved via §8.3; unknown keys throw. |

The single most important Laravel-specific trap (documented in the core guide) is deriving "today" from `date('Y-m-d')` or an app-default zone. This package always derives the civil date in the *observer's* zone, supplied explicitly.

### 11.5 Examples

```php
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;

// Facade, configured default method, configured location.
$schedule = AlFalaq::prayerTimes();

// Focused facade, explicit location and per-request parameters.
$schedule = PrayerTimes::prayerTimes(
    coordinates: [3.1390, 101.6869],
    date: '2025-03-01',
    parameters: ['method' => 'jakim', 'madhab' => 'hanafi'],
);

$fajr = $schedule->forZone(new DateTimeZone('Asia/Kuala_Lumpur'))
    ->timeFor(Prayer::FAJR);

// Monthly timetable (cached only when explicitly enabled).
$month = AlFalaq::timetable(2025, 3);

// Deterministic next prayer with a fakeable clock.
$next = AlFalaq::nextPrayer($today, $tomorrow);

// Qibla model chosen by config, overridable per call.
$qibla = AlFalaq::qibla(model: 'wgs84');

// Hijri: the instant's own zone decides the default frame.
$hijri = AlFalaq::hijri(now('Asia/Kuala_Lumpur'), calendar: 'mabims:MY');
```

### 11.6 API growth policy (D16)

The signatures in §11.1 are concrete from the milestone that introduces them; no `...` placeholders appear in the shipped interface, and there is no `prayers()` alias (D17). The contract grows additively:

| Milestone | Methods added to `AlFalaqService` |
|---|---|
| M1 | `prayerTimes()`, `prayerTimesWithMetadata()`, `qibla()`, `qiblaWithMetadata()`, `parameters()` |
| M2 | `timetable()`, `timetableWithMetadata()`, `nextPrayer()`, `sunnah()` (including the cache controls in the timetable signatures) |
| M3 | `calendar()`, `crescentGeometry()`, `crescentVerdicts()`, `hijri()` and their `*WithMetadata()` siblings |

M3 shipped before M2, and M2 has now landed. The contract therefore declares all 16 §11.1 methods: the five M1 methods, the four M2 methods (`timetable()`, `timetableWithMetadata()`, `nextPrayer()`, `sunnah()`) and the seven M3 methods. No §11.1 signature changed; M4 only adds release documentation and the v0.1.0 tag.

A signature may change only in these cases:

1. **Milestone addition** — a later milestone adds a declared method; existing signatures are untouched.
2. **Pinned core advances** — when the allowed core range widens (for example P1.2 civil-time types or the P1.5 root facade on 0.6.0), a signature may gain an optional parameter or a new sibling method to opt into the core API. Removing a parameter, narrowing a type, or changing a return type is a breaking release (§20).
3. **Correction** — an introduced signature may be corrected in a `0.x` minor only with a DESIGN + CHANGELOG entry in the same commit (§23) and a corresponding parity-test update. Silent drift is forbidden.

Facade `@method` docblocks, the parity suite and `docs/api.md` are updated in the same commit as any §11 change.

---

## 12. Delegation map

| Wrapper operation | Core call | Wrapper adds |
|---|---|---|
| `prayerTimes()` | `PrayerTimesCalculator::defaultFor($params)->calculate($coords, $civilDate, $params)` | config → params, input normalisation |
| `prayerTimesWithMetadata()` | `calculateWithMetadata(...)` | same; returns envelope unchanged |
| `timetable()` | `TimetableService` derived from params → `monthly(...)` | optional version-keyed cache |
| `nextPrayer()` | `NextPrayerResolver::default()->resolve($today, $tomorrow, $nowUtc)` | clock at edge, Carbon → UTC |
| `sunnah()` | `SunnahCalculator::fromCalculator(...)->calculate()` | config → params |
| `qibla()` | `QiblaCalculator::default()` / `::wgs84()` → `calculate()` | model selection |
| `crescentGeometry()` | `CrescentCalculator::default()->atSunset($coords, $date)` | input normalisation |
| `crescentVerdicts()` | `->evaluate($coords, $date)` | none beyond inputs |
| `hijri()` | `GregorianToHijriConverter::default()->convert($instant, $calendar, ...)` | calendar key resolution, optional `OffsetStore` |
| `hijri(..., sunset: true)` | `convert(..., changeAtSunset: true)` | **explicit coordinates and parameters required**; core's `ConfigurationException` propagates |
| `*/WithMetadata()` | corresponding core `WithMetadata` sibling | no recomputation, no new keys |

A parity test compares each wrapper result with the direct core call for the same inputs. If they differ, the wrapper is wrong.

---

## 13. Factories

### 13.1 `CalculationParametersFactory`

- `from(array $overrides = []): CalculationParameters` — config preset + validated overrides.
- `for(string|CalculationMethod $method, array $overrides = []): CalculationParameters`.
- Uses only core constructors/withers; every failure is a core `ValidationException` or `ConfigurationException`.
- Holds no mutable state; safe as a singleton.
- Its output is the canonical cache-key input via `->toArray()` (§15).

### 13.2 `CoordinatesFactory`

- `from(Coordinates|array|null $value, Coordinates|array|null $configDefault = null): ?Coordinates`.
- `requireCoordinates(Coordinates|array|null $value, Coordinates|array|null $configDefault = null): Coordinates` throws a `ValidationException` naming `alfalaq.coordinates` when neither source supplies a location.
- Accepts `[lat, lon]` and `Coordinates`; validates finite ranges; returns `null` only when the caller has configured no default and the operation does not require one.
- Never derives coordinates from a timezone, city name, IP, or HTTP request — the core forbids zone inference from coordinates and this adapter adds no inference in either direction.

---

## 14. Date, timezone, and display discipline

1. Astronomy is always UTC; core `PrayerSchedule` stays UTC.
2. `forZone()` is representation-only: `$schedule->forZone($zone)` returns a `DisplaySchedule` and never recomputes a prayer time.
3. The config `timezone` is a display/date-interpretation default, overridable per call. It is passed as a `DateTimeZone`, never as a string into the domain.
4. Carbon is converted at the edge: `CarbonImmutable` → `DateTimeImmutable` → core `CivilDate`. Carbon never reaches a core signature.
5. The Hijri converter's default frame reads the civil date in the instant's own zone; callers must not pre-normalise to UTC. `changeAtSunset: true` uses the UTC/maghrib frame and needs explicit coordinates and parameters. The wrapper mirrors this exactly and never chooses a frame on the caller's behalf.
6. DST gaps/folds and `DayRollover` policy remain core concerns. Until core's P1.2 types are required, this package exposes no parallel civil-time vocabulary; when they ship, adoption is an additive minor release.

---

## 15. Caching design

### 15.1 Scope

Only monthly timetables are cached. Single-day calculations are cheap, deterministic, and parameter-sensitive; caching them adds staleness risk for no benefit. Provenance outcomes are not cached in v1.0 because they are audit artifacts — callers who store them must own their own retention policy.

### 15.2 Defaults

Caching is **disabled** by default. Enabling it is an explicit opt-in via `config('alfalaq.cache.enabled')`. When enabled, the store and TTL come from config; a `null` TTL means "no expiry" because the key is version-complete.

### 15.3 Cache key

The key is built from a canonical, sorted representation of:

- coordinates (latitude, longitude as passed to core);
- year and month;
- the **complete** `CalculationParameters::toArray()` (method, madhab, high-latitude rule, polar rule, angles, Isha/Maghrib rules, offsets, elevation, Ramadan flag, both adjustment layers);
- `LibraryVersion::CURRENT` (`0.5.0` at design time);
- `CalculationMethod::SOURCE_VERSION` (`method-defaults-v2` at design time);
- the package's own version plus installed reference when available (so a wrapper-side change that affects input handling — including an update on a moving development branch — also invalidates);
- the caller-supplied `$cacheDiscriminator` for compact `timetable()` calls (always included when supplied; metadata timetables are never cached and ignore it).

Multi-dimensional arrays are recursively sorted by key before hashing; the final key is `prefix + sha256(canonical_json)`. A change to any input or to either calculation version produces a new key, so a seasonal-rule tweak or a corrected method can never serve a stale row.

### 15.4 Custom calculators

The core guide states that a cache key derived from parameters is valid only for calculators built with `defaultFor($params)`; `default()` and injected calculators can differ. This package always derives its own calculator from parameters. If an application overrides the `TimetableService` binding — by `bind()`, `instance()`, `extend()` or a contextual binding — it must supply a `cache_discriminator`; otherwise the cache is bypassed for that call. The discriminator is always included in compact timetable keys when supplied, and each custom calculator must use a distinct discriminator or they will share entries. The provider registers every instance its default binding creates in a WeakMap-backed marker and the cache checks the injected instance's identity against that registry, so every override form stays visible without inspecting private bindings. This is a documented contract, not a silent fallback.

### 15.5 Failure behaviour

Cache failures (store unavailable, serialization error, a write reporting failure, or a throwing logger) are logged best-effort through Laravel's logger and the calculation proceeds without caching. A cache entry is never treated as evidence of a valid calculation: malformed rows, wrong day counts, decreasing rows and — except under the `nearest_day` polar rule, whose duplicate and adjacent-month rows are legal core output — rows for another month are discarded and recomputed. The core exception always propagates if the underlying calculation fails.

---

## 16. Provenance and applicability

- Compact methods stay compact and unchanged. Metadata is opt-in through the six `*WithMetadata()` siblings in §11.1.
- The package returns the core outcome objects unchanged: `metadata->toArray()` keeps `schema_version` `1.1`, `sources`, `warnings`, `status`, `applicability`, and all key order.
- `applicability` is read from the envelope; the bridge never recomputes astronomy or status, never reads the clock to build it, and adds no warning code.
- For applications that need the P1.6 schema wrapper once it ships, this package may add an explicit `serialize()` helper in a minor release; it must not redefine payload keys.

---

## 17. Error handling

1. Core exceptions (`ValidationException`, `ConfigurationException`, `AstronomicalException`, Hijri range exceptions) propagate **unchanged** from facades and services.
2. The bridge adds its own `ValidationException` only for adapter-side input errors: an unknown calendar key, a malformed `[lat, lon]` pair, an invalid config enum value, or an invalid `string` date or instant (including relative expressions). A missing `cache_discriminator` is never an error; it bypasses caching (§15.4).
3. No catch-and-guess: undefined Maghrib, an out-of-range Hijri year, or `NONE` without explicit parameters is never replaced with a neighbouring day, a default authority, or a default method.
4. HTTP translation (`catch` → JSON 422) belongs in the application's exception handler or a documented controller example, not in the package.
5. Exception messages name the offending key or input so logs stay actionable, mirroring core conventions.

---

## 18. Testing strategy

### 18.1 Framework and matrix

| Job | Laravel | PHP | Testbench |
|---|---|---|---|
| `tests-l12-php82` | 12.x | 8.2 | `^10.0` |
| `tests-l13-php83` | 13.x | 8.3 | `^11.0` |
| `tests-l13-php84` | 13.x | 8.4 | `^11.0` |
| `static` | 13.x | 8.4 | — (Pint, PHPStan, `composer validate --strict`) |

A single `tests/` suite uses `Orchestra\Testbench\TestCase`; no framework-specific test doubles beyond Testbench.

### 18.2 Mandatory test groups

| Group | What it proves |
|---|---|
| `DiscoveryTest` | Provider and aliases registered through `extra.laravel`; all container keys resolve. |
| `ConfigurationTest` | Defaults merge from published config; overrides apply; invalid values throw; first-level merge behaviour documented and tested. |
| `ConfigCacheTest` | `config:cache` succeeds and the app boots with cached config. |
| `ParityTest` | Every wrapper method returns exactly what the direct core call returns for representative inputs (including metadata envelopes). |
| `FacadeTest` | Each facade resolves the expected binding and is mockable by swapping a partial instance of its final service. |
| `ClockTest` | Fake clock makes `nextPrayer()` deterministic; no clock read during registration/construction. |
| `TimezoneTest` | Carbon is converted without `setTimezone()`; display zone changes representation only; PHP default timezone is never consulted. |
| `CacheTest` | Key stability for identical inputs; key changes for each parameter field and for version constants; custom calculator without discriminator bypasses cache; store failure degrades gracefully. |
| `HijriTest` | Calendar key grammar; sunset frame requires explicit coordinates and parameters; core exception propagates. |
| `BoundaryTest` | No `Astro\` imports, no `AlFalaq\AlFalaq\` class declarations, no framework types passed into core signatures. |

### 18.3 Definition of done for each slice

- All tests green on the matrix.
- Pint (Laravel preset) and PHPStan at max level clean.
- `composer validate --strict` clean, including lock hash.
- A parity test exists for every new public method.
- Documentation (README + DESIGN + changelog) updated in the same commit.
- No core repository file is modified.

---

## 19. Code conventions

- `declare(strict_types=1)` in every PHP file.
- PSR-4 `AlFalaq\Laravel\` → `src/`; one class per file.
- `final` classes; constructor injection; no static mutable state.
- `Contracts/` holds interfaces only. Service contracts keep the `Interface` suffix only if required by Laravel's resolution style; otherwise short names are used consistently within this package. Core's suffix rule applies to **core**, not here.
- `ValueObjects\` (if any) are `final readonly` and contain no framework types beyond `DateTimeZone` where a caller zone is explicitly required.
- Docblocks summarize every class and public method; `@param` / `@return` where types are not self-evident; PHPStan validates them.
- Config is plain data. Closures in config are forbidden (Laravel cannot serialize them for `config:cache`).
- No `env()` outside config files; no network, no filesystem reads in domain-facing code.
- The word "facade" in this repository always means a Laravel facade; the core's future root class is referred to as "core facade" to avoid confusion.

---

## 20. Versioning and support policy

- First tag: **v0.1.0**, matching the core register's `0.1.0` baseline for optional packages.
- SemVer. During `0.x`, a minor may contain breaking changes, but each must be called out in the changelog; patch releases contain fixes only.
- `1.0.0` is declared when the API in §11 is frozen and the two-Laravel-version matrix has shipped.
- Supported Laravel versions: current and previous major only. Dropping a major is a minor (pre-1.0) or major (post-1.0) event with a deprecation cycle of at least one minor release.
- Core ranges widen additively. Removing support for a core minor is breaking.
- Config keys are additive: new keys get defaults in the package config; published copies keep working through `mergeConfigFrom` semantics.
- Every release carries a changelog entry and a "tested against" matrix in the release notes.
- Bug reports should include the reproducibility bundle: Laravel version, PHP version, package version, core version, method, coordinates, date, and full `CalculationParameters::toArray()` plus metadata outcome when applicable — the same record the core asks for.

---

## 21. Documentation plan

| Artifact | Purpose | Status |
|---|---|---|
| `README.md` | Installation, quick start, boundaries | Written |
| `DESIGN.md` | This document; founding contract | Written |
| `CHANGELOG.md` | Release history | Written (v0.1.0 entry) |
| `config/alfalaq.php` | Documented defaults | Written (M0) |
| `docs/api.md` | Full method reference with core return types | Written (M4) |
| `docs/caching.md` | Key contract, custom calculator rule, invalidation | Written (M4) |
| `docs/testing.md` | Fake clock, facade mocking, parity tests | Written (M4) |
| `examples/` | Controller, job, and Blade display snippets | Delivered in M4 — satisfies the pre-v0.2.0 target |

Detailed algorithm and provenance documentation stays in the core repository; this package links to it rather than copying it.

---

## 22. Delivery roadmap

| Milestone | Contents | Exit gate |
|---|---|---|
| **M0 — Foundation** | Provider, config, config reader, factories, clock seam, service container bindings, discovery smoke test | Discovery + config-cache + boundary tests green |
| **M1 — Prayer & Qibla** | `PrayerTimesService`, `QiblaService`, `AlFalaqManager`, `AlFalaq` / `PrayerTimes` / `Qibla` facades, parity tests | Parity + facade mocking green |
| **M2 — Time & caching** | Next prayer, Sunnah, monthly timetable, version-aware cache, `TimetableCache` tests | Clock + cache invalidation tests green — **shipped** on `feat/m2-time-caching` |
| **M3 — Moon & Hijri** | `MoonService`, `HijriService`, calendar registry, remaining facades, metadata siblings | Full parity suite + core exception propagation tests green — **shipped** on `feat/m3-moon-hijri` |
| **M4 — Release** | API docs, examples, changelog, CI matrix, maintainer sign-off (al-falaq core team), v0.1.0 tag | `composer validate --strict`, Pint, PHPStan, full matrix — **release prepared as v0.1.0; sign-off confirmed 2026-12-12, tag follows green `main`** |

Milestones are additive; none changes a core file. M3 was implemented ahead of M2, but M2 is now shipped, so the staged contract contains all 16 §11.1 methods (§11.6). M4 is complete: docs, examples and changelog are delivered and the al-falaq core team explicitly signed off v0.1.0 on 2026-12-12; tagging follows a green `main` run per `docs/release-checklist.md`.

---

## 23. Risks, open questions, and governance

| Risk / question | Position |
|---|---|
| Core reserves `AlFalaq\Bridge\*` | Addressed in §6: package-owned namespace, no core change, optional alias shims; notify core maintainers for an additive inventory note. |
| Core P1.5 root facade not yet shipped | Do not depend on it. This bridge has its own aggregate; a future minor may delegate to the core facade without changing public signatures. |
| Core P1.2 civil-time types arrive on 0.6.0 | Do not require them in v1.0. When stable, adopt additively; no parallel `DayRollover` vocabulary here. |
| Laravel 13 raises PHP to 8.3 while core stays 8.2-compatible | Package PHP floor stays 8.2 for Laravel 12 users; Composer resolves 8.3+ for Laravel 13. |
| Facade alias `AlFalaq` collision | Global aliases are opt-out; `AlFalaqService` injection is the stable API. |
| Long-lived workers leaking per-request parameters | No calculator singleton; parameters created per call (§7.4). |
| Maintenance owner | Named as **al-falaq core team** in the header; core-team sign-off before v0.1.0 per core P1.7 Definition of Ready. |
| PSR-20 clock | Optional application-provided adapter; never a package requirement. |
| Silent staleness through cache | Version-complete key and opt-in default; custom calculators require a discriminator. |

Governance: decisions in §3.1 are recorded here and amended only by a document change in the same commit as the code. Public API changes require a changelog entry and follow the growth policy in §11.6. Core-facing proposals (namespace registration, future facade delegation) are raised as issues or PRs in `al-falaq/al-falaq` documentation only — never as changes to core behaviour.

---

## 24. Acceptance criteria

1. No file in `al-falaq/al-falaq` is modified by this project.
2. No class in this package is declared under `AlFalaq\AlFalaq\*` or imports `Astro\`.
3. Every wrapper numeric result equals the documented direct core call for the same inputs (parity suite).
4. `composer require al-falaq/laravel` registers provider and facades without manual steps.
5. `php artisan vendor:publish --tag=alfalaq-config` and `php artisan config:cache` both work.
6. Carbon can be used at the edge; no Carbon instance reaches a core signature.
7. `nextPrayer()` is deterministic under a fake clock; no clock read occurs during boot or construction.
8. Monthly timetable caching is opt-in, version-keyed, and bypassed safely for unkeyed custom calculators.
9. Core exceptions, warning codes, statuses, and `toArray()` shapes are unchanged.
10. Laravel 12 and 13 matrix, Pint, PHPStan max, and `composer validate --strict` are green.
11. The named maintenance owner (**al-falaq core team**) is confirmed and the supported-version statement (§4) is published before v0.1.0.
12. This document and `README.md` agree with the shipped code at every release.

Release confirmation for v0.1.0: the named maintenance owner (**al-falaq core team**, §23) explicitly approved the release on 2026-12-12 in response to a direct sign-off request; the confirmation is recorded in `docs/release-checklist.md`. Tagging follows a green `main` run. The §4 supported-version statement is published in `README.md` and in §4 above. `CHANGELOG.md` carries the CI-verified "tested against" matrix.

---

## Appendix A — Core API inventory used by v1.0

| Purpose | FQCN | Method(s) used |
|---|---|---|
| Single-day prayer schedule | `AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator` | `defaultFor()`, `calculate()`, `calculateWithMetadata()` |
| Monthly timetable | `AlFalaq\AlFalaq\Prayer\Services\TimetableService` | `monthly()`, `monthlyWithMetadata()` |
| Next prayer | `AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver` | `resolve()` |
| Sunnah markers | `AlFalaq\AlFalaq\Prayer\Services\SunnahCalculator` | `fromCalculator()`, `calculate()` |
| Qibla | `AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator` | `default()`, `wgs84()`, `calculate()`, `calculateWithMetadata()` |
| Crescent | `AlFalaq\AlFalaq\Moon\Services\CrescentCalculator` | `default()`, `atSunset()`, `evaluate()`, `atSunsetWithMetadata()`, `evaluateWithMetadata()`, `evaluateGeometryWithMetadata()` |
| Hijri conversion | `AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter` | `convert()`, `convertWithMetadata()` |
| Calendars | `TabularCalendar`, `UmmAlQuraCalendar`, `MabimsCalendar` in `AlFalaq\AlFalaq\Hijri\Strategies` | constructors; `MabimsCountry::fromString()` |
| Parameters | `AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters` | `create()`, withers, `toArray()`; `CalculationMethod::from()->defaultParameters()` |
| Adjustments | `AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments` | `empty()`, `with()`, `combinedWith()` |
| Date/location | `AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate`, `Coordinates` | `fromYmd()`, `fromDateTime()`, `fromDegrees()` |
| Version pin | `AlFalaq\AlFalaq\SharedKernel\ValueObjects\LibraryVersion::CURRENT` | cache key |
| Method pin | `AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod::SOURCE_VERSION` | cache key |
| Display | `AlFalaq\AlFalaq\Prayer\ValueObjects\DisplaySchedule` | via `PrayerSchedule::forZone()` |

No other core namespace is imported. See `docs/integrations.md` in the core repository for executable baseline recipes.

## Appendix B — Planned repository layout

```
al-falaq-laravel/
├── README.md                      # written
├── DESIGN.md                      # written
├── CHANGELOG.md                   # first release
├── composer.json                  # M0
├── config/alfalaq.php             # M0
├── src/
│   ├── AlFalaqServiceProvider.php
│   ├── Contracts/
│   │   ├── AlFalaqService.php
│   │   ├── AlFalaqConfiguration.php
│   │   └── Clock.php
│   ├── Clock/LaravelClock.php
│   ├── Factories/
│   │   ├── CalculationParametersFactory.php
│   │   └── CoordinatesFactory.php
│   ├── Caching/TimetableCache.php
│   ├── Services/
│   │   ├── AlFalaqManager.php
│   │   ├── PrayerTimesService.php
│   │   ├── QiblaService.php
│   │   ├── MoonService.php
│   │   └── HijriService.php
│   └── Facades/
│       ├── AlFalaq.php
│       ├── PrayerTimes.php
│       ├── Qibla.php
│       ├── Crescent.php
│       └── Hijri.php
├── tests/                         # groups from §18.2
└── examples/                      # M4
```

Only `README.md` and `DESIGN.md` exist at the time of writing; this layout is a plan, not a scaffold.

## Appendix C — Two end-to-end flows

### C1 — Per-request prayer times in a controller

1. Request arrives with a mosque's zone and coordinates.
2. `PrayerTimesService::prayerTimes($coords, now($zone))` converts Carbon → `CivilDate` in `$zone`.
3. `CalculationParametersFactory` builds parameters from config plus any per-mosque overrides.
4. `PrayerTimesCalculator::defaultFor($params)->calculate(...)` returns a UTC `PrayerSchedule`.
5. `->forZone($zone)->toArray()` renders ten ISO-8601 strings for JSON.
6. No clock read occurs inside the core; no Carbon reaches it; no cache is touched.

### C2 — Cached monthly timetable after a core upgrade

1. `AlFalaq::timetable(2025, 3)` builds canonical inputs.
2. `TimetableCache` hashes inputs + `LibraryVersion::CURRENT` + `CalculationMethod::SOURCE_VERSION` + package version.
3. A hit returns the stored `list<PrayerSchedule>`.
4. A miss calls the core `TimetableService::monthly()`, stores the result, and returns it.
5. A core release that changes the algorithm bumps `LibraryVersion::CURRENT`; the key changes and the new implementation runs. No stale row is possible.
