<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientRequest;
use App\Models\Client;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Support\ClientStatement;
use App\Tax\TaxYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        return Inertia::render('clients/index', [
            'clients' => Client::query()
                ->when($search, fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")))
                ->withCount('documents')
                ->orderBy('name')
                ->paginate(25)
                ->withQueryString(),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        $request->user()->currentBusiness->ensureWithinLimit('clients');

        return Inertia::render('clients/form', ['client' => null]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $request->user()->currentBusiness->ensureWithinLimit('clients');

        Client::create($request->validated());

        return to_route('clients.index');
    }

    /**
     * Everything about one client: their details, what they owe, every document and payment, and
     * their account with a running balance.
     */
    public function show(Client $client): Response
    {
        $statement = ClientStatement::for($client);

        $documents = $client->documents()
            ->latest('issue_date')
            ->latest('id')
            ->get()
            ->map(fn (Document $document) => [
                'id' => $document->id,
                'type' => $document->type->value,
                'number' => $document->number,
                'status' => $document->status->value,
                'is_overdue' => $document->isOverdue(),
                'issue_date' => $document->issue_date->toDateString(),
                'due_date' => $document->due_date?->toDateString(),
                'total' => $document->type->showsPrices() ? $document->total : null,
                'balance_due' => $document->type->requestsPayment() ? $document->balanceDue() : null,
                'currency' => $document->currency,
                'url' => route("{$document->type->plural()}.show", $document),
                'last_viewed_at' => $document->last_viewed_at?->toIso8601String(),
            ]);

        $payments = Payment::query()
            ->whereHas('document', fn ($query) => $query->where('client_id', $client->id))
            ->with('document:id,type,number')
            ->latest('paid_on')
            ->latest('id')
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'paid_on' => $payment->paid_on->toDateString(),
                'method' => $payment->method?->label(),
                'reference' => $payment->reference,
                'invoice_number' => $payment->document->number,
                'invoice_url' => route('invoices.show', $payment->document_id),
            ]);

        return Inertia::render('clients/show', [
            'client' => $client,
            'currency' => $statement->currency,
            'summary' => [
                'balance' => $statement->closingBalance,
                'overdue' => $statement->overdue(),
                'unpaid_invoices' => count($statement->outstanding),
                'invoiced' => $statement->invoiced - $statement->credited,
                'paid' => $statement->paid - $statement->refunded,
                'last_payment' => $payments->first()['paid_on'] ?? null,
            ],
            'documents' => $documents,
            'payments' => $payments,
            'emails' => EmailLog::where('client_id', $client->id)
                ->with('document')
                ->latest('id')
                ->limit(50)
                ->get()
                ->map->toListItem(),
            'account' => collect($statement->entries)->map(fn (array $entry) => [
                ...$entry,
                'date' => $entry['date']->toDateString(),
                'url' => $entry['document_id'] ? route("{$entry['document_type']}s.show", $entry['document_id']) : null,
            ])->reverse()->values(),
            'statement' => [
                'tax_year_start' => TaxYear::current()->start()->toDateString(),
                'email' => $client->email ?? '',
                'message' => ClientStatementController::defaultMessage($client),
            ],
        ]);
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('clients/form', ['client' => $client]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        return to_route('clients.show', $client);
    }

    public function destroy(Client $client): RedirectResponse
    {
        // Soft deleted, so existing estimates and invoices keep their client details.
        $client->delete();

        return to_route('clients.index');
    }
}
