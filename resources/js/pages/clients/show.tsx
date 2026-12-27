import DocumentStatusBadge from '@/components/document-status-badge';
import { EmailLogList, ViewedIcon } from '@/components/email-log';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Client, type DocumentStatus, type EmailLogEntry, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Download, Eye, FileText, Mail, Pencil, Plus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

type DocumentKind = 'invoice' | 'estimate' | 'proforma' | 'creditnote' | 'deliverynote';

interface ClientDocument {
    id: number;
    type: DocumentKind;
    number: string;
    status: DocumentStatus;
    is_overdue: boolean;
    issue_date: string;
    due_date: string | null;
    total: number | null;
    balance_due: number | null;
    currency: string;
    url: string;
    last_viewed_at: string | null;
}

interface ClientPayment {
    id: number;
    amount: number;
    paid_on: string;
    method: string | null;
    reference: string | null;
    invoice_number: string;
    invoice_url: string;
}

interface AccountEntry {
    date: string;
    kind: 'invoice' | 'payment' | 'credit' | 'refund';
    description: string;
    number: string | null;
    debit: number;
    credit: number;
    balance: number;
    url: string | null;
}

interface ClientShowProps {
    client: Client;
    currency: string;
    summary: { balance: number; overdue: number; unpaid_invoices: number; invoiced: number; paid: number; last_payment: string | null };
    documents: ClientDocument[];
    payments: ClientPayment[];
    account: AccountEntry[];
    emails: EmailLogEntry[];
    statement: { tax_year_start: string; email: string; message: string };
}

const documentTabs: { type: DocumentKind; label: string }[] = [
    { type: 'invoice', label: 'Invoices' },
    { type: 'estimate', label: 'Estimates' },
    { type: 'proforma', label: 'Pro-formas' },
    { type: 'creditnote', label: 'Credit notes' },
    { type: 'deliverynote', label: 'Delivery notes' },
];

type Tab = 'account' | DocumentKind | 'payments' | 'emails';

const today = () => new Date().toISOString().slice(0, 10);

function yearAgo() {
    const date = new Date();
    date.setFullYear(date.getFullYear() - 1);
    date.setDate(date.getDate() + 1);
    return date.toISOString().slice(0, 10);
}

