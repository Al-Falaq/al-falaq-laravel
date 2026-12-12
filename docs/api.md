# API reference

This is the complete reference for `al-falaq/laravel` v0.1.0. The stable API is the `AlFalaq\Laravel\Contracts\AlFalaqService` aggregate (16 staged methods) plus five focused services and five facades. Every result is the original [al-falaq](https://github.com/al-falaq/al-falaq) value object or envelope — this package adds no wrapper DTOs (DESIGN §2.3, §11, §16).

Signatures below are copied verbatim from the shipped contract and from DESIGN §11.1 (names, parameter order, union types, defaults and return types). Where the contract declares `@param`/`@return` docblocks, those are reproduced as written. The contract, facade `@method` docblocks, the parity suite and this document must agree; a change to any one of them is an §11.6 correction with a DESIGN + CHANGELOG entry and a parity-test update in the same commit.

- Founding design and decisions: [DESIGN.md](../DESIGN.md) — especially §§11 (surface), 15 (caching), 16 (provenance), 17 (errors).
- Core algorithms, applicability and provenance: [al-falaq docs](https://github.com/al-falaq/al-falaq/tree/main/docs).
- Caching contract: [docs/caching.md](caching.md). Testing: [docs/testing.md](testing.md).

```php
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;

$schedule = AlFalaq::prayerTimes();
$month = PrayerTimes::timetable(2025, 3, coordinates: [3.1390, 101.6869]);
$hijri = AlFalaq::hijri(now('Asia/Kuala_Lumpur'), calendar: 'mabims:MY');
```

## Reading the signatures

- Every parameter is named and typed. There are no `...` placeholders and no `prayers()` alias (D16/D17).
- `Coordinates|array|null` accepts a core `Coordinates` verbatim, a `[latitude, longitude]` pair (bools and strings are rejected), or `null` to use the configured coordinates when the operation allows it.
- `\DateTimeInterface|string|CivilDate|null $date` accepts a core `CivilDate` verbatim, a `DateTimeInterface` (Carbon included — read in the instant's own zone, **no `setTimezone()` before `CivilDate::fromDateTime()`**), an absolute `YYYY-MM-DD` string, or `null` to read "today" from the injected edge clock. Date strings are parsed in **UTC** (`CivilDateResolver` deliberately does not consult the configured zone); `$zone` is applied only when resolving "today" from the clock.
- Instant strings for `hijri*()` are parsed with `$zone ?? config('alfalaq.timezone')`, never PHP's default timezone. Relative expressions (`next Friday`) are rejected as adapter-side `ValidationException`.
- `CalculationParameters|array|null` accepts a core object verbatim or an overrides array applied by `CalculationParametersFactory` on top of the configured preset.
- `?\DateTimeZone $zone` is used only at the edge (parse instant strings, resolve "today"). It is never passed into a core calculation.
- Omitting a date/instant is the **only** way these operations read the clock. No clock read occurs during provider registration, construction, or inside a core calculation (DESIGN §10).

## 1. Prayer times

### `prayerTimes()`

```text
public function prayerTimes(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    CalculationParameters|array|null $parameters = null,
    ?\DateTimeZone $zone = null,
): PrayerSchedule;
```

Returns a UTC `PrayerSchedule`. Per-call parameters always derive a fresh `PrayerTimesCalculator::defaultFor($parameters)`; the container's config-derived calculator is a convenience, never a shared singleton. Use `PrayerSchedule::forZone($zone)` to render times for display — the zone affects representation only, never the calculation.

`prayerTimesWithMetadata()` is the opt-in provenance sibling; it returns the unchanged core `PrayerCalculationOutcome` envelope (`metadata->toArray()` keeps `schema_version` `1.1`, key order, sources, warnings, status and applicability).

```text
public function prayerTimesWithMetadata(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    CalculationParameters|array|null $parameters = null,
    ?\DateTimeZone $zone = null,
): PrayerCalculationOutcome;
```

**Errors:** core `ValidationException`/`ConfigurationException`/`AstronomicalException` propagate unchanged. The adapter adds its own `ValidationException` only for a malformed `[lat, lon]`, an invalid date string, or an invalid config enum value. No result is substituted for an undefined prayer (DESIGN §17).

## 2. Qibla and parameters

### `qibla()`

```text
public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult;
```

Returns the core `QiblaResult` (`direction` in degrees from true north, plus distance). `$model` is `spherical` (config default) or `wgs84`; an omitted model resolves the configured core `QiblaCalculator` binding so an application can override it, while an explicit model is self-contained and never reads config.

```text
public function qiblaWithMetadata(
    Coordinates|array|null $coordinates = null,
    ?string $model = null,
): QiblaCalculationOutcome;
```

### `parameters()`

```text
/** @param array<string, mixed> $overrides */
public function parameters(array $overrides = []): CalculationParameters;
```

Builds core `CalculationParameters` from the configured preset plus overrides; returns the core object unchanged.

**Errors:** an unknown `$model` throws the adapter's `ValidationException` naming the offending value; core exceptions propagate unchanged.

## 3. Moon sighting

### `crescentGeometry()` and `crescentVerdicts()`

```text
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
```

`crescentGeometry()` returns sunset sun/moon geometry; `crescentVerdicts()` returns the four criterion verdicts keyed by criterion name. Omitting `$date` reads the edge clock in `$zone ?? config timezone`.

```text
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
```

The metadata siblings return the core envelopes unchanged; compact methods stay compact.

**Errors:** core exceptions (including undefined Maghrib) propagate unchanged — no neighbouring day or default authority is substituted.

## 4. Hijri conversion

### `hijri()`

```text
public function hijri(
    \DateTimeInterface|string $instant,
    string|HijriCalendar|null $calendar = null,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    bool $sunset = false,
    ?OffsetStore $offsets = null,
    ?\DateTimeZone $zone = null,
): HijriDate;
```

Converts one instant into a core `HijriDate`. Calendar keys are `tabular`, `uqu` or `mabims:<CODE>` (`MY`, `ID`, `SG`, `BN`); a core `HijriCalendar` object is accepted verbatim. A native `DateTimeImmutable` is used as-is, other `DateTimeInterface` values (Carbon included) are normalised with `createFromInterface()` preserving their own zone, and absolute instant strings are parsed with `$zone ?? config timezone`.

With `$sunset: true`, coordinates and parameters must be supplied explicitly — the package never borrows config defaults for an explicit sunset frame; the core `ConfigurationException` propagates otherwise. `?OffsetStore $offsets` is passed verbatim when supplied, otherwise an application-bound `OffsetStore` is used if present; config never supplies one implicitly.

```text
public function calendar(string $key): HijriCalendar;

public function hijriWithMetadata(
    \DateTimeInterface|string $instant,
    string|HijriCalendar|null $calendar = null,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    bool $sunset = false,
    ?OffsetStore $offsets = null,
    ?\DateTimeZone $zone = null,
): HijriCalculationOutcome;
```

`calendar()` resolves a key through the §8.3 registry. `hijriWithMetadata()` returns the unchanged core `HijriCalculationOutcome`.

**Errors:** unknown calendar keys and invalid instant strings throw the adapter's `ValidationException`; core Hijri range exceptions propagate unchanged.

## 5. Time and caching

### `timetable()`

```text
/** @return list<PrayerSchedule> */
public function timetable(
    int $year,
    int $month,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    ?string $cacheDiscriminator = null,
): array;
```

Returns one calendar month as a list of core `PrayerSchedule` objects. Caching is **opt-in** via `config('alfalaq.cache.enabled')` and disabled by default; see [docs/caching.md](caching.md) for the version-complete key, row validation and custom-calculator rule. `$cacheDiscriminator` joins the compact timetable key; if the application replaces the default `TimetableService` binding, caching is bypassed unless a discriminator is supplied. A missing discriminator is never an error.

```text
/** @return list<PrayerCalculationOutcome> */
public function timetableWithMetadata(
    int $year,
    int $month,
    Coordinates|array|null $coordinates = null,
    CalculationParameters|array|null $parameters = null,
    ?string $cacheDiscriminator = null,
): array;
```

Returns one entry per day as core `PrayerCalculationOutcome` envelopes. Metadata timetables are **never cached**; `$cacheDiscriminator` is accepted for signature symmetry and ignored.

### `nextPrayer()`

```text
public function nextPrayer(
    PrayerSchedule $today,
    PrayerSchedule $tomorrow,
    ?\DateTimeInterface $now = null,
): NextPrayer;
```

Returns the upcoming prayer across today and tomorrow as a core `NextPrayer`. With an explicit `$now`, zero clock reads occur and the instant is converted to zero-offset UTC via `DateTimeImmutable::createFromInterface()`; when omitted, exactly one edge-clock read occurs. Pass an explicit instant for deterministic tests.

### `sunnah()`

```text
public function sunnah(
    Coordinates|array|null $coordinates = null,
    \DateTimeInterface|string|CivilDate|null $date = null,
    CalculationParameters|array|null $parameters = null,
    ?\DateTimeZone $zone = null,
): SunnahTimes;
```

Returns core `SunnahTimes` with `middleOfNight`, `firstThird`, `lastThird`, `fajr` and `maghrib`. In core v0.5.0 this value object has **no `toArray()`**; read its public readonly properties. Omitting `$date` reads the edge clock once; pass a date for deterministic results.

**Errors:** invalid month values throw the core `ValidationException`; cache failures are logged best-effort and never replace a calculation or swallow a core exception.

## Focused services and facades

| Focused service | Facade / alias | Core delegate | Responsibility |
|---|---|---|---|
| `Services\PrayerTimesService` | `PrayerTimes`, `AlFalaq` | `PrayerTimesCalculator`, `TimetableService`, `NextPrayerResolver`, `SunnahCalculator` | Single-day schedules, monthly timetables, next prayer, Sunnah markers |
| `Services\QiblaService` | `Qibla`, `AlFalaq` | `QiblaCalculator` (`default()` / `wgs84()`) | Qibla direction and distance |
| `Services\CalendarRegistry` | **No dedicated facade or alias** — reached via `AlFalaq::calendar()` and container injection | `TabularCalendar`, `UmmAlQuraCalendar`, `MabimsCalendar` | §8.3 key → Hijri calendar strategy |
| `Services\MoonService` | `Crescent`, `AlFalaq` | `CrescentCalculator` | Sunset geometry and criterion verdicts |
| `Services\HijriService` | `Hijri`, `AlFalaq` | `GregorianToHijriConverter` | Instant → Hijri date, optional `OffsetStore` |

The five global aliases are `AlFalaq`, `PrayerTimes`, `Qibla`, `Crescent` and `Hijri`, registered through `extra.laravel.aliases`. There is no sixth alias; `AlFalaqService` injection is the stable API and global aliases are opt-out.

Focused facades are discoverability aliases with no separate logic. Concrete services are `final`, so mocking uses a partial instance (DESIGN §11.3):

```php
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Mockery;

PrayerTimes::swap(Mockery::mock(app(PrayerTimesService::class))->makePartial());
```

See [docs/testing.md](testing.md) for the full testing workflow.

## Provenance at a glance

| Compact method | Opt-in sibling | Envelope type |
|---|---|---|
| `prayerTimes()` | `prayerTimesWithMetadata()` | `PrayerCalculationOutcome` |
| `timetable()` | `timetableWithMetadata()` | `list<PrayerCalculationOutcome>` |
| `qibla()` | `qiblaWithMetadata()` | `QiblaCalculationOutcome` |
| `crescentGeometry()` | `crescentGeometryWithMetadata()` | `CrescentGeometryOutcome` |
| `crescentVerdicts()` | `crescentEvaluationWithMetadata()` | `CrescentEvaluationOutcome` |
| `hijri()` | `hijriWithMetadata()` | `HijriCalculationOutcome` |

Envelopes are returned unchanged, are never cached, and retain the core `metadata->toArray()` shape and `schema_version` `1.1`. `nextPrayer()`, `sunnah()`, `parameters()` and `calendar()` have no provenance sibling.

## Errors

Core exceptions (`ValidationException`, `ConfigurationException`, `AstronomicalException`, Hijri range exceptions) propagate unchanged from facades and services. The bridge raises its own `ValidationException` only for adapter-side inputs: an unknown calendar key, a malformed `[lat, lon]` pair, an invalid config enum value, or an invalid string date/instant. There is no catch-and-guess behaviour, and a missing cache discriminator is never an error. HTTP translation (`catch` → JSON 422) belongs in the application, not the package (DESIGN §17).
