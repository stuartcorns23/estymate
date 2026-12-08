<?php

namespace App\Providers;

use App\Http\Responses\PasskeyLoginResponse;
use App\Models\Business;
use App\Services\Assistant\Assistant;
use App\Services\ExpenseReader\ClaudeExpenseReader;
use App\Services\ExpenseReader\ExpenseReader;
use App\Services\Stripe\StripeClientGateway;
use App\Services\Stripe\StripeGateway;
use App\Support\SystemEmail;
use Illuminate\Auth\Notifications\ResetPassword;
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

        // The password reset email, in Estymate's branding rather than Laravel's default template.
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $expires = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            return SystemEmail::make(
                subject: 'Reset your '.config('app.name').' password',
                heading: 'Reset your password',
                lines: ['We received a request to reset the password for your '.config('app.name').' account. Choose a new password with the button below.'],
                buttonLabel: 'Reset password',
                url: route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]),
                after: ["This link expires in {$expires} minutes. If you didn't ask to reset your password, you can ignore this email and your password won't change."],
            );
        });

        // Bound in boot so it replaces the passkeys package's default response.
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
    }
}
