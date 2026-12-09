<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\Laravel\Caching\DefaultTimetableMarker;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Clock\LaravelClock;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\CalendarRegistry;
use AlFalaq\Laravel\Services\CivilDateResolver;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

final class AlFalaqServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq');

        // Laravel skips mergeConfigFrom() once configuration is cached. Published
        // config is then in the cache; restore the package defaults when it is not,
        // so "publish only to change defaults" also holds in cached deployments.
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            /** @var Repository $config */
            $config = $this->app->make(Repository::class);
            /** @var array<string, mixed> $defaults */
            $defaults = require __DIR__.'/../config/alfalaq.php';
            $host = $config->get('alfalaq', []);

            $config->set('alfalaq', array_merge($defaults, is_array($host) ? $host : []));
        }

        $this->app->singleton(
            ConfigurationContract::class,
            fn (Container $app): ConfigurationContract => new AlFalaqConfiguration(
                $app->make(Repository::class),
            ),
        );
        $this->app->singleton(Clock::class, LaravelClock::class);
        $defaultMarker = new DefaultTimetableMarker;
        $this->app->singleton(CalculationParametersFactory::class);
        $this->app->singleton(CoordinatesFactory::class);
        $this->app->singleton(CalendarRegistry::class);
        $this->app->singleton(CivilDateResolver::class);
        $this->app->singleton(PrayerTimesService::class);
        $this->app->singleton(QiblaService::class);
        $this->app->singleton(MoonService::class);
        $this->app->singleton(HijriService::class);
        $this->app->singleton(
            TimetableCache::class,
            static function (Container $app) use ($defaultMarker): TimetableCache {
                $version = InstalledVersions::getPrettyVersion('al-falaq/laravel') ?? 'unknown';
                $reference = InstalledVersions::getReference('al-falaq/laravel');

                return new TimetableCache(
                    $app->make(CacheFactory::class),
                    $defaultMarker,
                    $app->make(LoggerInterface::class),
                    $reference === null ? $version : $version.'@'.$reference,
                );
            },
        );
        $this->app->singleton(AlFalaqService::class, AlFalaqManager::class);

        $this->app->singleton(
            NextPrayerResolver::class,
            fn (): NextPrayerResolver => NextPrayerResolver::default(),
        );
        $this->app->singleton(
            QiblaCalculator::class,
            fn (Container $app): QiblaCalculator => $app->make(ConfigurationContract::class)->qiblaModel() === 'wgs84'
                ? QiblaCalculator::wgs84()
                : QiblaCalculator::default(),
        );
        $this->app->singleton(
            CrescentCalculator::class,
            fn (): CrescentCalculator => CrescentCalculator::default(),
        );
        $this->app->singleton(
            GregorianToHijriConverter::class,
            fn (): GregorianToHijriConverter => GregorianToHijriConverter::default(),
        );

        // D08: parameter-derived calculators must never be singletons. This binding
        // is a config-derived convenience only; per-call calculations must use
        // ::defaultFor($params) with the caller's parameters.
        $this->app->bind(
            PrayerTimesCalculator::class,
            fn (Container $app): PrayerTimesCalculator => PrayerTimesCalculator::defaultFor(
                $app->make(CalculationParametersFactory::class)->from(),
            ),
        );
        // No injected calculator: core TimetableService::monthly() derives its
        // strategies from the per-call CalculationParameters (D08). Every instance
        // this binding creates is registered so the cache can recognise it (§15.4).
        $this->app->bind(
            TimetableService::class,
            static function (Container $app) use ($defaultMarker): TimetableService {
                $service = TimetableService::default();
                $defaultMarker->remember($service);

                return $service;
            },
        );
    }

    public function boot(): void
    {
        // Use the Foundation contract's path method rather than the global
        // config_path() helper, which is not part of the declared dependencies.
        $this->publishes([
            __DIR__.'/../config/alfalaq.php' => $this->app->configPath('alfalaq.php'),
        ], 'alfalaq-config');
    }
}
