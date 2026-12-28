<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Support\Stripe\StripeWebhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Cashier\Console\WebhookCommand;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttp;
use Tests\TestCase;

class StripeGoLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://app.estymate.test',
            'services.stripe.key' => 'pk_live_abc',
            'services.stripe.secret' => 'sk_live_abc',
            'cashier.key' => 'pk_live_abc',
            'cashier.secret' => 'sk_live_abc',
            'services.stripe.connect_webhook_secret' => 'whsec_connect',
            'cashier.webhook.secret' => 'whsec_billing',
            'plans.plans.starter.stripe_price' => 'price_starter',
            'plans.plans.starter.stripe_yearly_price' => 'price_starter_yearly',
            'plans.plans.plus.stripe_price' => 'price_plus',
            'plans.plans.plus.stripe_yearly_price' => 'price_plus_yearly',
            'plans.plans.pro.stripe_price' => 'price_pro',
            'plans.plans.pro.stripe_yearly_price' => 'price_pro_yearly',
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    private function fakeStripe(array $overrides = []): FakeStripeHttp
    {
        $price = fn (string $id, int $amount, string $interval) => [
            'id' => $id, 'object' => 'price', 'active' => true, 'currency' => 'gbp',
            'unit_amount' => $amount, 'recurring' => ['interval' => $interval], 'tax_behavior' => 'exclusive',
        ];

        $http = new FakeStripeHttp(array_merge([
            'GET /v1/prices/price_starter' => $price('price_starter', 900, 'month'),
            'GET /v1/prices/price_starter_yearly' => $price('price_starter_yearly', 9000, 'year'),
            'GET /v1/prices/price_plus' => $price('price_plus', 1600, 'month'),
            'GET /v1/prices/price_plus_yearly' => $price('price_plus_yearly', 16000, 'year'),
            'GET /v1/prices/price_pro' => $price('price_pro', 2400, 'month'),
            'GET /v1/prices/price_pro_yearly' => $price('price_pro_yearly', 24000, 'year'),
            'GET /v1/webhook_endpoints' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/webhook_endpoints', 'data' => [
                ['id' => 'we_1', 'object' => 'webhook_endpoint', 'status' => 'enabled', 'url' => 'https://app.estymate.test/billing/webhook', 'enabled_events' => WebhookCommand::DEFAULT_EVENTS],
                ['id' => 'we_2', 'object' => 'webhook_endpoint', 'status' => 'enabled', 'url' => 'https://app.estymate.test/stripe/webhook', 'enabled_events' => StripeWebhooks::CONNECT_EVENTS],
            ]],
        ], $overrides));

        ApiRequestor::setHttpClient($http);

        return $http;
    }

    /**
     * @return array{int, string}
     */
    private function check(): array
    {
        $code = Artisan::call('stripe:check');

        return [$code, Artisan::output()];
    }

    public function test_check_passes_when_live_stripe_is_set_up()
    {
        $this->fakeStripe();

        [$code, $output] = $this->check();

        $this->assertStringContainsString('Live keys.', $output);
        $this->assertStringContainsString('Stripe is set up.', $output);
        $this->assertSame(0, $code, $output);
    }

    public function test_check_stops_when_keys_are_from_different_modes()
    {
        config(['services.stripe.key' => 'pk_test_abc']);

        $this->artisan('stripe:check')
            ->expectsOutputToContain('different modes')
            ->assertFailed();
    }

    public function test_check_reports_wrong_prices_missing_webhooks_and_sandbox_ids()
    {
        $this->fakeStripe([
            'GET /v1/prices/price_pro' => ['id' => 'price_pro', 'object' => 'price', 'active' => true, 'currency' => 'gbp', 'unit_amount' => 2000, 'recurring' => ['interval' => 'month']],
            'GET /v1/webhook_endpoints' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/webhook_endpoints', 'data' => []],
        ]);
        config(['plans.plans.starter.stripe_yearly_price' => null, 'plans.plans.pro.stripe_yearly_price' => '240.00']);
        User::factory()->withBusiness()->create()->currentBusiness->forceFill(['stripe_id' => 'cus_sandbox'])->save();

        [$code, $output] = $this->check();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Starter (yearly): no Stripe price id', $output);
        $this->assertStringContainsString('amount is 20.00, Estymate shows 24.00', $output);
        $this->assertStringContainsString("Pro (yearly): 240.00 isn't a Stripe price id", $output);
        $this->assertStringContainsString('no enabled endpoint for https://app.estymate.test/stripe/webhook', $output);
        $this->assertStringContainsString('stripe:forget-sandbox', $output);
    }

    public function test_webhooks_command_creates_both_endpoints()
    {
        $http = $this->fakeStripe([
            'GET /v1/webhook_endpoints' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/webhook_endpoints', 'data' => []],
            'POST /v1/webhook_endpoints' => ['id' => 'we_new', 'object' => 'webhook_endpoint', 'secret' => 'whsec_new'],
        ]);

        $this->artisan('stripe:webhooks')
            ->expectsOutputToContain('STRIPE_WEBHOOK_SECRET=whsec_new')
            ->expectsOutputToContain('STRIPE_CONNECT_WEBHOOK_SECRET=whsec_new')
            ->assertSuccessful();

        $created = collect($http->requests)->where('method', 'POST')->values();
        $this->assertCount(2, $created);
        $this->assertSame('https://app.estymate.test/billing/webhook', $created[0]['params']['url']);
        $this->assertSame('false', $created[0]['params']['connect']);
        $this->assertSame('https://app.estymate.test/stripe/webhook', $created[1]['params']['url']);
        $this->assertSame('true', $created[1]['params']['connect']);
        $this->assertSame(StripeWebhooks::CONNECT_EVENTS, $created[1]['params']['enabled_events']);
    }

    public function test_webhooks_command_needs_an_https_address()
    {
        $this->artisan('stripe:webhooks', ['--url' => 'http://estymate.test'])
            ->expectsOutputToContain('needs an https:// address')
            ->assertFailed();
    }

    public function test_forget_sandbox_clears_stripe_ids_but_keeps_comps_and_trials()
    {
        $business = User::factory()->withBusiness()->create()->currentBusiness;
        $trialEnds = $business->trial_ends_at;
        $business->forceFill([
            'stripe_id' => 'cus_sandbox', 'pm_type' => 'visa', 'pm_last_four' => '4242',
            'stripe_account_id' => 'acct_sandbox', 'stripe_charges_enabled' => true, 'plan_override' => 'pro',
        ])->save();
        $subscription = $business->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_sandbox', 'stripe_status' => 'active', 'stripe_price' => 'price_pro', 'quantity' => 1,
        ]);
        $subscription->items()->create(['stripe_id' => 'si_sandbox', 'stripe_product' => 'prod_pro', 'stripe_price' => 'price_pro', 'quantity' => 1]);

        $this->artisan('stripe:forget-sandbox')
            ->expectsConfirmation('Only do this when every saved id is from the sandbox. Continue?', 'yes')
            ->assertSuccessful();

        $business->refresh();
        $this->assertNull($business->stripe_id);
        $this->assertNull($business->pm_last_four);
        $this->assertNull($business->stripe_account_id);
        $this->assertFalse((bool) $business->stripe_charges_enabled);
        $this->assertSame('pro', $business->plan_override);
        $this->assertEquals($trialEnds, $business->trial_ends_at);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('subscription_items', 0);
    }

    public function test_forget_sandbox_does_nothing_without_confirmation()
    {
        User::factory()->withBusiness()->create()->currentBusiness->forceFill(['stripe_id' => 'cus_sandbox'])->save();

        $this->artisan('stripe:forget-sandbox')
            ->expectsConfirmation('Only do this when every saved id is from the sandbox. Continue?', 'no')
            ->assertFailed();

        $this->assertDatabaseHas('businesses', ['stripe_id' => 'cus_sandbox']);
    }
}
