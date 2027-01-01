<?php

namespace Tests\Feature\Billing;

use App\Models\Business;
use App\Models\TrialCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrialCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2027-01-02 10:00:00');
    }

    private function code(array $attributes = []): TrialCode
    {
        return TrialCode::create(['code' => 'launch60', 'plan' => 'plus', 'trial_days' => 60, ...$attributes]);
    }

    private function ownerOf(): User
    {
        $user = User::factory()->withBusiness()->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_codes_are_stored_in_capitals()
    {
        $this->assertSame('LAUNCH60', $this->code()->code);
        $this->assertNotNull(TrialCode::findByCode(' Launch60 '));
    }

    public function test_the_signup_link_fills_in_the_code()
    {
        $this->code();

        $this->get('/register?code=launch60')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('trialCode.code', 'LAUNCH60')
            ->where('trialCode.plan', 'Plus')
            ->where('trialCode.days', 60));

        $this->get('/register?code=nope')->assertInertia(fn (Assert $page) => $page->where('trialCode', null));
    }

    public function test_a_code_given_at_signup_starts_the_trial_on_their_first_business()
    {
        $code = $this->code();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'trial_code' => 'launch60',
        ])->assertSessionHas('trial_code', 'LAUNCH60');

        $this->post('/businesses', ['name' => 'Acme Ltd'])->assertRedirect(route('dashboard'));

        $business = Business::where('name', 'Acme Ltd')->firstOrFail();
        $this->assertSame('plus', $business->plan()->key);
        $this->assertTrue($business->isOnFreeTrial());
        $this->assertSame('2027-03-03', $business->trial_ends_at->toDateString());
        $this->assertSame($code->id, $business->trial_code_id);
        $this->assertSame(1, $code->fresh()->uses);
        $this->assertNull(session('trial_code'));
    }

    public function test_an_unknown_code_at_signup_is_rejected()
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'trial_code' => 'nope',
        ])->assertSessionHasErrors('trial_code');

        $this->assertGuest();
    }

    public function test_signing_up_without_a_code_gives_the_normal_trial()
    {
        $user = $this->ownerOf();

        $this->assertSame(config('plans.trial_plan'), $user->currentBusiness->plan()->key);
        $this->assertNull($user->currentBusiness->trial_code_id);
    }

    public function test_an_existing_business_can_use_a_code_on_the_billing_page()
    {
        $code = $this->code();
        $user = $this->ownerOf();
        $user->currentBusiness->forceFill(['trial_ends_at' => now()->subDays(3)])->save();
        $this->assertSame('free', $user->currentBusiness->fresh()->plan()->key);

        $this->get('/settings/billing')->assertInertia(fn (Assert $page) => $page->where('canRedeemCode', true));

        $this->post('/settings/billing/code', ['code' => 'LAUNCH60'])
            ->assertRedirect(route('billing.edit'))
            ->assertSessionHas('status');

        $business = $user->currentBusiness->fresh();
        $this->assertSame('plus', $business->plan()->key);
        $this->assertSame('2027-03-03', $business->trial_ends_at->toDateString());
        $this->assertSame(1, $code->fresh()->uses);

        $this->get('/settings/billing')->assertInertia(fn (Assert $page) => $page->where('canRedeemCode', false));
    }

    public function test_a_business_can_only_use_one_code()
    {
        $this->code();
        TrialCode::create(['code' => 'second', 'plan' => 'pro', 'trial_days' => 90]);
        $this->ownerOf();

        $this->post('/settings/billing/code', ['code' => 'LAUNCH60'])->assertSessionHasNoErrors();
        $this->post('/settings/billing/code', ['code' => 'SECOND'])->assertSessionHasErrors(['code' => 'Your business has already used a trial code.']);
    }

    public function test_a_longer_trial_already_running_is_kept()
    {
        $this->code(['trial_days' => 5]);
        $user = $this->ownerOf();
        $endsAt = $user->currentBusiness->trial_ends_at;

        $this->post('/settings/billing/code', ['code' => 'LAUNCH60'])->assertSessionHasNoErrors();

        $this->assertTrue($endsAt->equalTo($user->currentBusiness->fresh()->trial_ends_at));
    }

    public function test_expired_disabled_and_used_up_codes_are_refused()
    {
        $this->code(['code' => 'old', 'expires_at' => now()->subDay()]);
        $this->code(['code' => 'off'])->forceFill(['disabled_at' => now()])->save();
        $full = $this->code(['code' => 'full', 'max_uses' => 1]);
        $full->forceFill(['uses' => 1])->save();
        $this->ownerOf();

        $this->post('/settings/billing/code', ['code' => 'old'])->assertSessionHasErrors(['code' => 'This code has expired.']);
        $this->post('/settings/billing/code', ['code' => 'off'])->assertSessionHasErrors(['code' => 'This code is no longer available.']);
        $this->post('/settings/billing/code', ['code' => 'full'])->assertSessionHasErrors(['code' => 'This code has been used up.']);
        $this->post('/settings/billing/code', ['code' => 'missing'])->assertSessionHasErrors('code');
    }

    public function test_subscribed_or_comped_businesses_cannot_use_a_code()
    {
        $this->code();
        $user = $this->ownerOf();
        $user->currentBusiness->forceFill(['plan_override' => 'pro'])->save();

        $this->post('/settings/billing/code', ['code' => 'LAUNCH60'])->assertSessionHasErrors('code');
        $this->get('/settings/billing')->assertInertia(fn (Assert $page) => $page->where('canRedeemCode', false));
    }

    public function test_the_create_command_makes_a_code_and_prints_the_link()
    {
        $this->artisan('trial-code:create', ['code' => 'spring', '--days' => 45, '--plan' => 'pro', '--uses' => 20, '--expires' => '2027-03-31', '--note' => 'Flyers'])
            ->expectsOutputToContain('Created SPRING: 45 days free on Pro.')
            ->expectsOutputToContain('/register?code=SPRING')
            ->assertSuccessful();

        $code = TrialCode::findByCode('spring');
        $this->assertSame(20, $code->max_uses);
        $this->assertSame('2027-03-31', $code->expires_at->toDateString());

        $this->artisan('trial-code:create', ['code' => 'spring'])->assertFailed();
        $this->artisan('trial-code:create', ['code' => 'other', '--plan' => 'gold'])->assertFailed();
    }

    public function test_codes_can_be_listed_disabled_and_enabled()
    {
        $this->code();

        $this->artisan('trial-code:list')->expectsOutputToContain('LAUNCH60')->assertSuccessful();

        $this->artisan('trial-code:disable', ['code' => 'launch60'])->assertSuccessful();
        $this->assertNotNull(TrialCode::findByCode('LAUNCH60')->disabled_at);

        $this->artisan('trial-code:disable', ['code' => 'launch60', '--enable' => true])->assertSuccessful();
        $this->assertNull(TrialCode::findByCode('LAUNCH60')->disabled_at);
    }
}
