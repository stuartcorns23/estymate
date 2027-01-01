<?php

namespace App\Console\Commands;

use App\Models\TrialCode;
use Illuminate\Console\Command;

class DisableTrialCode extends Command
{
    protected $signature = 'trial-code:disable {code} {--enable : Turn the code back on}';

    protected $description = 'Stop a trial code being used (trials already started carry on)';

    public function handle(): int
    {
        $code = TrialCode::findByCode($this->argument('code'));

        if (! $code) {
            $this->error("There's no code called {$this->argument('code')}.");

            return self::FAILURE;
        }

        $enable = (bool) $this->option('enable');
        $code->forceFill(['disabled_at' => $enable ? null : now()])->save();

        $this->info($enable ? "{$code->code} can be used again." : "{$code->code} can no longer be used. Trials already started with it carry on.");

        return self::SUCCESS;
    }
}
