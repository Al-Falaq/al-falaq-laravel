# Changelog

All notable changes to `al-falaq/laravel` are recorded here. The project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html): during `0.x`, a minor may contain breaking changes, and each is called out here (DESIGN §20).

## [0.1.0] - 2026-12-12

First release of the Laravel bridge for [al-falaq](https://github.com/al-falaq/al-falaq). The staged `AlFalaqService` contract ships all 16 §11.1 methods — five from M1, four from M2 and seven from M3 — through five facades and five focused services. **No core file was modified.** Signed off by the al-falaq core team on 2026-12-12; tagging follows a green `main` run.

### Added

- **M0 — Foundation:** auto-discovered service provider, publishable and cache-safe config, typed config reader, calculation-parameter and coordinate factories, edge clock seam, container bindings, and auto-discovery/architecture governance tests.
- **M1 — Prayer & Qibla:** `PrayerTimesService`, `QiblaService`, the aggregate `AlFalaqManager`, the `AlFalaq` / `PrayerTimes` / `Qibla` facades, direct-core parity, facade-mocking and boundary tests.
- **M2 — Time & caching:** monthly timetables, the opt-in version-aware `TimetableCache`, next-prayer resolution and Sunnah markers; revision tests for cache-key invalidation, custom-calculator bypass, cached-row validation, cache-failure degradation and fake-clock determinism.
- **M3 — Moon & Hijri:** the calendar registry, `MoonService`, `HijriService`, the `Crescent` / `Hijri` facades, all provenance siblings, calendar-key grammar, sunset-frame and core-exception propagation tests.
- **M4 — Release:** full API, caching and testing documentation, minimal controller/job/Blade examples, this changelog, a published supported-version statement, and a release checklist for maintainer sign-off.

### Behavioural contract

- All wrapper results are the original core value objects and envelopes; there are no wrapper DTOs. Provenance is opt-in through the six `*WithMetadata()` siblings and is never cached.
- Caching is disabled by default. When enabled, monthly timetables are keyed by the complete inputs plus `LibraryVersion::CURRENT`, `CalculationMethod::SOURCE_VERSION`, the package version and installed reference, and the caller's discriminator. An unkeyed custom `TimetableService` override bypasses caching.
- Core exceptions propagate unchanged; cache failures are logged best-effort and never replace a calculation. No clock read occurs during registration, construction or inside a core calculation.
- No `AlFalaq\AlFalaq\*` class, no `Astro\` import, no Carbon in a core signature, and no new facade or discovery alias.

### Tested against

This is the CI-verified matrix; the broader **supported** statement (including PHP 8.5) is in [README.md](README.md) and [DESIGN.md](DESIGN.md) §4.

| PHP | Laravel | Testbench | Preference |
|---|---|---|---|
| 8.2 | 12.x | 10.x | `prefer-lowest` |
| 8.3 | 13.x | 11.x | `prefer-stable` |
| 8.4 | 13.x | 11.x | `prefer-stable` |

Core constraint: `al-falaq/al-falaq` `^0.5.0 || ^0.6.0` (v0.5.0 pinned locally). Quality gates: Pint, PHPStan max + Larastan, Rector dry-run, PHPUnit, ≥95% line coverage and ≥95% MSI.

### Support

Supported versions are the current and previous Laravel majors only (DESIGN §§4, 20). Config keys are additive, core ranges widen additively, and removing support for a core minor is breaking. Bug reports should include Laravel, PHP, package and core versions, the method, coordinates, date and full `CalculationParameters::toArray()`.
