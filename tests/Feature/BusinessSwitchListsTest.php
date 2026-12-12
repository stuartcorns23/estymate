<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Client;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * After switching business, every list must show the new business's records, and every page
 * must say which business it belongs to so the browser can drop pages cached for the old one.
 */
class BusinessSwitchListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_follow_the_business_the_user_switches_to()
    {
        $user = User::factory()->withBusiness()->create();
        $first = $user->currentBusiness;
        $second = Business::factory()->withUser($user, BusinessRole::Owner)->create();

        $this->actingAs($user);
        $records = [];

        foreach ([$first, $second] as $business) {
            $this->put('/current-business', ['business_id' => $business->id])->assertRedirect('/dashboard');

            $client = Client::factory()->create();
            $this->post('/invoices', [
                'client_id' => $client->id,
                'issue_date' => today()->toDateString(),
                'items' => [['description' => 'Work', 'quantity' => '1', 'unit_price' => '100.00', 'tax_rate' => '20.00']],
            ])->assertSessionHasNoErrors();
            $this->post('/estimates', [
                'client_id' => $client->id,
                'issue_date' => today()->toDateString(),
                'items' => [['description' => 'Quote', 'quantity' => '1', 'unit_price' => '50.00', 'tax_rate' => '20.00']],
            ])->assertSessionHasNoErrors();
            $expense = Expense::factory()->create();

            $records[$business->id] = compact('client', 'expense');
        }

        // Look at the first business's invoices, then switch to the second, like the sidebar does.
        $this->put('/current-business', ['business_id' => $first->id]);
        $this->get('/invoices')->assertInertia(fn (Assert $page) => $page
            ->where('auth.business.id', $first->id)
            ->has('documents.data', 1)
            ->where('documents.data.0.client_name', $records[$first->id]['client']->name));

        $this->put('/current-business', ['business_id' => $second->id])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.business.id', $second->id));

        $mine = $records[$second->id];

        foreach (['/invoices', '/estimates'] as $list) {
            $this->get($list)->assertInertia(fn (Assert $page) => $page
                ->where('auth.business.id', $second->id)
                ->has('documents.data', 1)
                ->where('documents.data.0.client_name', $mine['client']->name));
        }

        $this->get('/clients')->assertInertia(fn (Assert $page) => $page
            ->where('auth.business.id', $second->id)
            ->has('clients.data', 1)
            ->where('clients.data.0.id', $mine['client']->id));

        $this->get('/expenses')->assertInertia(fn (Assert $page) => $page
            ->where('auth.business.id', $second->id)
            ->has('expenses.data', 1)
            ->where('expenses.data.0.id', $mine['expense']->id));
    }
}
