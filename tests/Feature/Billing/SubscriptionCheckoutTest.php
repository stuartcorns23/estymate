<?php

namespace Tests\Feature\Billing;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttp;
use Tests\TestCase;

class SubscriptionCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cashier.key' => 'pk_live_abc',
            'cashier.secret' => 'sk_live_abc',
            'services.stripe.secret' => 'sk_live_abc',
            'plans.plans.starter.stripe_price' => 'price_starter',
            'plans.plans.starter.stripe_yearly_price' => 'price_starter_yearly',
        ]);

        $this->user = User::factory()->withBusiness()->create();
        $this->business = $this->user->currentBusiness;
        $this->business->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    private function fakeStripe(array $responses): FakeStripeHttp
    {
        $http = new FakeStripeHttp(array_merge([
            'POST /v1/customers' => ['id' => 'cus_live', 'object' => 'customer'],
            'POST /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_1'],
        ], $responses));

        ApiRequestor::setHttpClient($http);

        return $http;
    }

    public function test_checkout_replaces_a_customer_id_that_stripe_does_not_know()
    {
        // A customer id saved with sandbox keys doesn't exist once live keys are in use.
        $this->business->forceFill(['stripe_id' => 'cus_sandbox', 'pm_type' => 'visa', 'pm_last_four' => '4242'])->save();
        $http = $this->fakeStripe([]);

        $this->post('/settings/billing/checkout/starter')->assertRedirect('https://checkout.stripe.test/cs_1');

        $this->business->refresh();
        $this->assertSame('cus_live', $this->business->stripe_id);
        $this->assertNull($this->business->pm_last_four);
        $session = collect($http->requests)->firstWhere('path', '/v1/checkout/sessions');
        $this->assertSame('cus_live', $session['params']['customer']);
        $this->assertSame('price_starter', $session['params']['line_items'][0]['price']);
    }

    public function test_checkout_replaces_a_deleted_customer()
    {
        $this->business->forceFill(['stripe_id' => 'cus_gone'])->save();
        $this->fakeStripe(['GET /v1/customers/cus_gone' => ['id' => 'cus_gone', 'object' => 'customer', 'deleted' => true]]);

        $this->post('/settings/billing/checkout/starter')->assertRedirect('https://checkout.stripe.test/cs_1');

        $this->assertSame('cus_live', $this->business->refresh()->stripe_id);
    }

    public function test_checkout_keeps_a_customer_that_exists()
    {
        $this->business->forceFill(['stripe_id' => 'cus_existing'])->save();
        $http = $this->fakeStripe(['GET /v1/customers/cus_existing' => ['id' => 'cus_existing', 'object' => 'customer']]);

        $this->post('/settings/billing/checkout/starter')->assertRedirect('https://checkout.stripe.test/cs_1');

        $this->assertSame('cus_existing', $this->business->refresh()->stripe_id);
        $this->assertNull(collect($http->requests)->first(fn ($request) => $request['method'] === 'POST' && $request['path'] === '/v1/customers'));
    }

    public function test_a_stripe_error_shows_a_message_instead_of_a_server_error()
    {
        // For example a price id from the sandbox that doesn't exist in live mode.
        $this->fakeStripe(['POST /v1/checkout/sessions' => null]);

        $this->post('/settings/billing/checkout/starter')
            ->assertRedirect('/settings/billing')
            ->assertSessionHas('status', fn (string $status) => str_contains($status, "Stripe couldn't open"));
    }
}
