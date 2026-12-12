# Caching

Only compact monthly timetables are cached. Single-day calculations are cheap and parameter-sensitive; provenance envelopes are audit artifacts and are **never cached**. This document describes the shipped v0.1.0 behaviour; the design rationale is in [DESIGN.md](../DESIGN.md) §15. For the testing gates around it, see [docs/testing.md](testing.md).

## Opt-in configuration

Caching is **disabled by default**. Enable it explicitly in the published config:

```php
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;

return [
    'cache' => [
        'enabled' => true,                 // default: false
        'store' => null,                   // null = application default cache store
        'ttl' => null,                     // null = forever (the key is version-complete)
        'prefix' => 'alfalaq:',
        // 'method' => CalculationMethod::JAKIM->value, // unrelated but shown for context
    ],
];
```

- `enabled` must be a boolean; `store` a string or `null`; `prefix` a string; `ttl` an integer `>= 1` or `null`. A non-positive TTL is rejected as invalid `alfalaq.cache` config.
- `ttl: null` uses `forever()`: a configured TTL is not required for invalidation because the key includes every calculation version.
- All values are scalars, so `php artisan config:cache` remains safe.
- Call `timetable()` with a `cacheDiscriminator:` when you replace the default `TimetableService` binding (see below).

## The canonical cache key

`TimetableCache::key()` builds `prefix + sha256(canonical_json)` from a recursively key-sorted array containing:

| Input | Why it is in the key |
|---|---|
| Coordinates (`latitude`, `longitude` as passed to core via `toArray()`) | Different observers get different schedules. |
| `year` and `month` | The requested civil month. |
| Complete `CalculationParameters::toArray()` | Method, madhab, high-latitude/polar rules, angles, Isha/Maghrib rules, offsets, elevation, Ramadan flag and both adjustment layers. |
| `LibraryVersion::CURRENT` | A core release that changes an algorithm must invalidate old rows. |
| `CalculationMethod::SOURCE_VERSION` | A corrected method-defaults dataset must invalidate old rows. |
| Package version **plus installed reference** from Composer `InstalledVersions` | A wrapper-side input-handling change — including an update on a moving development branch — must invalidate old rows. |
| Caller-supplied `$cacheDiscriminator` (when non-null) | Separates custom calculators and distinct call sites. |
| Configured `prefix` | Namespace isolation inside a shared cache store. |

Arrays are sorted recursively by key before hashing, so parameter array order does not affect the key. **Every non-null discriminator is base64-encoded** before serialisation so arbitrary bytes remain lossless and UTF-8-safe for JSON (an invalid-UTF-8 discriminator is one covered case, not the only one). If canonical serialisation still fails, `safeKey()` logs the failure best-effort and the service calculates without caching.

A change to any input or to either calculation version produces a new key — a seasonal-rule tweak or a corrected method can never serve a stale row.

## Custom `TimetableService` overrides

A parameter-derived key is only valid for calculators built with `defaultFor($params)`. The package derives its own calculator that way, but an application may replace the `TimetableService` binding by any of:

- `$app->bind(TimetableService::class, …)`
- `$app->instance(TimetableService::class, …)`
- `$app->extend(TimetableService::class, …)`
- a contextual binding

The provider registers every instance created by its own calculator-free binding in a WeakMap-backed marker. `TimetableCache::usesDefaultCalculator($candidate)` checks the injected instance's **identity** against that registry, so all four override forms stay visible without inspecting private container state.

**Contract:** if the binding is overridden and no discriminator is supplied, caching is **bypassed** for that call — the core calculator is called directly, with no silent fallback. Supply a `cacheDiscriminator:` to opt back in, and give **each distinct custom calculator its own discriminator** or they will share cache entries:

```php
use AlFalaq\Laravel\Facades\PrayerTimes;

$month = PrayerTimes::timetable(
    2025,
    3,
    coordinates: [3.1390, 101.6869],
    cacheDiscriminator: 'my-mosque-v1',
);
```

The discriminator affects only compact `timetable()` calls. `timetableWithMetadata()` accepts it for signature symmetry but never caches and ignores it. A missing discriminator is never an error (DESIGN §15.4, §17).

## Cached row validation

A store hit is evidence of nothing until it is validated. `TimetableCache::remember()` discards and recomputes a value when:

- it is not a non-empty **list** whose every element is a core `PrayerSchedule`;
- the row count is not exactly the number of days in the requested month;
- Fajr timestamps are decreasing (or, outside the polar relaxation, not strictly increasing);
- a row's UTC Dhuhr date falls outside the expected civil day ±1 day. The tolerance is deliberate: at far-eastern longitudes a row's UTC Dhuhr can legitimately fall on the previous day, and at far-western longitudes on the next. A whole shifted sequence still fails because each row is checked against its own expected civil day.

Under `PolarCircleRule::NEAREST_DAY`, which can legally produce duplicate dates and adjacent-month rows, both relaxations apply: equal adjacent Fajr timestamps are accepted and the per-row UTC Dhuhr check is skipped. The exact count check still applies. These rules are covered by polar and shifted-month regression tests; do not weaken them.

## Failure behaviour

Cache failures are logged best-effort and calculation proceeds — a cache entry is never treated as proof of a valid result:

- a store `get()` or `put()`/`forever()` exception is logged and the freshly calculated rows are returned;
- a write that reports `false` is logged as a failed write;
- a throwing `Psr\Log\LoggerInterface` implementation is guarded so logging cannot replace the computed result;
- a canonical-key serialisation failure is logged and the call calculates without caching.

Core exceptions are **never** caught: if the underlying calculation fails, the core `ValidationException`/`ConfigurationException`/`AstronomicalException` propagates unchanged through the facade. Metadata envelopes are never written to, or read from, the cache.

## Invalidation checklist

A new key (and therefore a fresh calculation) is produced when any of these changes:

1. Coordinates, year or month.
2. Any `CalculationParameters::toArray()` field.
3. `LibraryVersion::CURRENT` or `CalculationMethod::SOURCE_VERSION`.
4. Package version or installed source reference.
5. Configured prefix, or the supplied discriminator.
6. A configured TTL expiring, when a TTL was set.

No manual cache flush is required after a core or wrapper upgrade.
