<?php

namespace App\Providers;

use App\Http\Requests\Auth\LoginRequest;
use App\Services\Payments\StripeGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;
use RuntimeException;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Login: email o contraseña vacíos dan el mismo texto que los datos incorrectos, bajo el campo
        // de email. Va aquí y no en FortifyServiceProvider para no mezclarse con los marcadores de chisel.
        $this->app->bind(FortifyLoginRequest::class, LoginRequest::class);

        $this->app->singleton(StripeGateway::class, function (): StripeGateway {
            $secret = config('services.stripe.secret');

            if (! is_string($secret) || $secret === '') {
                throw new RuntimeException('Falta STRIPE_SECRET en .env (clave secreta de prueba de Stripe).');
            }

            return new StripeGateway(new StripeClient($secret));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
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
