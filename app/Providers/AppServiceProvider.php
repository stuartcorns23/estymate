<?php

namespace App\Providers;

use App\Http\Responses\PasskeyLoginResponse;
use App\Models\Business;
use App\Services\Assistant\Assistant;
use App\Services\ExpenseReader\ClaudeExpenseReader;
use App\Services\ExpenseReader\ExpenseReader;
use App\Services\Stripe\StripeClientGateway;
use App\Services\Stripe\StripeGateway;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StripeClient::class, fn () => new StripeClient((string) config('services.stripe.secret')));

        $this->app->bind(StripeGateway::class, fn ($app) => new StripeClientGateway(
            $app->make(StripeClient::class),
            config('services.stripe.connect_webhook_secret'),
        ));

        $this->app->bind(ExpenseReader::class, fn () => new ClaudeExpenseReader(
            config('services.anthropic.key'),
            (string) config('services.anthropic.model'),
        ));

        $this->app->bind(Assistant::class, fn () => new Assistant(
            config('services.anthropic.key'),
            (string) (config('services.anthropic.assistant_model') ?: config('services.anthropic.model')),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Businesses, not users, subscribe to Estymate.
        Cashier::useCustomerModel(Business::class);

        // UK VAT on Estymate subscriptions, worked out by Stripe Tax.
        if (config('plans.stripe_tax')) {
            Cashier::calculateTaxes();
        }

        // Bound in boot so it replaces the passkeys package's default response.
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
    }
}
