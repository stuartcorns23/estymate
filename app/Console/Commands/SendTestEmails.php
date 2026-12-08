<?php

namespace App\Console\Commands;

use App\Enums\BusinessRole;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Http\Controllers\DocumentActionController;
use App\Mail\DocumentMail;
use App\Mail\InvoiceReminderMail;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\User;
use App\Notifications\BusinessInvitationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a sample of every email the app sends to one address, to check the mail settings and
 * how each email looks.
 *
 * Safe to run on the live site: the sample business, client and documents are built in memory and
 * never saved, and as a safety net everything runs inside a database transaction that is rolled back.
 * With --business, that business's details, logo and document design are read but not changed.
 */
class SendTestEmails extends Command
{
    protected $signature = 'mail:test
        {email? : The address to send the test emails to}
        {--only=* : Send only these emails, e.g. --only=invoice --only=reminder (see --list)}
        {--business= : Use this business\'s details, logo and design (its id) instead of a sample business}
        {--list : List the emails that can be sent}';

    protected $description = 'Send test copies of the app\'s emails to an address, with sample data that is never saved';

    /**
     * Every email the command can send, by the name used with --only.
     *
     * @var array<string, string>
     */
    public const EMAILS = [
        'plain' => 'A short plain message, to check the mail settings work',
        'estimate' => 'Estimate sent to a client, with the PDF attached',
        'invoice' => 'Invoice sent to a client, with the PDF attached',
        'proforma' => 'Pro-forma invoice sent to a client, with the PDF attached',
        'creditnote' => 'Credit note sent to a client, with the PDF attached',
        'deliverynote' => 'Delivery note sent to a client, with the PDF attached',
        'reminder' => 'Overdue invoice reminder, with the PDF attached',
        'invitation' => 'Invitation to join a business team',
        'password-reset' => 'Password reset link (the link in it will not work)',
    ];

    public function handle(): int
    {
        if ($this->option('list')) {
            $this->table(['Name', 'Email'], collect(self::EMAILS)->map(fn ($description, $name) => [$name, $description])->values());

            return self::SUCCESS;
        }

        $only = collect($this->option('only'))
            ->flatMap(fn (string $value) => explode(',', $value))
            ->map(fn (string $value) => strtolower(trim($value)))
            ->filter()
            ->unique()
            ->values();

        if ($unknown = $only->diff(array_keys(self::EMAILS))->implode(', ')) {
            $this->components->error("Unknown email: {$unknown}. Run with --list to see the names.");

            return self::FAILURE;
        }

        $email = $this->argument('email') ?? $this->ask('Which email address should the test emails go to?', config('mail.from.address'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error("\"{$email}\" is not a valid email address.");

            return self::FAILURE;
        }

        $business = $this->business();

        if (! $business) {
            $this->components->error("There is no business with id {$this->option('business')}.");

            return self::FAILURE;
        }

        $this->showSettings($email, $business);

        $failures = 0;

        // A safety net: nothing here should write to the database, but if anything does it is undone.
        DB::beginTransaction();

        try {
            foreach ($only->isEmpty() ? array_keys(self::EMAILS) : $only->all() as $name) {
                try {
                    $this->send($name, $email, $business);
                    $this->components->twoColumnDetail($name, '<fg=green;options=bold>SENT</>');
                } catch (Throwable $e) {
                    $failures++;
                    $this->components->twoColumnDetail($name, '<fg=red;options=bold>FAILED</>');
                    $this->line('  <fg=red>'.$e->getMessage().'</>');
                }
            }
        } finally {
            DB::rollBack();
        }

        $this->newLine();

        if ($failures) {
            $this->components->error("{$failures} email(s) could not be sent. Check the MAIL_ settings in .env.");

            return self::FAILURE;
        }

        $this->components->info(in_array(config('mail.default'), ['log', 'array'], true)
            ? 'Done. The mailer is "'.config('mail.default').'", so the emails were written to the log, not delivered.'
            : "Done. Check the inbox for {$email}, and its spam folder.");

        return self::SUCCESS;
    }

    private function showSettings(string $email, Business $business): void
    {
        $mailer = (string) config('mail.default');

        $this->components->info('Mail settings');
        $this->components->twoColumnDetail('Mailer', $mailer);
        if ($host = config("mail.mailers.{$mailer}.host")) {
            $this->components->twoColumnDetail('Host', $host.':'.config("mail.mailers.{$mailer}.port"));
        }
        $this->components->twoColumnDetail('From', config('mail.from.name').' <'.config('mail.from.address').'>');
        $this->components->twoColumnDetail('To', $email);
        $this->components->twoColumnDetail('Business', $business->exists ? "{$business->name} (id {$business->id}, read only)" : "{$business->name} (sample)");

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->components->warn("MAIL_MAILER is \"{$mailer}\", so nothing will actually be delivered.");
        }

        $this->newLine();
    }

    private function send(string $name, string $email, Business $business): void
    {
        match ($name) {
            'plain' => Mail::raw(implode("\n", [
                'This is a test email from '.config('app.name').' ('.config('app.url').').',
                '',
                'If you can read this, the mail settings are working.',
                '',
                'Sent '.now()->timezone('Europe/London')->format('j F Y, H:i:s T').' with the "'.config('mail.default').'" mailer.',
            ]), fn ($message) => $message->to($email)->subject('Test email from '.config('app.name'))),

            'estimate', 'invoice', 'proforma', 'creditnote', 'deliverynote' => Mail::to($email)->send(new DocumentMail(
                $document = $this->sampleDocument($business, DocumentType::from($name)),
                DocumentActionController::defaultMessage($document),
            )),

            'reminder' => Mail::to($email)->send(new InvoiceReminderMail($this->sampleDocument($business, DocumentType::Invoice, overdue: true))),

            'invitation' => Notification::route('mail', $email)->notify(new BusinessInvitationNotification(
                (new BusinessInvitation)
                    ->forceFill(['email' => $email, 'role' => BusinessRole::Member, 'token' => 'test-'.Str::random(40)])
                    ->setRelation('business', $business),
            )),

            'password-reset' => (new User)->forceFill(['name' => 'Test user', 'email' => $email])
                ->notify(new ResetPassword('test-'.Str::random(40))),
        };
    }

    /**
     * The real business when --business is given (read only), otherwise a sample one that is never saved.
     */
    private function business(): ?Business
    {
        if ($id = $this->option('business')) {
            return Business::query()->find($id);
        }

        return (new Business)->forceFill([
            'name' => 'Sample Business Ltd',
            'email' => config('mail.from.address'),
            'phone' => '01632 960000',
            'website' => 'https://example.com',
            'contact_name' => 'Sam Sample',
            'address_line_1' => '1 Sample Street',
            'city' => 'London',
            'postcode' => 'SW1A 1AA',
            'country' => 'United Kingdom',
            'currency' => 'GBP',
            'estimate_prefix' => 'EST-',
            'invoice_prefix' => 'INV-',
            'proforma_prefix' => 'PF-',
            'creditnote_prefix' => 'CN-',
            'deliverynote_prefix' => 'DN-',
            'bank_name' => 'Sample Bank',
            'bank_account_name' => 'Sample Business Ltd',
            'bank_sort_code' => '00-00-00',
            'bank_account_number' => '00000000',
            'stripe_charges_enabled' => false,
            'document_footer_details' => true,
        ]);
    }

    /**
     * A document of the given type with a sample client and lines, built in memory and never saved.
     */
    private function sampleDocument(Business $business, DocumentType $type, bool $overdue = false): Document
    {
        $client = (new Client)->forceFill([
            'name' => 'Sample Client Ltd',
            'contact_name' => 'Alex Example',
            'email' => 'client@example.com',
            'address_line_1' => '2 Example Road',
            'city' => 'Manchester',
            'postcode' => 'M1 1AA',
            'country' => 'United Kingdom',
        ]);

        $items = collect([
            ['Website design', 1, 75000, '20.00', 'item'],
            ['Hosting (12 months)', 12, 1500, '20.00', 'month'],
            ['Printed brochures', 250, 40, '0.00', 'each'],
        ])->map(fn (array $line, int $index) => (new DocumentItem)->forceFill([
            'position' => $index + 1,
            'description' => $line[0],
            'quantity' => $line[1],
            'unit' => $line[4],
            'unit_price' => $line[2],
            'tax_rate' => $line[3],
            ...DocumentItem::amountsFor($line[1], $line[2], $line[3]),
        ]));

        $subtotal = (int) $items->sum('net_amount');
        $taxTotal = (int) $items->sum('tax_amount');
        $issueDate = $overdue ? today()->subDays(44) : today();

        $document = (new Document)->forceFill([
            'type' => $type,
            'status' => DocumentStatus::Sent,
            'number' => $business->documentPrefix($type).'TEST-0001',
            'issue_date' => $issueDate,
            'due_date' => $type->hasDueDate() ? $issueDate->copy()->addDays(30) : null,
            'reference' => 'Test email',
            'notes' => 'This is a test document with sample data. It was not saved.',
            'currency' => $business->currency ?: 'GBP',
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => $subtotal + $taxTotal,
            'amount_paid' => 0,
            'amount_credited' => 0,
            // Set so publicUrl() never saves one. The link leads to a "not found" page.
            'public_token' => 'test-'.Str::random(40),
            'delivery_address' => $type === DocumentType::DeliveryNote ? "2 Example Road\nManchester\nM1 1AA" : null,
        ]);

        $source = $type === DocumentType::CreditNote
            ? (new Document)->forceFill([
                'type' => DocumentType::Invoice,
                'number' => $business->documentPrefix(DocumentType::Invoice).'TEST-0000',
                'issue_date' => today()->subDays(14),
            ])
            : null;

        return $document
            ->setRelation('business', $business)
            ->setRelation('client', $client)
            ->setRelation('items', $items)
            ->setRelation('source', $source);
    }
}
