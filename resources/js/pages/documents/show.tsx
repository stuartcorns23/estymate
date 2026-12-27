import DocumentStatusBadge from '@/components/document-status-badge';
import { EmailLogList, formatDateTime } from '@/components/email-log';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatMoney, formatRate } from '@/lib/money';
import {
    type BreadcrumbItem,
    type Client,
    type DocumentStatus,
    type DocumentSummary,
    type DocumentTypeInfo,
    type EmailLogEntry,
    type Option,
    type SharedData,
} from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    Eye,
    FileMinus,
    FileOutput,
    Link as LinkIcon,
    Mail,
    Pencil,
    PoundSterling,
    Repeat,
    Trash2,
    Truck,
    Undo2,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Item {
    id: number;
    description: string;
    quantity: string;
    unit: string | null;
    unit_price: number;
    tax_rate: string;
    net_amount: number;
}

interface LinkedDocument {
    number: string;
    label: string;
    url: string;
    status: DocumentStatus;
    issue_date: string;
    total?: number;
}

interface DocumentDetail extends DocumentSummary {
    reference: string | null;
    po_number: string | null;
    notes: string | null;
    delivery_address: string | null;
    subtotal: number;
    tax_total: number;
    sent_at: string | null;
    client: Client & { deleted_at?: string | null };
    items: Item[];
    vat_breakdown: { rate: string; net: number; tax: number }[];
    source: { number: string; label: string; url: string; issue_date: string } | null;
    converted_to: { number: string; label: string; url: string } | null;
    is_editable: boolean;
    is_deletable: boolean;
    email_message: string;
    amount_paid: number;
    amount_credited: number;
    can_credit: boolean;
    credit_notes: LinkedDocument[];
    delivery_notes: LinkedDocument[];
    refund: { amount: number; refunded_on: string; method: string; reference: string | null } | null;
    refundable: number;
    balance_due: number;
    public_url: string;
    emails: EmailLogEntry[];
    views: {
        count: number;
        first_viewed_at: string | null;
        last_viewed_at: string | null;
        recent: { id: number; kind: 'page' | 'pdf'; device: string | null; viewed_at: string }[];
    };
    payments: { id: number; amount: number; paid_on: string; method: string; reference: string | null }[];
    repeat_schedule: { frequency: string; next_issue_date: string; is_active: boolean } | null;
}

interface ShowDocumentProps {
    type: DocumentTypeInfo;
    document: DocumentDetail;
    statuses: { value: DocumentStatus; label: string }[];
    paymentMethods: Option[];
    frequencies: Option[];
}

const today = () => new Date().toISOString().slice(0, 10);

