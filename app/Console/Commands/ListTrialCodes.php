<?php

namespace App\Console\Commands;

use App\Models\TrialCode;
use Illuminate\Console\Command;

class ListTrialCodes extends Command
{
    protected $signature = 'trial-code:list';

    protected $description = 'Show the trial codes and how many businesses have used each';

    public function handle(): int
    {
        $codes = TrialCode::orderByDesc('created_at')->get();

        if ($codes->isEmpty()) {
            $this->info('No trial codes yet. Make one with php artisan trial-code:create.');

            return self::SUCCESS;
        }

        $this->table(
            ['Code', 'Plan', 'Days', 'Used', 'Expires', 'Status', 'Note'],
            $codes->map(fn (TrialCode $code) => [
                $code->code,
                $code->planModel()->name,
                $code->trial_days,
                $code->uses.($code->max_uses !== null ? " of {$code->max_uses}" : ''),
                $code->expires_at?->toDateString() ?? '-',
                $code->problem() ? rtrim(str_replace(['This code ', 'is no longer available'], ['', 'disabled'], $code->problem()), '.') : 'active',
                $code->note ?? '',
            ]),
        );

        return self::SUCCESS;
    }
}