function StatementDialog({ client, statement }: { client: Client; statement: ClientShowProps['statement'] }) {
    const [open, setOpen] = useState(false);
    const [period, setPeriod] = useState<'all' | 'tax_year' | 'year' | 'custom'>('all');
    const { data, setData, post, processing, errors, transform } = useForm({
        from: '',
        to: today(),
        email: statement.email,
        message: statement.message,
    });

    const choosePeriod = (value: typeof period) => {
        setPeriod(value);
        if (value === 'all') {
            setData((current) => ({ ...current, from: '', to: today() }));
        } else if (value === 'tax_year') {
            setData((current) => ({ ...current, from: statement.tax_year_start, to: today() }));
        } else if (value === 'year') {
            setData((current) => ({ ...current, from: yearAgo(), to: today() }));
        }
    };

    const range = { ...(data.from ? { from: data.from } : {}), to: data.to };
    const pdfUrl = (inline: boolean) => route('clients.statement', { client: client.id, ...range, ...(inline ? { inline: 1 } : {}) });

    transform((form) => ({ ...form, from: form.from || null }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('clients.statement.send', client.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <FileText /> Statement
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Statement for {client.name}</DialogTitle>
                        <DialogDescription>
                            Invoices, payments and credit notes with a running balance, in your invoice design. Anything before the start date is
                            brought forward as the opening balance.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="statement-period">Period</Label>
                        <Select value={period} onValueChange={(value) => choosePeriod(value as typeof period)}>
                            <SelectTrigger id="statement-period">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All transactions</SelectItem>
                                <SelectItem value="tax_year">This tax year</SelectItem>
                                <SelectItem value="year">Last 12 months</SelectItem>
                                <SelectItem value="custom">Choose dates</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="statement-from">From</Label>
                            <Input
                                id="statement-from"
                                type="date"
                                value={data.from}
                                placeholder="Start"
                                onChange={(e) => {
                                    setPeriod('custom');
                                    setData('from', e.target.value);
                                }}
                            />
                            <InputError message={errors.from} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="statement-to">To</Label>
                            <Input
                                id="statement-to"
                                type="date"
                                required
                                value={data.to}
                                onChange={(e) => {
                                    setPeriod('custom');
                                    setData('to', e.target.value);
                                }}
                            />
                            <InputError message={errors.to} />
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a href={pdfUrl(true)} target="_blank" rel="noreferrer">
                                <Eye /> Preview
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={pdfUrl(false)}>
                                <Download /> Download PDF
                            </a>
                        </Button>
                    </div>

                    <div className="space-y-4 border-t pt-4">
                        <div className="grid gap-2">
                            <Label htmlFor="statement-email">Email to</Label>
                            <Input id="statement-email" type="email" required value={data.email} onChange={(e) => setData('email', e.target.value)} />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="statement-message">Message</Label>
                            <Textarea
                                id="statement-message"
                                rows={7}
                                required
                                value={data.message}
                                onChange={(e) => setData('message', e.target.value)}
                            />
                            <InputError message={errors.message} />
                        </div>
                        <div className="flex justify-end">
                            <Button disabled={processing}>
                                <Mail /> Email statement
                            </Button>
                        </div>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Stat({ label, value, hint, alert = false }: { label: string; value: string; hint?: string; alert?: boolean }) {
    return (
        <div className="bg-card rounded-xl border p-4 shadow-xs">
            <p className="text-muted-foreground text-xs tracking-wide uppercase">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums">{value}</p>
            {hint && <p className={cn('mt-0.5 text-xs', alert ? 'text-red-600 dark:text-red-400' : 'text-muted-foreground')}>{hint}</p>}
        </div>
    );
}

function Empty({ children }: { children: string }) {
    return <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">{children}</div>;
}

export default function ClientShow({ client, currency, summary, documents, payments, account, emails, statement }: ClientShowProps) {
    const { flash } = usePage<SharedData & { flash?: { status?: string } }>().props;
    const [tab, setTab] = useState<Tab>('account');
    const money = (pence: number) => formatMoney(pence, currency);
    const signed = (pence: number) => (pence < 0 ? `-${money(-pence)}` : money(pence));

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clients', href: '/clients' },
        { title: client.name, href: '#' },
    ];

    const address = [client.address_line_1, client.address_line_2, client.city, client.county, client.postcode].filter(Boolean);
    const counts: Record<Tab, number> = {
        account: account.length,
        payments: payments.length,
        emails: emails.length,
        ...(Object.fromEntries(documentTabs.map(({ type }) => [type, documents.filter((document) => document.type === type).length])) as Record<
            DocumentKind,
            number
        >),
    };
    const tabs: { value: Tab; label: string }[] = [
        { value: 'account', label: 'Account' },
        ...documentTabs.map(({ type, label }) => ({ value: type as Tab, label })),
        { value: 'payments', label: 'Payments' },
        { value: 'emails', label: 'Emails' },
    ];
    const shownDocuments = documents.filter((document) => document.type === tab);
    const tabLabel = documentTabs.find(({ type }) => type === tab)?.label.toLowerCase();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={client.name} />

            <div className="max-w-6xl space-y-6 p-4">
                <PageHeader
                    title={client.name}
                    description={[client.contact_name, client.email].filter(Boolean).join(' · ') || undefined}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={route('clients.edit', client.id)}>
                                    <Pencil /> Edit
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={route('invoices.create', { client_id: client.id })}>
                                    <Plus /> New invoice
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={route('estimates.create', { client_id: client.id })}>
                                    <Plus /> New estimate
                                </Link>
                            </Button>
                            <StatementDialog client={client} statement={statement} />
                        </>
                    }
                />

                {flash?.status && (
                    <p className="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-100">
                        {flash.status}
                    </p>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Stat
                        label={summary.balance < 0 ? 'In credit' : 'Balance owed'}
                        value={money(Math.abs(summary.balance))}
                        hint={summary.overdue > 0 ? `${money(summary.overdue)} overdue` : summary.balance > 0 ? 'Nothing overdue' : undefined}
                        alert={summary.overdue > 0}
                    />
                    <Stat label="Unpaid invoices" value={String(summary.unpaid_invoices)} />
                    <Stat label="Invoiced" value={money(summary.invoiced)} hint="All time, after credit notes" />
                    <Stat
                        label="Paid"
                        value={money(summary.paid)}
                        hint={summary.last_payment ? `Last payment ${formatDate(summary.last_payment)}` : 'No payments yet'}
                    />
                </div>

                <div className="grid gap-6 lg:grid-cols-[18rem_1fr]">
                    <div className="bg-card h-fit space-y-4 rounded-xl border p-5 text-sm shadow-xs">
                        <h2 className="font-semibold">Details</h2>
                        <dl className="space-y-3">
                            {[
                                ['Contact', client.contact_name],
                                ['Email', client.email],
                                ['Phone', client.phone],
                                ['Address', address.length ? address.join('\n') : null],
                                ['VAT number', client.vat_number],
                                ['Default PO', client.default_po_number],
                                ['Private notes', client.notes],
                            ]
                                .filter(([, value]) => value)
                                .map(([label, value]) => (
                                    <div key={label}>
                                        <dt className="text-muted-foreground text-xs">{label}</dt>
                                        <dd className="break-words whitespace-pre-line">
                                            {label === 'Email' ? (
                                                <a href={`mailto:${value}`} className="hover:underline">
                                                    {value}
                                                </a>
                                            ) : (
                                                value
                                            )}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                    </div>

                    <div className="min-w-0 space-y-4">
                        <div className="flex flex-wrap gap-1 border-b">
                            {tabs.map(({ value, label }) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => setTab(value)}
                                    className={cn(
                                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                                        tab === value
                                            ? 'border-primary text-foreground'
                                            : 'text-muted-foreground hover:text-foreground border-transparent',
                                    )}
                                >
                                    {label} <span className="text-muted-foreground ml-0.5 text-xs tabular-nums">{counts[value]}</span>
                                </button>
                            ))}
                        </div>

                        {tab === 'account' &&
                            (account.length === 0 ? (
                                <Empty>No issued invoices, payments or credit notes yet.</Empty>
                            ) : (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-muted-foreground text-left">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">Date</th>
                                                <th className="px-4 py-2 font-medium">Details</th>
                                                <th className="px-4 py-2 text-right font-medium">Charges</th>
                                                <th className="px-4 py-2 text-right font-medium">Credits</th>
                                                <th className="px-4 py-2 text-right font-medium">Balance</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {account.map((entry, i) => (
                                                <tr key={i} className="hover:bg-muted/30">
                                                    <td className="px-4 py-3 whitespace-nowrap">{formatDate(entry.date)}</td>
                                                    <td className="px-4 py-3">
                                                        {entry.description}{' '}
                                                        {entry.number &&
                                                            (entry.url ? (
                                                                <Link href={entry.url} className="font-medium hover:underline">
                                                                    {entry.number}
                                                                </Link>
                                                            ) : (
                                                                entry.number
                                                            ))}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">{entry.debit ? money(entry.debit) : ''}</td>
                                                    <td className="px-4 py-3 text-right tabular-nums">{entry.credit ? money(entry.credit) : ''}</td>
                                                    <td className="px-4 py-3 text-right font-medium tabular-nums">{signed(entry.balance)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ))}

                        {tab === 'emails' &&
                            (emails.length === 0 ? (
                                <Empty>No emails sent to this client from Estymate yet.</Empty>
                            ) : (
                                <EmailLogList emails={emails} showDocument />
                            ))}

                        {tab !== 'account' &&
                            tab !== 'payments' &&
                            tab !== 'emails' &&
                            (shownDocuments.length === 0 ? (
                                <Empty>{`No ${tabLabel} for this client yet.`}</Empty>
                            ) : (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-muted-foreground text-left">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">Number</th>
                                                <th className="px-4 py-2 font-medium">Status</th>
                                                <th className="px-4 py-2 font-medium">Date</th>
                                                <th className="hidden px-4 py-2 font-medium sm:table-cell">
                                                    {tab === 'estimate' ? 'Valid until' : tab === 'invoice' || tab === 'proforma' ? 'Due' : ''}
                                                </th>
                                                <th className="px-4 py-2 text-right font-medium">{tab === 'deliverynote' ? '' : 'Total'}</th>
                                                {(tab === 'invoice' || tab === 'proforma') && (
                                                    <th className="px-4 py-2 text-right font-medium">Owed</th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {shownDocuments.map((document) => (
                                                <tr key={document.id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-3">
                                                        <Link href={document.url} className="font-medium hover:underline">
                                                            {document.number}
                                                        </Link>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <span className="flex items-center gap-2">
                                                            <DocumentStatusBadge status={document.status} overdue={document.is_overdue} />
                                                            <ViewedIcon at={document.last_viewed_at} />
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">{formatDate(document.issue_date)}</td>
                                                    <td className="hidden px-4 py-3 whitespace-nowrap sm:table-cell">
                                                        {formatDate(document.due_date)}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {document.total !== null ? formatMoney(document.total, document.currency) : ''}
                                                    </td>
                                                    {(tab === 'invoice' || tab === 'proforma') && (
                                                        <td className="px-4 py-3 text-right tabular-nums">
                                                            {document.balance_due && !['draft', 'void', 'invoiced'].includes(document.status)
                                                                ? formatMoney(document.balance_due, document.currency)
                                                                : ''}
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ))}

                        {tab === 'payments' &&
                            (payments.length === 0 ? (
                                <Empty>No payments from this client yet.</Empty>
                            ) : (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-muted-foreground text-left">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">Date</th>
                                                <th className="px-4 py-2 font-medium">Invoice</th>
                                                <th className="hidden px-4 py-2 font-medium sm:table-cell">Method</th>
                                                <th className="hidden px-4 py-2 font-medium md:table-cell">Reference</th>
                                                <th className="px-4 py-2 text-right font-medium">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {payments.map((payment) => (
                                                <tr key={payment.id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-3 whitespace-nowrap">{formatDate(payment.paid_on)}</td>
                                                    <td className="px-4 py-3">
                                                        <Link href={payment.invoice_url} className="font-medium hover:underline">
                                                            {payment.invoice_number}
                                                        </Link>
                                                    </td>
                                                    <td className="hidden px-4 py-3 sm:table-cell">{payment.method}</td>
                                                    <td className="text-muted-foreground hidden px-4 py-3 md:table-cell">{payment.reference}</td>
                                                    <td className="px-4 py-3 text-right tabular-nums">{money(payment.amount)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ))}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
