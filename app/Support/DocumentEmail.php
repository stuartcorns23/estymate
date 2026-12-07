<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Models\Document;

/**
 * The view data for an email about a document (an invoice sent to a client, or a reminder):
 * the business's branding, a summary card with the amount and dates, a button to view it online,
 * and the message itself.
 */
class DocumentEmail
{
    /**
     * @return array<string, mixed>
     */
    public static function data(Document $document, string $body, bool $reminder = false): array
    {
        $document->loadMissing(['business', 'client']);

        $type = $document->type;
        $label = $type->label();
        $money = fn (int $pence) => Money::format($pence, $document->currency);
        $url = $document->publicUrl();
        $balance = $document->balanceDue();

        $amountLabel = null;
        $amount = null;
        if ($type->showsPrices()) {
            [$amountLabel, $amount] = match (true) {
                $reminder => ['Amount outstanding', $money($balance)],
                $type === DocumentType::CreditNote => ['Amount credited', $money($document->total)],
                $type->requestsPayment() && $balance > 0 => ['Amount due', $money($balance)],
                default => ['Total', $money($document->total)],
            };
        }

        $details = [];
        if ($document->issue_date) {
            $details[] = ['Date', $document->issue_date->format('j F Y')];
        }
        if ($document->due_date && $type->hasDueDate()) {
            $details[] = [$type->requestsPayment() ? 'Due' : 'Valid until', $document->due_date->format('j F Y')];
        }
        if ($type === DocumentType::CreditNote && $document->source) {
            $details[] = ['Credits invoice', $document->source->number];
        }
        if ($document->po_number) {
            $details[] = ['Your PO', $document->po_number];
        }

        $badge = null;
        if ($reminder && $document->due_date) {
            $days = (int) $document->due_date->copy()->startOfDay()->diffInDays(today(), true);
            $badge = $days > 0 ? 'Overdue by '.$days.' '.($days === 1 ? 'day' : 'days') : 'Overdue';
        } elseif ($type->requestsPayment() && $document->total > 0 && $balance <= 0) {
            $badge = 'Paid';
        }

        $payable = $type === DocumentType::Invoice && $document->business->stripe_charges_enabled && $balance > 0;
        $noun = strtolower($label);

        return [
            'brand' => EmailBrand::forBusiness($document->business),
            'preheader' => $amount
                ? "{$label} {$document->number} · {$amountLabel} {$amount}"
                : "{$label} {$document->number} from {$document->business->name}",
            'summary' => [
                'title' => "{$label} {$document->number}",
                'amountLabel' => $amountLabel,
                'amount' => $amount,
                'details' => $details,
                'badge' => $badge,
                'badgeIsAlert' => $reminder,
            ],
            'button' => ['label' => $payable ? "View and pay {$noun}" : "View {$noun}", 'url' => $url],
            'paragraphs' => EmailBrand::paragraphs($body, [$url]),
            'attachmentName' => DocumentPdf::filename($document),
        ];
    }
}
