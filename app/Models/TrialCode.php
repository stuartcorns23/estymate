<?php

namespace App\Models;

use App\Billing\Plan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A code that gives a business a free trial of a plan for a set number of days,
 * for example to hand out to prospective customers. Each business can use one code.
 */
class TrialCode extends Model
{
    protected $fillable = ['code', 'plan', 'trial_days', 'max_uses', 'expires_at', 'note'];

    protected function casts(): array
    {
        return [
            'trial_days' => 'integer',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'expires_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TrialCode $code) {
            $code->code = self::normalise($code->code);
        });
    }

    /**
     * Codes are matched ignoring case and spaces, and stored in capitals.
     */
    public static function normalise(?string $code): string
    {
        return Str::upper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = self::normalise($code);

        return $code === '' ? null : self::where('code', $code)->first();
    }

    /**
     * @return HasMany<Business, $this>
     */
    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }

    public function planModel(): Plan
    {
        return Plan::find($this->plan);
    }

    /**
     * Why the code can't be used right now, or null if it can.
     */
    public function problem(): ?string
    {
        return match (true) {
            $this->disabled_at !== null => 'This code is no longer available.',
            $this->expires_at?->isPast() ?? false => 'This code has expired.',
            $this->max_uses !== null && $this->uses >= $this->max_uses => 'This code has been used up.',
            default => null,
        };
    }

    /**
     * Why the business can't use a code, or null if it can.
     */
    public static function problemFor(Business $business): ?string
    {
        return match (true) {
            $business->plan_override !== null => 'Your business already has a free plan.',
            $business->subscribed() => 'Codes are for free trials, and your business already has a subscription.',
            $business->trial_code_id !== null => 'Your business has already used a trial code.',
            default => null,
        };
    }

    /**
     * Look up a code someone typed, failing validation with a friendly message.
     *
     * @throws ValidationException
     */
    public static function findUsable(?string $code, string $field = 'code'): self
    {
        $trialCode = self::findByCode($code);

        if (! $trialCode) {
            throw ValidationException::withMessages([$field => "We don't recognise that code. Check it and try again."]);
        }

        if ($problem = $trialCode->problem()) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        return $trialCode;
    }

    /**
     * Start the business's trial of the code's plan. A longer trial already running is kept.
     *
     * @throws ValidationException
     */
    public function redeem(Business $business, string $field = 'code'): void
    {
        if ($problem = self::problemFor($business)) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        DB::transaction(function () use ($business, $field) {
            $code = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($problem = $code->problem()) {
                throw ValidationException::withMessages([$field => $problem]);
            }

            $endsAt = now()->addDays($code->trial_days)->endOfDay();

            $business->forceFill([
                'trial_plan' => $code->plan,
                'trial_code_id' => $code->id,
                'trial_ends_at' => $business->trial_ends_at?->isAfter($endsAt) ? $business->trial_ends_at : $endsAt,
            ])->save();

            $code->increment('uses');
            $this->refresh();
        });
    }

    /**
     * The link to share: sign up with the code filled in.
     */
    public function signupUrl(): string
    {
        return route('register', ['code' => $this->code]);
    }
}
