<?php

namespace App\Http\Controllers\Settings;

use App\Billing\Plan;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\TrialCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BillingController extends Controller
{
    /**
     * Show the business's plan, usage and upgrade options.
     */
    public function edit(Request $request): Response
    {
        $business = $request->user()->currentBusiness;
        $subscription = $business->subscription();
        $yearly = $subscription && $subscription->stripe_price === Plan::forStripePrice($subscription->stripe_price)?->stripeYearlyPrice;

        return Inertia::render('settings/billing', [
            'plan' => $business->plan()->toArray(),
            'usage' => $business->planUsage(),
            'plans' => array_map(fn (Plan $plan) => $plan->toArray(), Plan::all()),
            'subscription' => $subscription ? [
                'status' => $subscription->stripe_status,
                'interval' => $yearly ? 'year' : 'month',
                'on_grace_period' => $subscription->onGracePeriod(),
                'ends_at' => $subscription->ends_at?->toDateString(),
            ] : null,
            'trial_ends_at' => $business->isOnFreeTrial() ? $business->trial_ends_at->toDateString() : null,
            'comped' => $business->plan_override !== null,
            'canRedeemCode' => TrialCode::problemFor($business) === null,
            'stripeConfigured' => filled(config('cashier.secret')),
            'canManage' => $request->user()->can('update', $business),
        ]);
    }

    /**
     * Start a subscription to a plan through Stripe Checkout.
     */
    public function checkout(Request $request, string $plan): HttpResponse
    {
        $business = $request->user()->currentBusiness;

        Gate::authorize('update', $business);

        $interval = $request->input('interval') === 'year' ? 'year' : 'month';
        $plan = rescue(fn () => Plan::find($plan), report: false);
        $price = $plan?->stripePriceFor($interval);
        abort_unless($price, 404);

        // Plan changes for existing subscribers happen in the billing portal, which handles proration.
        if ($business->subscribed()) {
            return $this->portal($request);
        }

        try {
            $this->forgetMissingCustomer($business);

            $subscription = $business->newSubscription('default', $price)->allowPromotionCodes();
            $options = [
                'success_url' => route('billing.edit').'?subscribed=1',
                'cancel_url' => route('billing.edit'),
            ];

            // Stripe Tax needs the customer's address to work out VAT, and UK businesses can add their VAT number.
            if (config('plans.stripe_tax')) {
                $subscription->collectTaxIds();
                $options['customer_update'] = ['address' => 'auto'];
            }

            $checkout = $subscription->checkout($options);
        } catch (ApiErrorException $e) {
            return $this->stripeFailed($e);
        }

        return Inertia::location($checkout->url);
    }

    /**
     * Use a trial code on the current business.
     */
    public function redeem(Request $request): RedirectResponse
    {
        $business = $request->user()->currentBusiness;

        Gate::authorize('update', $business);

        $request->validate(['code' => 'required|string|max:50']);

        $code = TrialCode::findUsable($request->input('code'));
        $code->redeem($business);

        return to_route('billing.edit')->with('status', "Code applied. You're on a free trial of {$code->planModel()->name} until {$business->trial_ends_at->format('j F Y')}.");
    }

    /**
     * Send the user to Stripe's billing portal to change plan, update their card or cancel.
     */
    public function portal(Request $request): HttpResponse
    {
        $business = $request->user()->currentBusiness;

        Gate::authorize('update', $business);

        try {
            $url = $business->billingPortalUrl(route('billing.edit'));
        } catch (ApiErrorException $e) {
            return $this->stripeFailed($e);
        }

        return Inertia::location($url);
    }

    /**
     * Drop a saved Stripe customer id that Stripe no longer knows, such as one saved
     * with sandbox keys before going live, or a customer deleted in the Stripe Dashboard.
     * Checkout then creates a new customer instead of failing.
     */
    private function forgetMissingCustomer(Business $business): void
    {
        if (! $business->hasStripeId()) {
            return;
        }

        try {
            if (! ($business->asStripeCustomer()->deleted ?? false)) {
                return;
            }
        } catch (InvalidRequestException $e) {
            if ($e->getStripeCode() !== 'resource_missing') {
                throw $e;
            }
        }

        $business->forceFill(['stripe_id' => null, 'pm_type' => null, 'pm_last_four' => null])->save();
    }

    /**
     * Log the Stripe error and explain it on the billing page instead of showing a server error.
     */
    private function stripeFailed(ApiErrorException $e): HttpResponse
    {
        report($e);

        return to_route('billing.edit')->with('status', "Stripe couldn't open the subscription page just now, so nothing has changed. Please try again in a few minutes. If it keeps happening, contact support.");
    }
}
