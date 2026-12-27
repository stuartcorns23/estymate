<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Mail\InvoiceReminderMail;
use App\Models\Document;
use App\Models\EmailLog;
use App\Support\Email\ClientMailer;
use Illuminate\Console\Command;
use Throwable;

class SendInvoiceReminders extends Command
{
    /**
     * Reminders go out the day after the due date, then weekly, up to this many.
     */
    public const MAX_REMINDERS = 3;

    public const DAYS_BETWEEN_REMINDERS = 7;

    protected $signature = 'invoices:send-reminders';

    protected $description = 'Email clients about overdue invoices';

    public function handle(): int
    {
        $sent = 0;

        Document::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('type', DocumentType::Invoice)
            ->where('status', DocumentStatus::Sent)
            ->whereDate('due_date', '<', today())
            ->where('reminders_sent', '<', self::MAX_REMINDERS)
            ->where(fn ($query) => $query
                ->whereNull('last_reminder_at')
                ->orWhere('last_reminder_at', '<=', now()->subDays(self::DAYS_BETWEEN_REMINDERS)))
            ->whereHas('business', fn ($query) => $query->where('send_reminders', true))
            ->whereHas('client', fn ($query) => $query->withoutGlobalScopes()->whereNotNull('email'))
            ->with(['business', 'client', 'items'])
            ->each(function (Document $invoice) use (&$sent) {
                try {
                    ClientMailer::send($invoice->client->email, new InvoiceReminderMail($invoice), EmailLog::KIND_REMINDER, $invoice);
                } catch (Throwable $e) {
                    // It's in the email log as failed; try again on the next run.
                    report($e);
                    $this->error("Could not send a reminder for invoice {$invoice->number}.");

                    return;
                }

                $invoice->reminders_sent++;
                $invoice->last_reminder_at = now();
                $invoice->save();
                $sent++;
            });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
