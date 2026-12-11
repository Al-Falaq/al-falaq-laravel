<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Hijri\Strategies\TabularCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\UmmAlQuraCalendar;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ConfigurationException;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Tests\Doubles\FixedOffsetStore;
use AlFalaq\Laravel\Tests\Doubles\RecordingCarbonImmutable;
use AlFalaq\Laravel\Tests\Doubles\RecordingDateTime;
use PHPUnit\Framework\Attributes\DataProvider;

final class HijriServiceTest extends TestCase
{
    public function test_compact_and_metadata_results_match_direct_core_calls(): void
    {
        $this->app['config']->set('alfalaq.calendar', 'tabular');

        $service = $this->app->make(HijriService::class);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $configured = new TabularCalendar;
        $explicit = new UmmAlQuraCalendar;
        $converter = GregorianToHijriConverter::default();

        self::assertSame(
            $converter->convert($instant, $configured)->toArray(),
            $service->hijri($instant)->toArray(),
        );
        self::assertSame(
            $converter->convert($instant, $explicit)->toArray(),
            $service->hijri($instant, 'uqu')->toArray(),
        );
        self::assertSame(
            $converter->convertWithMetadata($instant, $configured)->toArray(),
            $service->hijriWithMetadata($instant)->toArray(),
        );
    }

