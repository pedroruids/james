<?php

namespace App\Providers;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use App\Osm\OsmPoiSource;
use App\Routing\BRouter;
use App\Terrain\CopernicusDem;
use App\Terrain\ElevationProvider;
use App\Terrain\NullElevationProvider;
use App\Weather\OfficialWarnings;
use App\Weather\OpenMeteo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ElevationProvider::class, fn () => config('services.dem.enabled')
            ? new CopernicusDem((string) config('services.dem.url'), Storage::disk('local'))
            : new NullElevationProvider);

        $this->app->bind(OsmPoiSource::class, fn () => new OsmPoiSource(
            config('services.osm.overpass_urls'),
            (string) config('services.osm.api_url'),
            $this->app->runningUnitTests() ? 0 : 1000,
        ));

        $this->app->singleton(BRouter::class, fn () => new BRouter(
            config('services.brouter.url') ?: null,
            (int) config('services.brouter.timeout', 20),
        ));

        $this->app->bind(OpenMeteo::class, fn () => new OpenMeteo(
            (string) config('services.open_meteo.forecast_url'),
            (string) config('services.open_meteo.archive_url'),
            config('services.open_meteo.key') ?: null,
            (int) config('services.open_meteo.daily_limit'),
        ));

        $this->app->bind(OfficialWarnings::class, fn () => new OfficialWarnings(
            (string) config('services.weather_warnings.ipma_url'),
            (string) config('services.weather_warnings.aemet_url'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Nomes curtos e estáveis nas colunas *_type (avaliações e carimbos).
        Relation::morphMap([
            'poi' => Poi::class,
            'itinerary' => Itinerary::class,
            'entry' => ItineraryEntry::class,
            'comment' => ItineraryEntryComment::class,
            'track' => Track::class,
        ]);

        // Moderação dos POIs da comunidade.
        Gate::define('moderate', fn (User $user) => $user->is_admin);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