function RecordPaymentDialog({ document, paymentMethods }: { document: DocumentDetail; paymentMethods: Option[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        amount: (document.balance_due / 100).toFixed(2),
        paid_on: today(),
        method: 'bank_transfer',
        reference: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('invoices.payments.store', document.id), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <PoundSterling /> Record payment
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Record a payment</DialogTitle>
                        <DialogDescription>
                            {formatMoney(document.balance_due, document.currency)} is still owed. The invoice is marked paid once it's covered.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="payment-amount">Amount (£)</Label>
                            <Input
                                id="payment-amount"
                                inputMode="decimal"
                                required
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                            />
                            <InputError message={errors.amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="payment-date">Date received</Label>
                            <Input
                                id="payment-date"
                                type="date"
                                required
                                max={today()}
                                value={data.paid_on}
                                onChange={(e) => setData('paid_on', e.target.value)}
                            />
                            <InputError message={errors.paid_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="payment-method">Method</Label>
                            <Select value={data.method} onValueChange={(value) => setData('method', value)}>
                                <SelectTrigger id="payment-method">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {paymentMethods.map((method) => (
                                        <SelectItem key={method.value} value={method.value}>
                                            {method.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.method} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="payment-reference">Reference</Label>
                            <Input id="payment-reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} />
                            <InputError message={errors.reference} />
                        </div>
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={processing}>Record payment</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RepeatDialog({ document, frequencies }: { document: DocumentDetail; frequencies: Option[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        frequency: 'monthly',
        next_issue_date: '',
        ends_on: '',
        auto_send: false as boolean,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('invoices.recurring.store', document.id));
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Repeat /> Repeat
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Repeat this invoice</DialogTitle>
                        <DialogDescription>
                            A new invoice with the same client, lines and notes is created on each date, with your usual payment terms.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="repeat-frequency">How often</Label>
                            <Select value={data.frequency} onValueChange={(value) => setData('frequency', value)}>
                                <SelectTrigger id="repeat-frequency">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {frequencies.map((frequency) => (
                                        <SelectItem key={frequency.value} value={frequency.value}>
                                            {frequency.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.frequency} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="repeat-start">First new invoice on</Label>
                            <Input
                                id="repeat-start"
                                type="date"
                                required
                                min={today()}
                                value={data.next_issue_date}
                                onChange={(e) => setData('next_issue_date', e.target.value)}
                            />
                            <InputError message={errors.next_issue_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="repeat-end">Stop after (optional)</Label>
                            <Input id="repeat-end" type="date" value={data.ends_on} onChange={(e) => setData('ends_on', e.target.value)} />
                            <InputError message={errors.ends_on} />
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <Checkbox
                            id="repeat-auto-send"
                            checked={data.auto_send}
                            onCheckedChange={(checked) => setData('auto_send', checked === true)}
                        />
                        <Label htmlFor="repeat-auto-send">Email each new invoice to the client automatically</Label>
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={processing}>Start repeating</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ConvertProFormaDialog({ document, paymentMethods }: { document: DocumentDetail; paymentMethods: Option[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        paid: true as boolean,
        amount: (document.total / 100).toFixed(2),
        paid_on: today(),
        method: 'bank_transfer',
        reference: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('proformas.convert', document.id), { preserveScroll: true });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <FileOutput /> Convert to invoice
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Convert to an invoice</DialogTitle>
                        <DialogDescription>
                            A new invoice is created with the same client and lines, and this pro-forma is marked as invoiced. The invoice counts
                            towards your income and VAT.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="flex items-center gap-3">
                        <Checkbox id="convert-paid" checked={data.paid} onCheckedChange={(checked) => setData('paid', checked === true)} />
                        <Label htmlFor="convert-paid">The client has paid. Issue the invoice now and record the payment on it</Label>
                    </div>

                    {data.paid ? (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="convert-amount">Amount (£)</Label>
                                <Input
                                    id="convert-amount"
                                    inputMode="decimal"
                                    required
                                    value={data.amount}
                                    onChange={(e) => setData('amount', e.target.value)}
                                />
                                <InputError message={errors.amount} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="convert-date">Date received</Label>
                                <Input
                                    id="convert-date"
                                    type="date"
                                    required
                                    max={today()}
                                    value={data.paid_on}
                                    onChange={(e) => setData('paid_on', e.target.value)}
                                />
                                <InputError message={errors.paid_on} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="convert-method">Method</Label>
                                <Select value={data.method} onValueChange={(value) => setData('method', value)}>
                                    <SelectTrigger id="convert-method">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {paymentMethods.map((method) => (
                                            <SelectItem key={method.value} value={method.value}>
                                                {method.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.method} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="convert-reference">Reference</Label>
                                <Input id="convert-reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} />
                                <InputError message={errors.reference} />
                            </div>
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-sm">You'll get a draft invoice to check before you send it.</p>
                    )}

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={processing}>{data.paid ? 'Create paid invoice' : 'Create draft invoice'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RefundDialog({ document, paymentMethods }: { document: DocumentDetail; paymentMethods: Option[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        amount: (document.refundable / 100).toFixed(2),
        refunded_on: today(),
        method: 'bank_transfer',
        reference: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('creditnotes.refund.store', document.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Undo2 /> Record refund
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Record a refund</DialogTitle>
                        <DialogDescription>
                            The client had already paid, so {formatMoney(document.refundable, document.currency)} is owed back to them. Record it once
                            you've paid it, and it comes off your income for that date.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="refund-amount">Amount (£)</Label>
                            <Input
                                id="refund-amount"
                                inputMode="decimal"
                                required
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                            />
                            <InputError message={errors.amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="refund-date">Date refunded</Label>
                            <Input
                                id="refund-date"
                                type="date"
                                required
                                max={today()}
                                value={data.refunded_on}
                                onChange={(e) => setData('refunded_on', e.target.value)}
                            />
                            <InputError message={errors.refunded_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="refund-method">Method</Label>
                            <Select value={data.method} onValueChange={(value) => setData('method', value)}>
                                <SelectTrigger id="refund-method">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {paymentMethods.map((method) => (
                                        <SelectItem key={method.value} value={method.value}>
                                            {method.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.method} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="refund-reference">Reference</Label>
                            <Input id="refund-reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} />
                            <InputError message={errors.reference} />
                        </div>
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={processing}>Record refund</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function LinkedDocuments({ title, documents, money }: { title: string; documents: LinkedDocument[]; money: (pence: number) => string }) {
    if (documents.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3">
            <h2 className="font-medium">{title}</h2>
            <ul className="divide-y rounded-lg border">
                {documents.map((linked) => (
                    <li key={linked.url} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span className="flex items-center gap-3">
                            <Link href={linked.url} className="font-medium underline">
                                {linked.number}
                            </Link>
                            <span className="text-muted-foreground">{formatDate(linked.issue_date)}</span>
                            <DocumentStatusBadge status={linked.status} />
                        </span>
                        {linked.total !== undefined && <span className="tabular-nums">{money(linked.total)}</span>}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function EmailsAndViews({ document }: { document: DocumentDetail }) {
    if (document.emails.length === 0 && document.views.count === 0) {
        return null;
    }

    return (
        <div className="grid gap-6 md:grid-cols-2">
            <section className="space-y-3">
                <h2 className="font-medium">Emails</h2>
                {document.emails.length > 0 ? (
                    <EmailLogList emails={document.emails} />
                ) : (
                    <p className="text-muted-foreground text-sm">No emails sent from Estymate yet.</p>
                )}
            </section>
            <section className="space-y-3">
                <h2 className="font-medium">Client views</h2>
                {document.views.count > 0 ? (
                    <>
                        <p className="text-muted-foreground text-sm">
                            Opened {document.views.count === 1 ? 'once' : `${document.views.count} times`}, first on{' '}
                            {formatDateTime(document.views.first_viewed_at)}.
                        </p>
                        <ul className="divide-y rounded-lg border">
                            {document.views.recent.map((view) => (
                                <li key={view.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                                    <span>
                                        {view.kind === 'pdf' ? 'Downloaded the PDF' : 'Viewed online'}
                                        {view.device && <span className="text-muted-foreground"> · {view.device}</span>}
                                    </span>
                                    <span className="text-muted-foreground text-xs">{formatDateTime(view.viewed_at)}</span>
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <p className="text-muted-foreground text-sm">The client hasn't opened the link in the email yet.</p>
                )}
            </section>
        </div>
    );
}

function SendDialog({ type, document }: { type: DocumentTypeInfo; document: DocumentDetail }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        email: document.client.email ?? '',
        message: document.email_message,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route(`${type.plural}.send`, document.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Mail /> {document.sent_at ? 'Send again' : 'Send'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            Email {type.label.toLowerCase()} {document.number}
                        </DialogTitle>
                        <DialogDescription>The PDF is attached. Replies go to your business email.</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="send-email">To</Label>
                        <Input id="send-email" type="email" required value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="send-message">Message</Label>
                        <Textarea id="send-message" rows={8} required value={data.message} onChange={(e) => setData('message', e.target.value)} />
                        <InputError message={errors.message} />
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={processing}>Send</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ShowDocument({ type, document, statuses, paymentMethods, frequencies }: ShowDocumentProps) {
    const { flash, errors } = usePage<SharedData & { flash?: { status?: string }; errors: Record<string, string | undefined> }>().props;
    const isInvoice = type.value === 'invoice';
    const isProForma = type.value === 'proforma';
    const isCreditNote = type.value === 'creditnote';
    const isDeliveryNote = type.value === 'deliverynote';
    const requestsPayment = type.requests_payment;
    const showsPrices = type.shows_prices;
    const label = type.label.toLowerCase();
    const money = (pence: number) => formatMoney(pence, document.currency);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: `${type.label}s`, href: `/${type.plural}` },
        { title: document.number, href: '#' },
    ];
    const canSend = !['void', 'invoiced'].includes(document.status);
    const canConvert = type.converts_to_invoice && !['invoiced', 'declined', 'void'].includes(document.status);
    const canRecordPayment = isInvoice && !['draft', 'void', 'paid'].includes(document.status);
    const canRepeat = isInvoice && document.status !== 'void' && !document.repeat_schedule;
    const canChangeStatus = document.status !== 'invoiced' && document.amount_paid === 0 && document.amount_credited === 0 && !document.refund;
    const canMakeDeliveryNote = type.makes_delivery_notes && document.status !== 'void';

    const [copied, setCopied] = useState(false);
    const copyLink = () => {
        navigator.clipboard?.writeText(document.public_url).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        });
    };

    const setStatus = (status: DocumentStatus) => {
        router.patch(route(`${type.plural}.status`, document.id), { status }, { preserveScroll: true });
    };

    const destroy = () => {
        if (confirm(`Delete ${label} ${document.number}?`)) {
            router.delete(route(`${type.plural}.destroy`, document.id));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${type.label} ${document.number}`} />

            <div className="max-w-5xl space-y-6 p-4">
                <PageHeader
                    title={`${type.label} ${document.number}`}
                    actions={
                        <>
                            {document.is_editable && (
                                <Button variant="outline" asChild>
                                    <Link href={route(`${type.plural}.edit`, document.id)}>
                                        <Pencil /> Edit
                                    </Link>
                                </Button>
                            )}
                            <Button variant="outline" onClick={copyLink}>
                                <LinkIcon /> {copied ? 'Copied' : 'Client link'}
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={route(`${type.plural}.pdf`, document.id)}>
                                    <Download /> PDF
                                </a>
                            </Button>
                            {canConvert && isProForma && <ConvertProFormaDialog document={document} paymentMethods={paymentMethods} />}
                            {canConvert && !isProForma && (
                                <Button variant="outline" onClick={() => router.post(route(`${type.plural}.convert`, document.id))}>
                                    <FileOutput /> Convert to invoice
                                </Button>
                            )}
                            {document.can_credit && (
                                <Button variant="outline" onClick={() => router.post(route('invoices.credit-note', document.id))}>
                                    <FileMinus /> Credit note
                                </Button>
                            )}
                            {canMakeDeliveryNote && (
                                <Button variant="outline" onClick={() => router.post(route(`${type.plural}.delivery-note`, document.id))}>
                                    <Truck /> Delivery note
                                </Button>
                            )}
                            {document.refundable > 0 && <RefundDialog document={document} paymentMethods={paymentMethods} />}
                            {canRepeat && <RepeatDialog document={document} frequencies={frequencies} />}
                            {canRecordPayment && <RecordPaymentDialog document={document} paymentMethods={paymentMethods} />}
                            {canChangeStatus && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline">
                                            Mark as <ChevronDown />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuLabel className="text-muted-foreground text-xs">Change status</DropdownMenuLabel>
                                        {statuses
                                            .filter((status) => status.value !== document.status)
                                            .map((status) => (
                                                <DropdownMenuItem key={status.value} onSelect={() => setStatus(status.value)}>
                                                    {status.label}
                                                </DropdownMenuItem>
                                            ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                            {canSend && <SendDialog type={type} document={document} />}
                        </>
                    }
                />

                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <DocumentStatusBadge status={document.status} overdue={document.is_overdue} />
                    {document.sent_at && (
                        <span className="text-muted-foreground">Last sent {new Date(document.sent_at).toLocaleString('en-GB')}</span>
                    )}
                    {document.views.count > 0 ? (
                        <span className="flex items-center gap-1 text-green-700 dark:text-green-400">
                            <Eye className="size-4" /> Viewed by client {formatDateTime(document.views.last_viewed_at)}
                        </span>
                    ) : (
                        document.sent_at && <span className="text-muted-foreground">Not viewed by the client yet</span>
                    )}
                    {document.emails[0] && ['bounced', 'failed', 'complained'].includes(document.emails[0].status) && (
                        <span className="text-destructive">Last email {document.emails[0].status_label.toLowerCase()}, see Emails below</span>
                    )}
                    {document.source && (
                        <span className="text-muted-foreground">
                            {isCreditNote ? 'Credits' : 'Created from'}{' '}
                            <Link href={document.source.url} className="underline">
                                {document.source.label} {document.source.number}
                            </Link>
                        </span>
                    )}
                    {document.converted_to && (
                        <span className="text-muted-foreground">
                            Converted to{' '}
                            <Link href={document.converted_to.url} className="underline">
                                {document.converted_to.label} {document.converted_to.number}
                            </Link>
                        </span>
                    )}
                    {document.repeat_schedule && (
                        <span className="text-muted-foreground">
                            Repeats {document.repeat_schedule.frequency.toLowerCase()}
                            {document.repeat_schedule.is_active
                                ? `, next on ${formatDate(document.repeat_schedule.next_issue_date)}`
                                : ' (paused)'} ·{' '}
                            <Link href={route('recurring-invoices.index')} className="underline">
                                Manage
                            </Link>
                        </span>
                    )}
                    {flash?.status && <span className="text-green-700 dark:text-green-400">{flash.status}</span>}
                    {errors.status && <span className="text-destructive">{errors.status}</span>}
                </div>

                {isProForma && document.status !== 'invoiced' && (
                    <p className="text-muted-foreground rounded-lg border border-dashed p-4 text-sm">
                        A pro-forma isn't a VAT invoice, so it isn't counted in your income, VAT or tax return figures. Once the client pays or the
                        work is done, convert it into an invoice.
                    </p>
                )}

                {isCreditNote && document.status === 'draft' && (
                    <p className="text-muted-foreground rounded-lg border border-dashed p-4 text-sm">
                        This credit note is a draft, so it doesn't count yet. Send it to the client, or mark it as sent, to take it off the invoice's
                        balance and your income and VAT.
                    </p>
                )}

                {document.refund && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-4 text-sm">
                        <span>
                            Refunded <span className="font-medium tabular-nums">{money(document.refund.amount)}</span>{' '}
                            <span className="text-muted-foreground">
                                on {formatDate(document.refund.refunded_on)} by {document.refund.method.toLowerCase()}
                                {document.refund.reference && ` (${document.refund.reference})`}
                            </span>
                        </span>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                confirm('Remove this refund?') &&
                                router.delete(route('creditnotes.refund.destroy', document.id), { preserveScroll: true })
                            }
                        >
                            Remove
                        </Button>
                    </div>
                )}

                <div className="bg-card space-y-8 rounded-xl border p-6 shadow-xs">
                    <div className="grid gap-6 sm:grid-cols-2">
                        <div className="text-sm">
                            <p className="text-muted-foreground mb-1 text-xs tracking-wide uppercase">
                                {requestsPayment || isCreditNote ? 'Bill to' : isDeliveryNote ? 'Customer' : 'Prepared for'}
                            </p>
                            <p className="font-medium">
                                {document.client.deleted_at ? (
                                    document.client.name
                                ) : (
                                    <Link href={route('clients.show', document.client.id)} className="hover:underline">
                                        {document.client.name}
                                    </Link>
                                )}
                            </p>
                            {[
                                document.client.contact_name,
                                document.client.address_line_1,
                                document.client.address_line_2,
                                document.client.city,
                                document.client.county,
                                document.client.postcode,
                            ]
                                .filter(Boolean)
                                .map((line, i) => (
                                    <p key={i}>{line}</p>
                                ))}
                            {document.delivery_address && (
                                <>
                                    <p className="text-muted-foreground mt-4 mb-1 text-xs tracking-wide uppercase">Deliver to</p>
                                    <p className="whitespace-pre-line">{document.delivery_address}</p>
                                </>
                            )}
                        </div>
                        <dl className="grid grid-cols-2 gap-y-1 text-sm sm:justify-self-end">
                            <dt className="text-muted-foreground">{isDeliveryNote ? 'Delivery date' : 'Date'}</dt>
                            <dd className="text-right">{formatDate(document.issue_date)}</dd>
                            {isCreditNote && document.source && (
                                <>
                                    <dt className="text-muted-foreground">Invoice date</dt>
                                    <dd className="text-right">{formatDate(document.source.issue_date)}</dd>
                                </>
                            )}
                            {document.due_date && (
                                <>
                                    <dt className="text-muted-foreground">{requestsPayment ? 'Due' : 'Valid until'}</dt>
                                    <dd className="text-right">{formatDate(document.due_date)}</dd>
                                </>
                            )}
                            {document.po_number && (
                                <>
                                    <dt className="text-muted-foreground">PO number</dt>
                                    <dd className="text-right">{document.po_number}</dd>
                                </>
                            )}
                            {document.reference && (
                                <>
                                    <dt className="text-muted-foreground">Reference</dt>
                                    <dd className="text-right">{document.reference}</dd>
                                </>
                            )}
                        </dl>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground border-b text-left text-xs tracking-wide uppercase">
                                <tr>
                                    <th className="py-2 pr-4 font-medium">Description</th>
                                    <th className={`py-2 text-right font-medium ${showsPrices ? 'pr-4' : ''}`}>Qty</th>
                                    {showsPrices && (
                                        <>
                                            <th className="hidden py-2 pr-4 text-right font-medium sm:table-cell">Price</th>
                                            <th className="hidden py-2 pr-4 text-right font-medium sm:table-cell">VAT</th>
                                            <th className="py-2 text-right font-medium">Amount</th>
                                        </>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {document.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="py-3 pr-4 whitespace-pre-line">{item.description}</td>
                                        <td className={`py-3 text-right whitespace-nowrap tabular-nums ${showsPrices ? 'pr-4' : ''}`}>
                                            {Number(item.quantity)} {item.unit}
                                        </td>
                                        {showsPrices && (
                                            <>
                                                <td className="hidden py-3 pr-4 text-right tabular-nums sm:table-cell">{money(item.unit_price)}</td>
                                                <td className="hidden py-3 pr-4 text-right tabular-nums sm:table-cell">
                                                    {formatRate(item.tax_rate)}
                                                </td>
                                                <td className="py-3 text-right tabular-nums">{money(item.net_amount)}</td>
                                            </>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {showsPrices && (
                        <dl className="ml-auto grid w-full max-w-xs grid-cols-2 gap-y-1 text-sm">
                            <dt className="text-muted-foreground">Subtotal</dt>
                            <dd className="text-right tabular-nums">{money(document.subtotal)}</dd>
                            {document.vat_breakdown.map((vat) => (
                                <div key={vat.rate} className="contents">
                                    <dt className="text-muted-foreground">VAT {formatRate(vat.rate)}</dt>
                                    <dd className="text-right tabular-nums">{money(vat.tax)}</dd>
                                </div>
                            ))}
                            <dt className="border-t pt-2 font-semibold">{isCreditNote ? 'Total credit' : 'Total'}</dt>
                            <dd className="border-t pt-2 text-right font-semibold tabular-nums">{money(document.total)}</dd>
                            {isInvoice && (document.amount_paid > 0 || document.amount_credited > 0) && (
                                <>
                                    {document.amount_paid > 0 && (
                                        <>
                                            <dt className="text-muted-foreground">Paid</dt>
                                            <dd className="text-right tabular-nums">−{money(document.amount_paid)}</dd>
                                        </>
                                    )}
                                    {document.amount_credited > 0 && (
                                        <>
                                            <dt className="text-muted-foreground">Credited</dt>
                                            <dd className="text-right tabular-nums">−{money(document.amount_credited)}</dd>
                                        </>
                                    )}
                                    <dt className="font-semibold">Balance due</dt>
                                    <dd className="text-right font-semibold tabular-nums">{money(document.balance_due)}</dd>
                                </>
                            )}
                        </dl>
                    )}

                    {document.notes && <p className="text-muted-foreground text-sm whitespace-pre-line">{document.notes}</p>}
                </div>

                {document.payments.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="font-medium">Payments</h2>
                        <ul className="divide-y rounded-lg border">
                            {document.payments.map((payment) => (
                                <li key={payment.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                                    <span>
                                        <span className="font-medium tabular-nums">{money(payment.amount)}</span>{' '}
                                        <span className="text-muted-foreground">
                                            on {formatDate(payment.paid_on)} by {payment.method.toLowerCase()}
                                            {payment.reference && ` (${payment.reference})`}
                                        </span>
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            confirm('Remove this payment?') &&
                                            router.delete(route('invoices.payments.destroy', [document.id, payment.id]), { preserveScroll: true })
                                        }
                                    >
                                        Remove
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <EmailsAndViews document={document} />

                <LinkedDocuments title="Credit notes" documents={document.credit_notes} money={money} />
                <LinkedDocuments title="Delivery notes" documents={document.delivery_notes} money={money} />

                {document.is_deletable && (
                    <Button variant="ghost" className="text-destructive" onClick={destroy}>
                        <Trash2 /> Delete draft
                    </Button>
                )}
            </div>
        </AppLayout>
    );
}
