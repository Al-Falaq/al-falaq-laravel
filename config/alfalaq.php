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
