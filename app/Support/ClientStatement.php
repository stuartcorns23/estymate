<?php

namespace App\Support;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Client;
use App\Models\Document;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A client's account: every issued invoice, payment, issued credit note and refund in date order,
 * with a running balance. What the client owes goes up with invoices and refunds, and down with
 * payments and credit notes.
 *
 * Drafts and void documents never count. Nor do estimates, pro-formas or delivery notes, which
 * don't ask for money the client owes yet.
 */
class ClientStatement
{
    /** Invoices in these statuses have been issued to the client. */
    private const ISSUED_INVOICE = [DocumentStatus::Sent, DocumentStatus::Paid, DocumentStatus::Credited];

    /**
     * @param  list<array{date: CarbonImmutable, kind: string, description: string, number: ?string, debit: int, credit: int, balance: int, document_id: ?int, document_type: ?string}>  $entries
     * @param  list<array{id: int, number: string, issue_date: CarbonImmutable, due_date: ?CarbonImmutable, total: int, balance: int, days_overdue: int}>  $outstanding
     */
    public function __construct(
        public readonly Client $client,
        public readonly ?CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $currency,
        public readonly int $openingBalance,
        public readonly array $entries,
        public readonly int $closingBalance,
        public readonly array $outstanding,
        public readonly int $invoiced,
        public readonly int $paid,
        public readonly int $credited,
        public readonly int $refunded,
    ) {}

    /**
     * The statement for everything up to $to, with the lines from $from onwards listed and anything
     * earlier brought forward as the opening balance. Without $from, the whole history is listed.
     */
    public static function for(Client $client, CarbonInterface|string|null $from = null, CarbonInterface|string|null $to = null): self
    {
        $to = CarbonImmutable::parse($to ?? today())->startOfDay();
        $from = $from ? CarbonImmutable::parse($from)->startOfDay() : null;

        $invoices = Document::query()
            ->where('client_id', $client->id)
            ->where('type', DocumentType::Invoice)
            ->whereIn('status', self::ISSUED_INVOICE)
            ->whereDate('issue_date', '<=', $to)
            ->get();

        $payments = Payment::query()
            ->whereIn('document_id', $invoices->modelKeys())
            ->whereDate('paid_on', '<=', $to)
            ->get();

        $creditNotes = Document::query()
            ->where('client_id', $client->id)
            ->where('type', DocumentType::CreditNote)
            ->where('status', DocumentStatus::Sent)
            ->whereDate('issue_date', '<=', $to)
            ->with('source:id,number')
            ->get();

        $numbers = $invoices->pluck('number', 'id');

        // Sorted by date, then invoices before money against them on the same day.
        $lines = collect()
            ->concat($invoices->map(fn (Document $invoice) => [
                'date' => CarbonImmutable::parse($invoice->issue_date), 'order' => 0, 'id' => $invoice->id,
                'kind' => 'invoice', 'description' => 'Invoice', 'number' => $invoice->number,
                'debit' => $invoice->total, 'credit' => 0,
                'document_id' => $invoice->id, 'document_type' => DocumentType::Invoice->value,
            ]))
            ->concat($payments->map(fn (Payment $payment) => [
                'date' => CarbonImmutable::parse($payment->paid_on), 'order' => 1, 'id' => $payment->id,
                'kind' => 'payment',
                'description' => 'Payment'.($payment->method ? ' by '.lcfirst($payment->method->label()) : '')
                    .($payment->reference ? " ({$payment->reference})" : ''),
                'number' => $numbers[$payment->document_id] ?? null,
                'debit' => 0, 'credit' => $payment->amount,
                'document_id' => $payment->document_id, 'document_type' => DocumentType::Invoice->value,
            ]))
            ->concat($creditNotes->map(fn (Document $creditNote) => [
                'date' => CarbonImmutable::parse($creditNote->issue_date), 'order' => 2, 'id' => $creditNote->id,
                'kind' => 'credit',
                'description' => 'Credit note'.($creditNote->source ? " against {$creditNote->source->number}" : ''),
                'number' => $creditNote->number,
                'debit' => 0, 'credit' => $creditNote->total,
                'document_id' => $creditNote->id, 'document_type' => DocumentType::CreditNote->value,
            ]))
            ->concat($creditNotes
                ->filter(fn (Document $creditNote) => $creditNote->refund_amount > 0 && $creditNote->refunded_on && $creditNote->refunded_on->lte($to))
                ->map(fn (Document $creditNote) => [
                    'date' => CarbonImmutable::parse($creditNote->refunded_on), 'order' => 3, 'id' => $creditNote->id,
                    'kind' => 'refund', 'description' => 'Refund paid to you', 'number' => $creditNote->number,
                    'debit' => $creditNote->refund_amount, 'credit' => 0,
                    'document_id' => $creditNote->id, 'document_type' => DocumentType::CreditNote->value,
                ]))
            ->sortBy([
                fn ($a, $b) => $a['date'] <=> $b['date'],
                fn ($a, $b) => $a['order'] <=> $b['order'],
                fn ($a, $b) => $a['id'] <=> $b['id'],
            ])
            ->values();

        [$earlier, $listed] = $lines->partition(fn (array $line) => $from && $line['date']->lt($from));

        $opening = (int) $earlier->sum(fn (array $line) => $line['debit'] - $line['credit']);
        $balance = $opening;
        $entries = $listed->map(function (array $line) use (&$balance) {
            $balance += $line['debit'] - $line['credit'];
            unset($line['order'], $line['id']);

            return [...$line, 'balance' => $balance];
        })->values()->all();

        $sum = fn (string $kind, string $column) => (int) $listed->where('kind', $kind)->sum($column);

        return new self(
            client: $client,
            from: $from,
            to: $to,
            currency: $client->business?->currency ?? 'GBP',
            openingBalance: $opening,
            entries: $entries,
            closingBalance: $balance,
            outstanding: self::outstanding($invoices, $payments, $creditNotes, $to),
            invoiced: $sum('invoice', 'debit'),
            paid: $sum('payment', 'credit'),
            credited: $sum('credit', 'credit'),
            refunded: $sum('refund', 'debit'),
        );
    }

