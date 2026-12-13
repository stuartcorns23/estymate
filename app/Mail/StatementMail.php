<?php

namespace App\Mail;

use App\Support\ClientStatement;
use App\Support\EmailBrand;
use App\Support\StatementPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A client's statement of account, in the business's colours, with the statement PDF attached.
 */
class StatementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ClientStatement $statement, public string $body) {}

    public function envelope(): Envelope
    {
        $business = $this->statement->client->business;

        return new Envelope(
            replyTo: $business->email ? [new Address($business->email, $business->name)] : [],
            subject: "Statement of account from {$business->name}",
        );
    }

    public function content(): Content
    {
        $statement = $this->statement;
        $balance = $statement->closingBalance;

        $details = [
            ['Statement date', $statement->to->format('j F Y')],
            ['Period', $statement->from ? $statement->from->format('j F Y').' to '.$statement->to->format('j F Y') : 'All transactions'],
        ];
        $outstanding = count($statement->outstanding);
        if ($outstanding > 0) {
            $details[] = ['Unpaid invoices', (string) $outstanding];
        }

        $overdue = $statement->overdue();

        return new Content(
            view: 'mail.statement-html',
            text: 'mail.document',
            with: [
                'brand' => EmailBrand::forBusiness($statement->client->business),
                'preheader' => 'Statement of account · '.($balance < 0 ? 'In credit ' : 'Balance due ').$statement->money(abs($balance)),
                'summary' => [
                    'title' => 'Statement of account',
                    'amountLabel' => $balance < 0 ? 'In credit' : 'Balance due',
                    'amount' => $statement->money(abs($balance)),
                    'details' => $details,
                    'badge' => $overdue > 0 ? $statement->money($overdue).' overdue' : ($balance <= 0 ? 'Nothing owed' : null),
                    'badgeIsAlert' => $overdue > 0,
                ],
                'paragraphs' => EmailBrand::paragraphs($this->body),
                'attachmentName' => $statement->filename(),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => StatementPdf::render($this->statement), $this->statement->filename())
                ->withMime('application/pdf'),
        ];
    }
}
