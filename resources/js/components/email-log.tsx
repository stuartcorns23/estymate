import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { type EmailLogEntry, type EmailStatus } from '@/types';
import { Link } from '@inertiajs/react';
import { Eye } from 'lucide-react';

const styles: Record<EmailStatus, string> = {
    sent: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    delivered: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200',
    bounced: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    complained: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
};

const explanations: Record<EmailStatus, string> = {
    sent: 'Accepted by our mail service and on its way.',
    delivered: "The client's mail server confirmed it received the email.",
    bounced: "The client's mail server refused the email.",
    complained: 'The client marked the email as spam.',
    failed: 'The email could not be sent.',
};

/** A date and time such as "27 Dec 2026, 14:03". */
export function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function EmailStatusBadge({ status, label }: { status: EmailStatus; label: string }) {
    return (
        <Badge className={cn('border-transparent', styles[status])} title={explanations[status]}>
            {label}
        </Badge>
    );
}

/**
 * The emails sent to a client, newest first, with what the mail service reported back about each.
 */
export function EmailLogList({ emails, showDocument = false }: { emails: EmailLogEntry[]; showDocument?: boolean }) {
    return (
        <ul className="divide-y rounded-lg border">
            {emails.map((email) => (
                <li key={email.id} className="space-y-1 px-4 py-3 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">{email.kind}</span>
                            {showDocument && email.document && (
                                <Link href={email.document.url} className="font-medium hover:underline">
                                    {email.document.number}
                                </Link>
                            )}
                            <span className="text-muted-foreground">to {email.to}</span>
                        </span>
                        <EmailStatusBadge status={email.status} label={email.status_label} />
                    </div>
                    <div className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
                        <span>Sent {formatDateTime(email.sent_at)}</span>
                        {email.delivered_at && <span>Delivered {formatDateTime(email.delivered_at)}</span>}
                        {email.opened_at && <span>Email opened {formatDateTime(email.opened_at)}</span>}
                    </div>
                    {email.status_detail && (
                        <p
                            className={cn(
                                'text-xs',
                                ['bounced', 'failed', 'complained'].includes(email.status) ? 'text-destructive' : 'text-muted-foreground',
                            )}
                        >
                            {email.status_detail}
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

/** A small eye shown on a document the client has opened, with the time on hover. */
export function ViewedIcon({ at }: { at: string | null }) {
    if (!at) {
        return null;
    }

    const label = `Viewed by client ${formatDateTime(at)}`;

    return (
        <span title={label} className="text-green-700 dark:text-green-400">
            <Eye className="size-4" aria-label={label} />
        </span>
    );
}
