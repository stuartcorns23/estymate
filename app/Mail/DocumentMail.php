<?php

namespace App\Mail;

use App\Models\Document;
use App\Support\DocumentEmail;
use App\Support\DocumentPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DocumentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Document $document, public string $body) {}

    public function envelope(): Envelope
    {
        $business = $this->document->business;

        return new Envelope(
            replyTo: $business->email ? [new Address($business->email, $business->name)] : [],
            subject: "{$this->document->type->label()} {$this->document->number} from {$business->name}"
                .($this->document->po_number ? " (PO {$this->document->po_number})" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.document-html',
            text: 'mail.document',
            with: DocumentEmail::data($this->document, $this->body),
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => DocumentPdf::render($this->document), DocumentPdf::filename($this->document))
                ->withMime('application/pdf'),
        ];
    }
}
