<?php

namespace App\Providers;

use App\Services\Pluggy\FakePluggyClient;
use App\Services\Pluggy\PluggyClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Resolved lazily, so PLUGGY_FAKE is read when the client is needed.
        $this->app->bind(PluggyClient::class, function (): PluggyClient {
            if (! config('services.pluggy.fake')) {
                return new PluggyClient;
            }

            $this->guardFakeOutsideProduction();

            return new FakePluggyClient;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('services.pluggy.fake')) {
            $this->guardFakeOutsideProduction();
        }

        $this->configureDefaults();
    }

    private function guardFakeOutsideProduction(): void
    {
        if ($this->app->isProduction()) {
            throw new RuntimeException('PLUGGY_FAKE must never be on in production.');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->environment('production', 'demo'),
        );

        Password::defaults(fn (): ?Password => app()->environment('production', 'demo')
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
