<?php

namespace App\Console\Commands;

use App\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ForgetStripeSandbox extends Command
{
    protected $signature = 'stripe:forget-sandbox {--force : Don\'t ask for confirmation}';

    protected $description = 'Remove Stripe customer, subscription and connected account ids saved while testing, before switching to live keys';

    public function handle(): int
    {
        $customers = Business::whereNotNull('stripe_id')->count();
        $subscriptions = DB::table('subscriptions')->count();
        $accounts = Business::whereNotNull('stripe_account_id')->count();

        if ($customers + $subscriptions + $accounts === 0) {
            $this->components->info('No Stripe ids saved. Nothing to do.');

            return self::SUCCESS;
        }

        $this->line("This removes {$customers} customer id(s), {$subscriptions} subscription(s) and {$accounts} connected account(s).");
        $this->line('Subscribed businesses go back to their trial or the Free plan, and businesses taking online payments have to connect Stripe again.');
        $this->line('Free plans given with business:comp and payments already recorded are kept.');

        if (! $this->option('force') && ! $this->confirm('Only do this when every saved id is from the sandbox. Continue?')) {
            return self::FAILURE;
        }

        DB::transaction(function () {
            DB::table('subscription_items')->delete();
            DB::table('subscriptions')->delete();
            Business::query()->where(fn ($query) => $query->whereNotNull('stripe_id')->orWhereNotNull('stripe_account_id'))->update([
                'stripe_id' => null,
                'pm_type' => null,
                'pm_last_four' => null,
                'stripe_account_id' => null,
                'stripe_charges_enabled' => false,
            ]);
        });

        $this->components->info('Sandbox Stripe ids removed.');

        return self::SUCCESS;
    }
}
