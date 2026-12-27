<?php

namespace App\Http\Controllers;

use App\Mail\StatementMail;
use App\Models\Client;
use App\Models\EmailLog;
use App\Support\ClientStatement;
use App\Support\Email\ClientMailer;
use App\Support\StatementPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Statements of account: a client's invoices, payments and credits with a running balance, as a
 * PDF to download or email to them.
 */
class ClientStatementController extends Controller
{
    /**
     * Download the statement, or show it in the browser with ?inline=1. Optional ?from= and ?to= dates.
     */
    public function pdf(Request $request, Client $client): Response
    {
        $statement = $this->statement($request, $client);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response(StatementPdf::render($statement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$statement->filename().'"',
        ]);
    }

    /**
     * Email the statement to the client with the PDF attached.
     */
    public function send(Request $request, Client $client): RedirectResponse
    {
        $statement = $this->statement($request, $client);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        try {
            ClientMailer::send($validated['email'], new StatementMail($statement, $validated['message']), EmailLog::KIND_STATEMENT, client: $client);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['email' => 'The email could not be sent. Please check the address and try again.']);
        }

        return back()->with('status', "Statement sent to {$validated['email']}.");
    }

    /**
     * The default email message for a statement.
     */
    public static function defaultMessage(Client $client): string
    {
        $greeting = $client->contact_name ? "Hello {$client->contact_name}," : 'Hello,';

        return implode("\n", [
            $greeting,
            '',
            'Please find attached your statement of account, showing your invoices, payments and credits, and the balance outstanding.',
            '',
            'If anything on it doesn\'t match your records, just reply to this email.',
            '',
            'Thank you,',
            $client->business->name,
        ]);
    }

    private function statement(Request $request, Client $client): ClientStatement
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return ClientStatement::for($client, $validated['from'] ?? null, $validated['to'] ?? null);
    }
}
