<?php

namespace App\Console\Commands;

use App\Billing\Plan;
use App\Models\Business;
use App\Support\Stripe\StripeWebhooks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class CheckStripe extends Command
{
    protected $signature = 'stripe:check';

    protected $description = 'Check the Stripe keys, prices and webhooks in .env, for example before going live';

    private int $problems = 0;

    public function handle(): int
    {
        $key = config('services.stripe.key');
        $secret = config('services.stripe.secret');
        $mode = StripeWebhooks::mode($secret);

        $this->components->info('Keys');
        if (! $mode || ! StripeWebhooks::mode($key)) {
            $this->problem('STRIPE_KEY and STRIPE_SECRET must both be set to Stripe API keys.');

            return self::FAILURE;
        }
        if (StripeWebhooks::mode($key) !== $mode) {
            $this->problem('STRIPE_KEY and STRIPE_SECRET are from different modes (one sandbox, one live).');

            return self::FAILURE;
        }
        $this->ok($mode === 'live' ? 'Live keys.' : 'Sandbox (test) keys.');
        // Resolved after checking the keys, since the client can't be made without a secret.
        $stripe = app(StripeClient::class);
        if ($mode === 'live' && ! str_starts_with((string) config('app.url'), 'https://')) {
            $this->problem('APP_URL should be your https:// address, so Stripe can reach the webhooks and send customers back.');
        }

        $this->components->info('Prices');
        foreach (Plan::all() as $plan) {
            if ($plan->price === 0) {
                continue;
            }
            foreach (['month' => [$plan->stripePrice, $plan->price], 'year' => [$plan->stripeYearlyPrice, $plan->yearlyPrice]] as $interval => [$priceId, $amount]) {
                $this->checkPrice($stripe, "{$plan->name} ({$interval}ly)", $priceId, $amount, $interval);
            }
        }

        $this->components->info('Webhooks');
        $this->checkWebhooks($stripe);

        $this->components->info('Saved Stripe ids');
        $this->checkSavedIds($stripe, $mode);

        $this->newLine();
        if ($this->problems > 0) {
            $this->components->error("{$this->problems} thing(s) to fix.");

            return self::FAILURE;
        }
        $this->components->info('Stripe is set up.');

        return self::SUCCESS;
    }

    private function checkPrice(StripeClient $stripe, string $label, ?string $priceId, int $amount, string $interval): void
    {
        if (! $priceId) {
            $this->problem("{$label}: no Stripe price id in .env.");

            return;
        }

        if (! str_starts_with($priceId, 'price_')) {
            $this->problem("{$label}: {$priceId} isn't a Stripe price id. Copy the id starting price_ from the product's price in the Stripe Dashboard.");

            return;
        }

        try {
            $price = $stripe->prices->retrieve($priceId);
        } catch (ApiErrorException $e) {
            $this->problem("{$label}: {$priceId} not found in this mode ({$e->getMessage()}).");

            return;
        }

        $issues = array_filter([
            $price->active ? null : 'archived',
            $price->currency === strtolower((string) config('cashier.currency')) ? null : "currency is {$price->currency}",
            $price->unit_amount === $amount ? null : sprintf('amount is %.2f, Estymate shows %.2f', $price->unit_amount / 100, $amount / 100),
            $price->recurring?->interval === $interval ? null : 'not billed every '.$interval,
            config('plans.stripe_tax') && in_array($price->tax_behavior, [null, 'unspecified'], true) ? 'tax behaviour not set (needed for STRIPE_TAX)' : null,
        ]);

        $issues ? $this->problem("{$label}: {$priceId} ".implode(', ', $issues).'.') : $this->ok("{$label}: {$priceId}");
    }

    private function checkWebhooks(StripeClient $stripe): void
    {
        $endpoints = collect($stripe->webhookEndpoints->all(['limit' => 100])->data);

        foreach ([
            'Subscriptions' => [StripeWebhooks::url('cashier.webhook'), StripeWebhooks::subscriptionEvents(), config('cashier.webhook.secret'), 'STRIPE_WEBHOOK_SECRET'],
            'Connected accounts' => [StripeWebhooks::url('stripe.webhook'), StripeWebhooks::CONNECT_EVENTS, config('services.stripe.connect_webhook_secret'), 'STRIPE_CONNECT_WEBHOOK_SECRET'],
        ] as $label => [$url, $events, $secret, $secretName]) {
            if (! $secret) {
                $this->problem("{$label}: {$secretName} is empty.");
            }

            $endpoint = $endpoints->first(fn ($endpoint) => $endpoint->url === $url && $endpoint->status === 'enabled');
            if (! $endpoint) {
                $this->problem("{$label}: no enabled endpoint for {$url}. Run php artisan stripe:webhooks to create it.");

                continue;
            }

            $missing = in_array('*', $endpoint->enabled_events, true) ? [] : array_diff($events, $endpoint->enabled_events);
            $missing ? $this->problem("{$label}: {$url} is missing ".implode(', ', $missing).'.') : $this->ok("{$label}: {$url}");
        }
    }

    /**
     * Ids saved while testing in the sandbox don't exist in live mode, and the other way round.
     */
    private function checkSavedIds(StripeClient $stripe, string $mode): void
    {
        $customer = Business::whereNotNull('stripe_id')->value('stripe_id');
        $account = Business::whereNotNull('stripe_account_id')->value('stripe_account_id');

        if (! $customer && ! $account && ! DB::table('subscriptions')->exists()) {
            $this->ok('None saved yet.');

            return;
        }

        $mismatched = false;
        try {
            $customer && $stripe->customers->retrieve($customer);
            $account && $stripe->v2->core->accounts->retrieve($account);
        } catch (ApiErrorException) {
            $mismatched = true;
        }

        $mismatched
            ? $this->problem("Saved customer or account ids don't exist with these {$mode} keys. If they're from the sandbox, run php artisan stripe:forget-sandbox.")
            : $this->ok('Saved ids match these keys.');
    }

    private function ok(string $message): void
    {
        $this->line("  <fg=green>✓</> {$message}");
    }

    private function problem(string $message): void
    {
        $this->problems++;
        $this->line("  <fg=red>✗</> {$message}");
    }
}
