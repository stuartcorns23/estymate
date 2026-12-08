<?php

namespace App\Support\Stripe;

use Laravel\Cashier\Console\WebhookCommand;

/**
 * The two webhook endpoints Estymate needs in each Stripe mode (sandbox and live).
 */
class StripeWebhooks
{
    /**
     * Events from businesses' connected accounts, handled by StripeWebhookController.
     */
    public const CONNECT_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'account.updated',
        'account.application.deauthorized',
    ];

    /**
     * Events about Estymate's own subscriptions, handled by Cashier.
     *
     * @return list<string>
     */
    public static function subscriptionEvents(): array
    {
        return config('cashier.webhook.events') ?: WebhookCommand::DEFAULT_EVENTS;
    }

    /**
     * A webhook's public address, from APP_URL (console commands have no request to take it from).
     */
    public static function url(string $route, ?string $base = null): string
    {
        return rtrim($base ?: (string) config('app.url'), '/').route($route, absolute: false);
    }

    /**
     * 'live', 'test', or null when the key isn't a Stripe key.
     */
    public static function mode(?string $key): ?string
    {
        return match (true) {
            (bool) preg_match('/^(pk|sk|rk)_live_/', (string) $key) => 'live',
            (bool) preg_match('/^(pk|sk|rk)_test_/', (string) $key) => 'test',
            default => null,
        };
    }
}