    public function test_calendar_keys_and_prebuilt_calendars_are_accepted(): void
    {
        $service = $this->app->make(HijriService::class);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            GregorianToHijriConverter::default()->convert($instant, new TabularCalendar)->toArray(),
            $service->hijri($instant, 'tabular')->toArray(),
        );
        self::assertSame(
            GregorianToHijriConverter::default()->convert($instant, new TabularCalendar)->toArray(),
            $service->hijri($instant, new TabularCalendar)->toArray(),
        );
    }

    public function test_unknown_calendar_key_throws_a_validation_exception(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.calendar');

        $this->app->make(HijriService::class)->hijri(
            new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC')),
            'mabims:XX',
        );
    }

    public function test_mutable_and_immutable_instants_with_the_same_zone_agree(): void
    {
        $immutable = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));
        $mutable = new \DateTime('2025-03-01 12:00:00', new \DateTimeZone('UTC'));
        $service = $this->app->make(HijriService::class);

        self::assertSame($service->hijri($immutable)->toArray(), $service->hijri($mutable)->toArray());
        self::assertSame(
            GregorianToHijriConverter::default()->convert($immutable, new UmmAlQuraCalendar)->toArray(),
            $service->hijri($mutable)->toArray(),
        );
    }

    public function test_datetime_interface_keeps_the_instants_own_zone(): void
    {
        // 2025-03-01 23:30 UTC is 2025-03-02 07:30 in the configured KL zone.
        // The converter's default frame must read the instant's own UTC date.
        $instant = new \DateTimeImmutable('2025-03-01 23:30:00', new \DateTimeZone('UTC'));
        $outcome = $this->app->make(HijriService::class)->hijriWithMetadata($instant);
        $wire = $outcome->toArray();

        self::assertSame('UTC', data_get($wire, 'metadata.input.zone'));
        self::assertSame('2025-03-01', data_get($wire, 'metadata.effective.gregorian_date'));
        self::assertSame(
            GregorianToHijriConverter::default()->convertWithMetadata($instant, new UmmAlQuraCalendar)->toArray(),
            $wire,
        );
    }

    public function test_string_instant_is_parsed_in_the_explicit_zone(): void
    {
        $service = $this->app->make(HijriService::class);
        $configured = $service->hijriWithMetadata('2025-03-01 00:30:00')->toArray();
        $overridden = $service->hijriWithMetadata(
            '2025-03-01 00:30:00',
            zone: new \DateTimeZone('UTC'),
        )->toArray();

        self::assertSame('Asia/Kuala_Lumpur', data_get($configured, 'metadata.input.zone'));
        self::assertSame('UTC', data_get($overridden, 'metadata.input.zone'));
        self::assertSame('2025-02-28T16:30:00+00:00', data_get($configured, 'metadata.input.instant'));
        self::assertSame('2025-03-01T00:30:00+00:00', data_get($overridden, 'metadata.input.instant'));
    }

    public function test_surrounding_whitespace_is_trimmed_before_parsing(): void
    {
        $service = $this->app->make(HijriService::class);

        self::assertSame(
            $service->hijri('2025-03-01 12:00:00')->toArray(),
            $service->hijri(' 2025-03-01 12:00:00 ')->toArray(),
        );
    }

    public function test_datetime_immutable_is_passed_to_core_verbatim(): void
    {
        $plain = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));
        $expected = $this->app->make(HijriService::class)->hijri($plain, 'uqu');
        $instant = new RecordingDateTime('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        $actual = $this->app->make(HijriService::class)->hijri($instant, 'uqu');

        self::assertSame($expected->toArray(), $actual->toArray());
        // CivilDate::fromDateTime() asks the instant for three fields; a copy
        // passed to core would leave the original's override untouched.
        self::assertGreaterThanOrEqual(3, $instant->formatCalls, 'Core must receive the original instant, not a copy.');
    }

    public function test_carbon_immutable_is_normalised_before_reaching_core(): void
    {
        $native = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $carbon = new RecordingCarbonImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $service = $this->app->make(HijriService::class);

        self::assertSame($service->hijri($native)->toArray(), $service->hijri($carbon)->toArray());
        self::assertSame(0, $carbon->formatCalls, 'CarbonImmutable must not reach the core converter.');
    }

    public function test_valid_late_time_is_accepted(): void
    {
        $service = $this->app->make(HijriService::class);

        self::assertSame(
            $service->hijri(new \DateTimeImmutable('2025-03-01 23:59:59', new \DateTimeZone('UTC')))->toArray(),
            $service->hijri('2025-03-01 23:59:59', zone: new \DateTimeZone('UTC'))->toArray(),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidStringInstants(): array
    {
        return [
            'now' => ['now'],
            'tomorrow' => ['tomorrow'],
            'relative with anchor' => ['2025-03-01 +1 day'],
            'prefixed absolute date' => ['x2025-03-01'],
            'suffixed absolute date' => ['2025-03-01x'],
            'impossible day' => ['2025-02-30'],
            'impossible month' => ['2025-13-01'],
            'zero year' => ['0000-02-28'],
            'midnight overflow' => ['2025-03-01 24:00:00'],
            'hour out of range' => ['2025-03-01 25:00:00'],
        ];
    }

    #[DataProvider('invalidStringInstants')]
    public function test_invalid_instant_strings_are_rejected(string $instant): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.instant');

        $this->app->make(HijriService::class)->hijri($instant);
    }

    public function test_sunset_frame_matches_a_direct_core_call(): void
    {
        $service = $this->app->make(HijriService::class);
        $instant = new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        self::assertSame(
            GregorianToHijriConverter::default()
                ->convert($instant, new UmmAlQuraCalendar, $coordinates, $parameters, true)
                ->toArray(),
            $service->hijri($instant, 'uqu', $coordinates, ['method' => 'jakim'], true)->toArray(),
        );
    }

    public function test_sunset_frame_requires_explicit_coordinates(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->app->make(HijriService::class)->hijri(
            new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('UTC')),
            'uqu',
            null,
            ['method' => 'jakim'],
            true,
        );
    }

    public function test_sunset_frame_requires_explicit_parameters(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->app->make(HijriService::class)->hijri(
            new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('UTC')),
            'uqu',
            [3.1390, 101.6869],
            null,
            true,
        );
    }

    public function test_offset_store_is_passed_verbatim(): void
    {
        $service = $this->app->make(HijriService::class);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));
        $offsets = new FixedOffsetStore(2);

        self::assertSame(
            GregorianToHijriConverter::default()->convertWithMetadata($instant, new UmmAlQuraCalendar, null, null, false, $offsets)->toArray(),
            $service->hijriWithMetadata($instant, 'uqu', null, null, false, $offsets)->toArray(),
        );
        self::assertSame(
            2,
            data_get($service->hijriWithMetadata($instant, 'uqu', null, null, false, $offsets)->toArray(), 'metadata.offsets.days'),
        );
    }

    public function test_container_bound_offset_store_is_used_when_caller_omits_it(): void
    {
        $store = new FixedOffsetStore(2);
        $this->app->instance(OffsetStore::class, $store);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            GregorianToHijriConverter::default()->convertWithMetadata($instant, new UmmAlQuraCalendar, null, null, false, $store)->toArray(),
            $this->app->make(HijriService::class)->hijriWithMetadata($instant)->toArray(),
        );
    }

    public function test_explicit_offset_store_takes_precedence_over_the_container_binding(): void
    {
        $this->app->instance(OffsetStore::class, new FixedOffsetStore(2));
        $explicit = new FixedOffsetStore(-1);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            GregorianToHijriConverter::default()->convertWithMetadata($instant, new UmmAlQuraCalendar, null, null, false, $explicit)->toArray(),
            $this->app->make(HijriService::class)->hijriWithMetadata($instant, 'uqu', null, null, false, $explicit)->toArray(),
        );
        self::assertSame(
            -1,
            data_get($this->app->make(HijriService::class)->hijriWithMetadata($instant, 'uqu', null, null, false, $explicit)->toArray(), 'metadata.offsets.days'),
        );
    }

    public function test_compact_hijri_prefers_explicit_offsets_over_the_container_binding(): void
    {
        $this->app->instance(OffsetStore::class, new FixedOffsetStore(2));
        $explicit = new FixedOffsetStore(-1);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            GregorianToHijriConverter::default()->convert($instant, new UmmAlQuraCalendar, null, null, false, $explicit)->toArray(),
            $this->app->make(HijriService::class)->hijri($instant, 'uqu', null, null, false, $explicit)->toArray(),
        );
    }
}
