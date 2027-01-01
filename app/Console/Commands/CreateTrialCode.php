<?php

namespace App\Console\Commands;

use App\Billing\Plan;
use App\Models\TrialCode;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CreateTrialCode extends Command
{
    protected $signature = 'trial-code:create
        {code? : The code people type, for example LAUNCH60. Leave out to make a random one}
        {--days=30 : How many days the free trial lasts}
        {--plan= : The plan they trial (defaults to the normal trial plan)}
        {--uses= : How many businesses can use it (leave out for no limit)}
        {--expires= : Last day it can be used, for example 2027-03-31}
        {--note= : A note for yourself, such as who it is for}';

    protected $description = 'Make a code that gives new or existing businesses a longer free trial';

    public function handle(): int
    {
        $code = TrialCode::normalise($this->argument('code') ?: Str::random(8));
        $plan = $this->option('plan') ?: config('plans.trial_plan');
        $days = (int) $this->option('days');

        try {
            Plan::find($plan);
        } catch (InvalidArgumentException) {
            $this->error("There's no plan called {$plan}. Use one of: ".implode(', ', array_keys(config('plans.plans'))).'.');

            return self::FAILURE;
        }

        if ($days < 1 || $days > 3650) {
            $this->error('--days must be between 1 and 3650.');

            return self::FAILURE;
        }

        if (! preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            $this->error('Codes are 3 to 50 letters, numbers, dashes or underscores.');

            return self::FAILURE;
        }

        if (TrialCode::where('code', $code)->exists()) {
            $this->error("The code {$code} already exists.");

            return self::FAILURE;
        }

        $trialCode = TrialCode::create([
            'code' => $code,
            'plan' => $plan,
            'trial_days' => $days,
            'max_uses' => $this->option('uses') !== null ? max(1, (int) $this->option('uses')) : null,
            'expires_at' => $this->option('expires') ? Carbon::parse($this->option('expires'))->endOfDay() : null,
            'note' => $this->option('note'),
        ]);

        $this->info("Created {$trialCode->code}: {$days} days free on {$trialCode->planModel()->name}.");
        $this->line('Sign-up link: '.$trialCode->signupUrl());
        $this->line('Existing businesses can enter it under Settings > Billing.');

        return self::SUCCESS;
    }
}
