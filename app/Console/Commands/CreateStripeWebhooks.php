<?php

namespace App\Console\Commands;

use App\Support\Stripe\StripeWebhooks;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;
use Stripe\StripeClient;

class CreateStripeWebhooks extends Command
{
    protected $signature = 'stripe:webhooks {--url= : The app\'s public address, if APP_URL isn\'t it}';

    protected $description = 'Create the subscription and Connect webhook endpoints in Stripe for the mode of STRIPE_SECRET';

    public function handle(): int
    {
        $mode = StripeWebhooks::mode(config('services.stripe.secret'));
        if (! $mode) {
            $this->components->error('Set STRIPE_SECRET first.');

            return self::FAILURE;
        }

        $stripe = app(StripeClient::class);
        $base = rtrim($this->option('url') ?: (string) config('app.url'), '/');
        if (! str_starts_with($base, 'https://')) {
            $this->components->error("Stripe needs an https:// address, but the app is at {$base}. Pass --url=https://your-domain");

            return self::FAILURE;
        }

        $existing = collect($stripe->webhookEndpoints->all(['limit' => 100])->data)->pluck('url');
        $this->components->info('Creating '.($mode === 'live' ? 'live' : 'sandbox').' webhook endpoints');

        foreach ([
            'STRIPE_WEBHOOK_SECRET' => [$base.route('cashier.webhook', absolute: false), StripeWebhooks::subscriptionEvents(), false],
            'STRIPE_CONNECT_WEBHOOK_SECRET' => [$base.route('stripe.webhook', absolute: false), StripeWebhooks::CONNECT_EVENTS, true],
        ] as $envKey => [$url, $events, $connect]) {
            if ($existing->contains($url)) {
                $this->line("  {$url} already exists. Its signing secret is on the webhook's page in the Stripe Dashboard.");

                continue;
            }

            $endpoint = $stripe->webhookEndpoints->create([
                'url' => $url,
                'enabled_events' => $events,
                'connect' => $connect,
                'api_version' => Cashier::STRIPE_VERSION,
                'description' => $connect ? 'Estymate: payments on connected accounts' : 'Estymate: subscriptions',
            ]);

            $this->line("  Created {$url}");
            $this->line("  {$envKey}={$endpoint->secret}");
        }

        $this->newLine();
        $this->line('Put the secrets in the server\'s .env, then run php artisan config:cache.');

        return self::SUCCESS;
    }
}