    /**
     * Invoices with money still owed on them at the statement date, oldest first.
     *
     * @param  Collection<int, Document>  $invoices
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, Document>  $creditNotes
     * @return list<array{id: int, number: string, issue_date: CarbonImmutable, due_date: ?CarbonImmutable, total: int, balance: int, days_overdue: int}>
     */
    private static function outstanding(Collection $invoices, Collection $payments, Collection $creditNotes, CarbonImmutable $to): array
    {
        $paid = $payments->groupBy('document_id')->map(fn ($group) => (int) $group->sum('amount'));
        $credited = $creditNotes->groupBy('source_document_id')->map(fn ($group) => (int) $group->sum('total'));

        return $invoices
            ->map(function (Document $invoice) use ($paid, $credited, $to) {
                $due = $invoice->due_date ? CarbonImmutable::parse($invoice->due_date) : null;

                return [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'issue_date' => CarbonImmutable::parse($invoice->issue_date),
                    'due_date' => $due,
                    'total' => $invoice->total,
                    'balance' => max(0, $invoice->total - ($paid[$invoice->id] ?? 0) - ($credited[$invoice->id] ?? 0)),
                    'days_overdue' => $due && $due->lt($to) ? (int) $due->diffInDays($to) : 0,
                ];
            })
            ->filter(fn (array $invoice) => $invoice['balance'] > 0)
            ->sortBy([['issue_date', 'asc'], ['id', 'asc']])
            ->values()
            ->all();
    }

    /**
     * The part of what's owed that is past its due date.
     */
    public function overdue(): int
    {
        return (int) collect($this->outstanding)->where('days_overdue', '>', 0)->sum('balance');
    }

    /**
     * The period covered, like "1 Apr 2026 to 13 Dec 2026", or "Up to 13 Dec 2026" for the whole history.
     */
    public function periodLabel(): string
    {
        return $this->from
            ? $this->from->format('j M Y').' to '.$this->to->format('j M Y')
            : 'Up to '.$this->to->format('j M Y');
    }

    public function filename(): string
    {
        $name = trim(preg_replace('/[^A-Za-z0-9 &\-]+/', '', $this->client->name) ?: 'Client');

        return "Statement {$name} {$this->to->format('Y-m-d')}.pdf";
    }

    public function money(int $pence): string
    {
        return Money::format($pence, $this->currency);
    }
}
