<?php

namespace Tests\Feature\Billing;

use App\Enums\DocumentType;
use App\Mail\StatementMail;
use App\Models\Client;
use App\Models\Document;
use App\Models\User;
use App\Support\ClientStatement;
use App\Support\StatementPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientStatementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-13');
        $this->user = User::factory()->withBusiness()->create();
        $this->actingAs($this->user);
        $this->client = Client::factory()->create(['name' => 'Acme Ltd', 'email' => 'accounts@acme.test', 'contact_name' => 'Jo']);
    }

    /**
     * A document for £100 + 20% VAT per unit, moved to the given status.
     */
    private function document(DocumentType $type, string $date, string $status = 'sent', string $quantity = '1', ?Client $client = null): Document
    {
        $this->post("/{$type->plural()}", [
            'client_id' => ($client ?? $this->client)->id,
            'issue_date' => $date,
            'due_date' => $type->hasDueDate() ? date('Y-m-d', strtotime($date.' +30 days')) : null,
            'items' => [['description' => 'Work', 'quantity' => $quantity, 'unit_price' => '100.00', 'tax_rate' => '20.00']],
        ])->assertSessionHasNoErrors();

        $document = Document::ofType($type)->latest('id')->first();

        if ($status !== 'draft') {
            $this->patch("/{$type->plural()}/{$document->id}/status", ['status' => $status])->assertSessionHasNoErrors();
        }

        return $document->fresh();
    }

    private function pay(Document $invoice, string $amount, string $date): void
    {
        $this->post("/invoices/{$invoice->id}/payments", [
            'amount' => $amount, 'paid_on' => $date, 'method' => 'bank_transfer', 'reference' => 'BACS',
        ])->assertSessionHasNoErrors();
    }

    /**
     * Issue a credit note for one £120 unit of the invoice.
     */
    private function credit(Document $invoice, string $date): Document
    {
        $this->post("/invoices/{$invoice->id}/credit-note")->assertRedirect();
        $creditNote = Document::ofType(DocumentType::CreditNote)->latest('id')->first();
        $this->put("/creditnotes/{$creditNote->id}", [
            'client_id' => $invoice->client_id,
            'issue_date' => $date,
            'items' => [['description' => 'Work', 'quantity' => '1', 'unit_price' => '100.00', 'tax_rate' => '20.00']],
        ])->assertSessionHasNoErrors();
        $this->patch("/creditnotes/{$creditNote->id}/status", ['status' => 'sent'])->assertSessionHasNoErrors();

        return $creditNote->fresh();
    }

    public function test_the_statement_lists_invoices_payments_and_credits_with_a_running_balance()
    {
        $first = $this->document(DocumentType::Invoice, '2026-10-01', quantity: '5');   // £600
        $second = $this->document(DocumentType::Invoice, '2026-11-20');                  // £120, due 20 December
        $this->pay($first, '200.00', '2026-10-15');
        $this->credit($first, '2026-11-10');                                              // -£120

        // None of these are money the client owes.
        $this->document(DocumentType::Invoice, '2026-11-05', 'draft');
        $this->document(DocumentType::Invoice, '2026-11-06', 'void');
        $this->document(DocumentType::ProForma, '2026-11-07');
        $this->document(DocumentType::Estimate, '2026-11-08');
        $this->document(DocumentType::Invoice, '2026-11-09', client: Client::factory()->create());

        $statement = ClientStatement::for($this->client);

        $this->assertSame(
            [['invoice', 60000, 60000], ['payment', -20000, 40000], ['credit', -12000, 28000], ['invoice', 12000, 40000]],
            array_map(fn ($entry) => [$entry['kind'], $entry['debit'] - $entry['credit'], $entry['balance']], $statement->entries),
        );
        $this->assertSame(0, $statement->openingBalance);
        $this->assertSame(40000, $statement->closingBalance);
        $this->assertSame([$first->number => 28000, $second->number => 12000], collect($statement->outstanding)->pluck('balance', 'number')->all());
        // The first invoice was due on 31 October.
        $this->assertSame(28000, $statement->overdue());
    }

    public function test_a_date_range_brings_earlier_lines_forward_as_the_opening_balance()
    {
        $first = $this->document(DocumentType::Invoice, '2026-09-01', quantity: '5');   // £600
        $this->pay($first, '100.00', '2026-09-20');
        $second = $this->document(DocumentType::Invoice, '2026-11-01');                  // £120
        $this->travelTo('2026-12-21');
        $this->pay($second, '120.00', '2026-12-20');                                      // after the statement date

        $statement = ClientStatement::for($this->client, '2026-10-01', '2026-11-30');

        $this->assertSame(50000, $statement->openingBalance);
        $this->assertCount(1, $statement->entries);
        $this->assertSame(62000, $statement->closingBalance);
        $this->assertSame(12000, $statement->invoiced);
        $this->assertSame(0, $statement->paid);
        $this->assertSame('1 Oct 2026 to 30 Nov 2026', $statement->periodLabel());
    }

    public function test_a_refund_on_a_credit_note_puts_the_balance_back_to_nothing()
    {
        $invoice = $this->document(DocumentType::Invoice, '2026-11-01');
        $this->pay($invoice, '120.00', '2026-11-02');
        $creditNote = $this->credit($invoice, '2026-11-03');

        $this->assertSame(-12000, ClientStatement::for($this->client)->closingBalance);

        $this->post("/creditnotes/{$creditNote->id}/refund", [
            'amount' => '120.00', 'refunded_on' => '2026-11-04', 'method' => 'bank_transfer',
        ])->assertSessionHasNoErrors();

        $statement = ClientStatement::for($this->client);
        $this->assertSame('refund', $statement->entries[3]['kind']);
        $this->assertSame(0, $statement->closingBalance);
        $this->assertSame([], $statement->outstanding);
    }

    public function test_the_client_page_shows_everything_for_the_client()
    {
        $invoice = $this->document(DocumentType::Invoice, '2026-11-01', quantity: '2');
        $this->pay($invoice, '40.00', '2026-11-02');
        $this->document(DocumentType::Estimate, '2026-11-03', 'draft');
        $this->document(DocumentType::ProForma, '2026-11-04');
        $this->document(DocumentType::Invoice, '2026-11-05', client: Client::factory()->create());

        $this->get("/clients/{$this->client->id}")->assertInertia(fn (Assert $page) => $page
            ->component('clients/show')
            ->where('client.id', $this->client->id)
            ->where('summary.balance', 20000)
            ->where('summary.unpaid_invoices', 1)
            ->where('summary.invoiced', 24000)
            ->where('summary.paid', 4000)
            ->where('summary.last_payment', '2026-11-02')
            ->has('documents', 3)
            ->where('documents.0.type', 'proforma')
            ->has('payments', 1)
            ->where('payments.0.invoice_number', $invoice->number)
            ->has('account', 2)
            ->where('account.0.kind', 'payment')
            ->where('statement.email', 'accounts@acme.test'));
    }

    public function test_the_statement_downloads_as_a_pdf()
    {
        $this->document(DocumentType::Invoice, '2026-11-01');

        $this->get("/clients/{$this->client->id}/statement?from=2026-11-01&to=2026-12-13")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="Statement Acme Ltd 2026-12-13.pdf"');

        $html = StatementPdf::html(ClientStatement::for($this->client));
        $this->assertStringContainsString('STATEMENT', $html);
        $this->assertStringContainsString('Acme Ltd', $html);
        $this->assertStringContainsString('£120.00', $html);

        $this->get("/clients/{$this->client->id}/statement?from=2026-12-01&to=2026-11-01")->assertSessionHasErrors('to');
    }

    public function test_the_statement_can_be_emailed_to_the_client()
    {
        Mail::fake();
        $this->document(DocumentType::Invoice, '2026-11-01');

        $this->post("/clients/{$this->client->id}/statement/send", [
            'from' => '2026-11-01',
            'to' => '2026-12-13',
            'email' => 'accounts@acme.test',
            'message' => "Hello Jo,\n\nYour statement is attached.",
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Statement sent to accounts@acme.test.');

        Mail::assertSent(StatementMail::class, function (StatementMail $mail) {
            $attachment = $mail->attachments()[0];
            $this->assertSame('Statement Acme Ltd 2026-12-13.pdf', $attachment->as);
            $this->assertStringStartsWith('%PDF', $attachment->attachWith(fn ($path) => null, fn ($data) => $data()));
            $mail->assertSeeInHtml('Balance due');
            $mail->assertSeeInHtml('£120.00');

            return $mail->hasTo('accounts@acme.test') && $mail->statement->from?->toDateString() === '2026-11-01';
        });
    }

    public function test_another_business_cannot_see_or_send_the_clients_statement()
    {
        Mail::fake();
        $this->actingAs(User::factory()->withBusiness()->create());

        $this->get("/clients/{$this->client->id}")->assertNotFound();
        $this->get("/clients/{$this->client->id}/statement")->assertNotFound();
        $this->post("/clients/{$this->client->id}/statement/send", ['email' => 'x@example.com', 'message' => 'Hi'])->assertNotFound();
        Mail::assertNothingSent();
    }
}
