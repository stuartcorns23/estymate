<?php

namespace Tests\Feature\Billing;

use App\Enums\DocumentStatus;
use App\Enums\EmailStatus;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentView;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\Email\DocumentViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    private const CERT_URL = 'https://sns.eu-west-2.amazonaws.com/SimpleNotificationService-test.pem';

    private User $user;

    private Client $client;

    /** @var \OpenSSLAsymmetricKey */
    private $signingKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->withBusiness()->create();
        $this->actingAs($this->user);
        $this->client = Client::factory()->create(['email' => 'client@example.com']);
    }

    private function invoice(array $attributes = []): Document
    {
        $this->post('/invoices', [
            'client_id' => $this->client->id,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'items' => [['description' => 'Work', 'quantity' => '1', 'unit_price' => '100', 'tax_rate' => '20']],
        ])->assertSessionHasNoErrors();

        $invoice = Document::latest('id')->first();
        $invoice->forceFill($attributes)->save();

        return $invoice;
    }

    private function send(Document $invoice)
    {
        return $this->post("/invoices/{$invoice->id}/send", ['email' => 'client@example.com', 'message' => 'Please pay']);
    }

    public function test_sending_a_document_is_logged_with_the_mail_providers_message_id()
    {
        config(['mail.default' => 'array']);
        $invoice = $this->invoice();

        $this->send($invoice)->assertSessionHasNoErrors();

        $log = EmailLog::sole();
        $this->assertSame(EmailLog::KIND_DOCUMENT, $log->kind);
        $this->assertSame('client@example.com', $log->to_email);
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertSame($invoice->id, $log->document_id);
        $this->assertSame($this->client->id, $log->client_id);
        $this->assertSame($this->user->current_business_id, $log->business_id);
        $this->assertStringContainsString($invoice->number, $log->subject);
        $this->assertNotNull($log->provider_message_id);
        $this->assertNotNull($log->sent_at);
    }

    public function test_a_failed_send_is_logged_and_shown_and_the_document_stays_a_draft()
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $invoice = $this->invoice();

        $this->send($invoice)->assertSessionHasErrors('email');

        $this->assertSame(EmailStatus::Failed, EmailLog::sole()->status);
        $this->assertNotNull(EmailLog::sole()->status_detail);
        $this->assertSame(DocumentStatus::Draft, $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->sent_at);
    }

    public function test_reminders_and_statements_are_logged()
    {
        Mail::fake();
        $invoice = $this->invoice(['status' => DocumentStatus::Sent, 'due_date' => today()->subDay()]);

        $this->post("/clients/{$this->client->id}/statement/send", ['email' => 'accounts@example.com', 'message' => 'Hi'])
            ->assertSessionHasNoErrors();

        Auth::logout();
        $this->artisan('invoices:send-reminders')->assertSuccessful();

        $statement = EmailLog::withoutGlobalScopes()->where('kind', EmailLog::KIND_STATEMENT)->sole();
        $this->assertSame($this->client->id, $statement->client_id);
        $this->assertNull($statement->document_id);
        $this->assertSame('accounts@example.com', $statement->to_email);

        $reminder = EmailLog::withoutGlobalScopes()->where('kind', EmailLog::KIND_REMINDER)->sole();
        $this->assertSame($invoice->id, $reminder->document_id);
        $this->assertSame($invoice->business_id, $reminder->business_id);
    }

    public function test_the_invoice_and_client_pages_show_the_emails_and_views()
    {
        Mail::fake();
        $invoice = $this->invoice();
        $this->send($invoice);
        $this->viewAsClient($invoice);

        $this->get("/invoices/{$invoice->id}")->assertInertia(fn (Assert $page) => $page
            ->has('document.emails', 1)
            ->where('document.emails.0.status', 'sent')
            ->where('document.emails.0.kind', 'Invoice')
            ->where('document.views.count', 1)
            ->where('document.views.recent.0.device', 'Safari on iPhone')
        );

        $this->get("/clients/{$this->client->id}")->assertInertia(fn (Assert $page) => $page
            ->has('emails', 1)
            ->where('emails.0.document.number', $invoice->number)
            ->whereNot('documents.0.last_viewed_at', null)
        );

        $this->get('/invoices')->assertInertia(fn (Assert $page) => $page->whereNot('documents.data.0.last_viewed_at', null));
    }

    public function test_email_logs_are_private_to_their_business()
    {
        Mail::fake();
        $invoice = $this->invoice();
        $this->send($invoice);

        $other = User::factory()->withBusiness()->create();
        $this->actingAs($other);

        $this->assertSame(0, EmailLog::count());
    }

    private function viewAsClient(Document $invoice, string $agent = self::BROWSER, string $ip = '203.0.113.5'): void
    {
        Auth::logout();
        $this->withHeaders(['User-Agent' => $agent])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post("/d/{$invoice->public_token}/seen")
            ->assertNoContent();
        $this->actingAs($this->user);
    }

    public function test_client_views_are_counted_once_per_visit()
    {
        $invoice = $this->invoice();
        $edited = $invoice->updated_at;
        $this->travel(1)->minutes();

        $this->viewAsClient($invoice);
        $this->viewAsClient($invoice);
        $this->assertSame(1, $invoice->fresh()->view_count);

        // Another device, or the same one later, counts again.
        $this->viewAsClient($invoice, ip: '198.51.100.7');
        $this->travel(DocumentViews::REPEAT_MINUTES + 1)->minutes();
        $this->viewAsClient($invoice);

        $invoice->refresh();
        $this->assertSame(3, $invoice->view_count);
        $this->assertSame(3, DocumentView::count());
        $this->assertTrue($invoice->first_viewed_at->lt($invoice->last_viewed_at));
        $this->assertTrue($invoice->updated_at->eq($edited), 'Viewing does not count as editing.');
    }

    public function test_pdf_downloads_count_as_views()
    {
        $invoice = $this->invoice();
        Auth::logout();

        $this->withHeaders(['User-Agent' => self::BROWSER])->get("/d/{$invoice->public_token}/pdf")->assertOk();

        $this->assertSame(DocumentView::KIND_PDF, DocumentView::withoutGlobalScopes()->sole()->kind);
        $this->assertSame(1, $invoice->fresh()->view_count);
    }

    public function test_bots_and_the_business_itself_do_not_count_as_views()
    {
        $invoice = $this->invoice();

        // The business previewing its own client page.
        $this->withHeaders(['User-Agent' => self::BROWSER])->post("/d/{$invoice->public_token}/seen")->assertNoContent();

        $this->viewAsClient($invoice, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->viewAsClient($invoice, '');

        $this->assertSame(0, $invoice->fresh()->view_count);
        $this->assertSame(0, DocumentView::count());
    }

    public function test_unknown_documents_are_not_found()
    {
        Auth::logout();
        $this->withHeaders(['User-Agent' => self::BROWSER])->post('/d/nope/seen')->assertNotFound();
    }

    // Amazon SES reports through SNS.

    private function sesLog(): EmailLog
    {
        Mail::fake();
        $this->send($this->invoice());
        $log = EmailLog::sole();
        $log->forceFill(['provider_message_id' => 'ses-message-1'])->save();

        return $log;
    }

    /**
     * A message signed like SNS signs it, with a test certificate served from an SNS address.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function snsMessage(array $fields): array
    {
        if (! isset($this->signingKey)) {
            $this->signingKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $this->signingKey), null, $this->signingKey, 1);
            openssl_x509_export($certificate, $pem);
            Http::fake([self::CERT_URL => Http::response($pem), '*' => Http::response('ok')]);
        }

        $message = [
            'MessageId' => 'sns-1',
            'TopicArn' => 'arn:aws:sns:eu-west-2:123456789012:ses-events',
            'Timestamp' => now()->toIso8601ZuluString(),
            'SignatureVersion' => '2',
            'SigningCertURL' => self::CERT_URL,
            ...$fields,
        ];

        $keys = $message['Type'] === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

        $signed = '';
        foreach ($keys as $key) {
            if (isset($message[$key])) {
                $signed .= "{$key}\n{$message[$key]}\n";
            }
        }

        openssl_sign($signed, $signature, $this->signingKey, OPENSSL_ALGO_SHA256);

        return [...$message, 'Signature' => base64_encode($signature)];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function postSesEvent(array $event, array $override = [])
    {
        $message = $this->snsMessage(['Type' => 'Notification', 'Message' => json_encode($event)]);

        return $this->call('POST', '/ses/webhook', [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode([...$message, ...$override]));
    }

    public function test_ses_delivery_and_open_reports_update_the_log()
    {
        $log = $this->sesLog();

        $this->postSesEvent([
            'eventType' => 'Delivery',
            'mail' => ['messageId' => 'ses-message-1'],
            'delivery' => ['timestamp' => '2026-12-27T10:00:00.000Z'],
        ])->assertOk();

        $this->postSesEvent([
            'eventType' => 'Open',
            'mail' => ['messageId' => 'ses-message-1'],
            'open' => ['timestamp' => '2026-12-27T10:05:00.000Z'],
        ])->assertOk();

        $log->refresh();
        $this->assertSame(EmailStatus::Delivered, $log->status);
        $this->assertSame('2026-12-27 10:00:00', $log->delivered_at->toDateTimeString());
        $this->assertSame('2026-12-27 10:05:00', $log->opened_at->toDateTimeString());
    }

    public function test_ses_bounce_and_complaint_reports_update_the_log()
    {
        $log = $this->sesLog();

        // A temporary bounce is only a note; SES keeps trying.
        $this->postSesEvent([
            'notificationType' => 'Bounce',
            'mail' => ['messageId' => 'ses-message-1'],
            'bounce' => ['bounceType' => 'Transient', 'bouncedRecipients' => [['diagnosticCode' => 'mailbox full']]],
        ])->assertOk();
        $this->assertSame(EmailStatus::Sent, $log->fresh()->status);
        $this->assertStringContainsString('mailbox full', $log->fresh()->status_detail);

        $this->postSesEvent([
            'notificationType' => 'Bounce',
            'mail' => ['messageId' => 'ses-message-1'],
            'bounce' => ['bounceType' => 'Permanent', 'timestamp' => '2026-12-27T11:00:00Z', 'bouncedRecipients' => [['diagnosticCode' => '550 5.1.1 user unknown']]],
        ])->assertOk();

        $log->refresh();
        $this->assertSame(EmailStatus::Bounced, $log->status);
        $this->assertStringContainsString('user unknown', $log->status_detail);
        $this->assertNotNull($log->bounced_at);

        // A late delivery report doesn't hide the bounce.
        $this->postSesEvent(['eventType' => 'Delivery', 'mail' => ['messageId' => 'ses-message-1']]);
        $this->assertSame(EmailStatus::Bounced, $log->fresh()->status);

        $this->postSesEvent(['eventType' => 'Complaint', 'mail' => ['messageId' => 'ses-message-1']]);
        $this->assertSame(EmailStatus::Complained, $log->fresh()->status);
    }

    public function test_ses_reports_with_a_bad_signature_or_another_topic_are_refused()
    {
        $log = $this->sesLog();
        $event = ['eventType' => 'Bounce', 'mail' => ['messageId' => 'ses-message-1'], 'bounce' => ['bounceType' => 'Permanent']];

        $this->postSesEvent($event, ['Message' => json_encode([...$event, 'tampered' => true])])->assertForbidden();
        $this->postSesEvent($event, ['SigningCertURL' => 'https://evil.example.com/cert.pem'])->assertForbidden();

        config(['services.ses_webhook.topic_arn' => 'arn:aws:sns:eu-west-2:123456789012:something-else']);
        $this->postSesEvent($event)->assertForbidden();

        $this->assertSame(EmailStatus::Sent, $log->fresh()->status);
    }

    public function test_the_sns_subscription_is_confirmed()
    {
        $message = $this->snsMessage([
            'Type' => 'SubscriptionConfirmation',
            'Message' => 'You have chosen to subscribe',
            'Token' => 'token-1',
            'SubscribeURL' => 'https://sns.eu-west-2.amazonaws.com/?Action=ConfirmSubscription&Token=token-1',
        ]);

        $this->call('POST', '/ses/webhook', [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode($message))->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'Action=ConfirmSubscription'));
    }
}
