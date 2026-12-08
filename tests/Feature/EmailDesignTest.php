<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Mail\DocumentMail;
use App\Mail\InvoiceReminderMail;
use App\Models\Client;
use App\Models\Document;
use App\Models\User;
use App\Support\EmailBrand;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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
     * A sent, overdue invoice for £1,234.56 from a business with its own colours.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function invoice(User $user, array $attributes = []): Document
    {
        $this->actingAs($user);
        $user->currentBusiness->forceFill(['name' => 'Acme & Sons Ltd', 'document_colour' => '#7C2D12', 'document_accent_colour' => '#EA580C'])->save();

        $client = Client::factory()->create(['contact_name' => 'Alex', 'email' => 'client@example.com']);

        $this->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => today()->subDays(40)->toDateString(),
            'due_date' => today()->subDays(10)->toDateString(),
            'items' => [['description' => 'Work', 'quantity' => '1', 'unit_price' => '1028.80', 'tax_rate' => '20']],
        ])->assertSessionHasNoErrors();

        $invoice = Document::latest('id')->first();
        $invoice->forceFill(['status' => DocumentStatus::Sent, 'number' => 'INV-0042', ...$attributes])->save();

        return $invoice->fresh();
    }

    public function test_document_emails_have_a_branded_html_part_and_a_plain_text_part()
    {
        $user = User::factory()->withBusiness()->create();
        $invoice = $this->invoice($user);

        Mail::to('client@example.com')->send(new DocumentMail($invoice, "Hello Alex,\n\nPlease find attached invoice INV-0042.\n\nView online: {$invoice->publicUrl()}\n\nThanks & regards"));

        [$email] = $this->sent();
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        // Business's own colours and name, a summary with the amount, and a button to view it.
        $this->assertStringContainsString('#7C2D12', $html);
        $this->assertStringContainsString('#EA580C', $html);
        $this->assertStringContainsString('Acme &amp; Sons Ltd', $html);
        $this->assertStringContainsString('Invoice INV-0042', $html);
        $this->assertStringContainsString('£1,234.56', $html);
        $this->assertStringContainsString('View invoice', $html);
        $this->assertStringContainsString('href="'.$invoice->publicUrl().'"', $html);
        // The "View online" line is replaced by the button, so the link isn't shown twice.
        $this->assertStringNotContainsString('View online:', $html);
        $this->assertStringContainsString('Thanks &amp; regards', $html);

        // The plain-text part is the message exactly as written, not HTML-escaped.
        $this->assertStringContainsString('Thanks & regards', $text);
        $this->assertStringContainsString('View online: '.$invoice->publicUrl(), $text);
        $this->assertStringNotContainsString('<', $text);

        $this->assertStringStartsWith('%PDF', collect($email->getAttachments())->first(fn ($part) => $part->getMediaType() === 'application')->getBody());
    }

    public function test_the_business_logo_is_embedded_in_the_email()
    {
        Storage::fake('local');
        $user = User::factory()->withBusiness()->create();
        $invoice = $this->invoice($user);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('local')->put('logos/test.png', $png);
        $invoice->business->forceFill(['document_logo_path' => 'logos/test.png'])->save();

        Mail::to('client@example.com')->send(new DocumentMail($invoice->fresh(), 'Hello'));

        [$email] = $this->sent();
        $this->assertMatchesRegularExpression('/<img src="cid:[^"]+"[^>]*alt="Acme &amp; Sons Ltd"/', $email->getHtmlBody());
        $this->assertTrue(collect($email->getAttachments())->contains(fn ($part) => $part->getBody() === $png));
    }

    public function test_reminders_show_the_amount_outstanding_and_how_overdue()
    {
        $user = User::factory()->withBusiness()->create();
        $invoice = $this->invoice($user, ['amount_paid' => 23456]);

        Mail::to('client@example.com')->send(new InvoiceReminderMail($invoice));

        [$email] = $this->sent();
        $html = $email->getHtmlBody();
        $this->assertStringContainsString('Amount outstanding', $html);
        $this->assertStringContainsString('£1,000.00', $html);
        $this->assertStringContainsString('Overdue by 10 days', $html);
        $this->assertStringContainsString('friendly reminder', $email->getTextBody());
    }

    public function test_password_reset_email_uses_estymate_branding()
    {
        $user = User::factory()->create(['email' => 'me@example.com']);

        $user->notify(new ResetPassword('token-123'));

        [$email] = $this->sent();
        $this->assertSame('Reset your '.config('app.name').' password', $email->getSubject());
        $this->assertStringContainsString(EmailBrand::ESTYMATE_NAVY, $email->getHtmlBody());
        $this->assertStringContainsString('Reset password', $email->getHtmlBody());
        $this->assertStringContainsString('/reset-password/token-123', $email->getHtmlBody());
        $this->assertStringContainsString('/reset-password/token-123', $email->getTextBody());
    }

    public function test_message_text_becomes_safe_html_paragraphs()
    {
        $paragraphs = EmailBrand::paragraphs("Hi <b>there</b>,\n\nSee https://example.com/a?b=1&c=2.\nLine two\n\nView online: https://skip.me/x", ['https://skip.me/x']);

        $this->assertSame([
            'Hi &lt;b&gt;there&lt;/b&gt;,',
            'See <a href="https://example.com/a?b=1&amp;c=2" style="color: inherit; text-decoration: underline;">https://example.com/a?b=1&amp;c=2</a>.<br>Line two',
        ], $paragraphs);
    }
}
