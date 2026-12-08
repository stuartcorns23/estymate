<?php

namespace Tests\Feature;

use App\Console\Commands\SendTestEmails;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class SendTestEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The array mailer really builds each email, PDFs included, and keeps them in memory.
        config(['mail.default' => 'array']);
    }

    /**
     * @return list<Email>
     */
    private function sent(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage())->all();
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        return collect(['businesses', 'clients', 'documents', 'document_items', 'business_invitations', 'users', 'password_reset_tokens'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
            ->all();
    }

    public function test_it_sends_every_email_to_the_address_without_saving_anything()
    {
        User::factory()->withBusiness()->create();
        $before = $this->rowCounts();

        $this->artisan('mail:test', ['email' => 'me@example.com'])->assertSuccessful();

        $sent = $this->sent();
        $this->assertCount(count(SendTestEmails::EMAILS), $sent);
        foreach ($sent as $email) {
            $this->assertSame('me@example.com', $email->getTo()[0]->getAddress());
        }

        $subjects = array_map(fn (Email $email) => $email->getSubject(), $sent);
        $this->assertContains('Invoice INV-TEST-0001 from Sample Business Ltd', $subjects);
        $this->assertContains('Credit note CN-TEST-0001 from Sample Business Ltd', $subjects);
        $this->assertContains('Reminder: invoice INV-TEST-0001 from Sample Business Ltd is overdue', $subjects);

        $invoice = collect($sent)->first(fn (Email $email) => str_starts_with($email->getSubject(), 'Invoice '));
        $this->assertStringStartsWith('%PDF', $invoice->getAttachments()[0]->getBody());

        $this->assertSame($before, $this->rowCounts());
    }

    public function test_only_sends_the_chosen_emails()
    {
        $this->artisan('mail:test', ['email' => 'me@example.com', '--only' => ['invoice', 'reminder,plain']])->assertSuccessful();

        $this->assertCount(3, $this->sent());
    }

    public function test_it_can_use_a_real_business_without_changing_it()
    {
        $business = User::factory()->withBusiness()->create()->currentBusiness;
        $business->forceFill(['name' => 'Real Trading Ltd'])->save();
        $before = $business->fresh()->toArray();

        $this->artisan('mail:test', ['email' => 'me@example.com', '--business' => $business->id, '--only' => ['estimate', 'invitation']])
            ->assertSuccessful();

        $subjects = array_map(fn (Email $email) => $email->getSubject(), $this->sent());
        $this->assertContains('Estimate '.$business->estimate_prefix.'TEST-0001 from Real Trading Ltd', $subjects);
        $this->assertContains("You've been invited to join Real Trading Ltd", $subjects);
        $this->assertSame($before, $business->fresh()->toArray());
    }

    public function test_it_rejects_unknown_emails_and_bad_addresses()
    {
        $this->artisan('mail:test', ['email' => 'me@example.com', '--only' => ['nope']])->assertFailed();
        $this->artisan('mail:test', ['email' => 'not-an-email'])->assertFailed();
        $this->artisan('mail:test', ['email' => 'me@example.com', '--business' => 999])->assertFailed();

        $this->assertCount(0, $this->sent());
    }

    public function test_it_lists_the_emails()
    {
        $this->artisan('mail:test', ['--list' => true])
            ->expectsOutputToContain('password-reset')
            ->assertSuccessful();
    }
}
