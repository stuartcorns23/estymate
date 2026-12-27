import DocumentStatusBadge from '@/components/document-status-badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney, formatRate } from '@/lib/money';
import { type DocumentStatus } from '@/types';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, CreditCard, Download } from 'lucide-react';
import { useEffect, useState } from 'react';

interface PublicDocumentProps {
    document: {
        type: string;
        requests_payment: boolean;
        is_pro_forma: boolean;
        shows_prices: boolean;
        credits_invoice: string | null;
        delivery_address: string | null;
        amount_credited: number;
        number: string;
        status: DocumentStatus;
        is_overdue: boolean;
        issue_date: string;
        due_date: string | null;
        po_number: string | null;
        currency: string;
        subtotal: number;
        tax_total: number;
        total: number;
        amount_paid: number;
        balance_due: number | null;
        notes: string | null;
        items: {
            id: number;
            description: string;
            quantity: string;
            unit: string | null;
            unit_price?: number;
            tax_rate?: string;
            net_amount?: number;
        }[];
        business: { name: string; email: string | null; phone: string | null };
        client_name: string;
        can_pay: boolean;
        pdf_url: string;
        pay_url: string;
        seen_url: string;
    };
    justPaid: boolean;
}

export default function PublicDocument({ document, justPaid }: PublicDocumentProps) {
    const [paying, setPaying] = useState(false);
    const money = (pence: number) => formatMoney(pence, document.currency);
    const requestsPayment = document.requests_payment;
    const showsPrices = document.shows_prices;

    // Tell the business the client has opened this page. Done from the browser, not when the link is
    // fetched, so email link scanners that never run the page don't count as the client viewing it.
    useEffect(() => {
        if (!navigator.sendBeacon?.(document.seen_url)) {
            fetch(document.seen_url, { method: 'POST', keepalive: true }).catch(() => {});
        }
    }, [document.seen_url]);

    const pay = () => {
        setPaying(true);
        router.post(document.pay_url, {}, { onFinish: () => setPaying(false) });
    };

    return (
        <>
            <Head title={`${document.type} ${document.number} from ${document.business.name}`} />
            <div className="bg-muted/40 text-foreground min-h-screen px-4 py-10">
                <div className="mx-auto max-w-3xl space-y-6">
                    <header className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-muted-foreground text-sm">{document.business.name}</p>
                            <h1 className="text-2xl font-semibold">
                                {document.type} {document.number}
                            </h1>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <a href={document.pdf_url}>
                                    <Download /> PDF
                                </a>
                            </Button>
                            {document.can_pay && !justPaid && (
                                <Button onClick={pay} disabled={paying}>
                                    <CreditCard /> Pay {money(document.balance_due ?? 0)}
                                </Button>
                            )}
                        </div>
                    </header>

                    {justPaid && (
                        <div className="flex items-start gap-3 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-100">
                            <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                            <p>Thank you, your payment was received. {document.business.name} will see it straight away.</p>
                        </div>
                    )}

                    {document.credits_invoice && (
                        <p className="text-muted-foreground rounded-lg border p-4 text-sm">
                            This credit note cancels {money(document.total)} of invoice {document.credits_invoice}.
                        </p>
                    )}

                    {document.is_pro_forma && (
                        <p className="text-muted-foreground rounded-lg border p-4 text-sm">
                            This is a pro-forma invoice, not a VAT invoice. A full invoice will be issued once payment is received.
                        </p>
                    )}

                    <div className="bg-card space-y-8 rounded-xl border p-6 shadow-xs">
                        <div className="flex flex-wrap justify-between gap-6 text-sm">
                            <div>
                                <p className="text-muted-foreground mb-1 text-xs tracking-wide uppercase">
                                    {requestsPayment || document.credits_invoice ? 'Bill to' : showsPrices ? 'Prepared for' : 'Customer'}
                                </p>
                                <p className="font-medium">{document.client_name}</p>
                                {document.delivery_address && (
                                    <>
                                        <p className="text-muted-foreground mt-4 mb-1 text-xs tracking-wide uppercase">Deliver to</p>
                                        <p className="whitespace-pre-line">{document.delivery_address}</p>
                                    </>
                                )}
                            </div>
                            <dl className="grid grid-cols-2 gap-x-6 gap-y-1">
                                <dt className="text-muted-foreground">Date</dt>
                                <dd className="text-right">{formatDate(document.issue_date)}</dd>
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
                                <dt className="text-muted-foreground">Status</dt>
                                <dd className="text-right">
                                    <DocumentStatusBadge status={document.status} overdue={document.is_overdue} />
                                </dd>
                            </dl>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground border-b text-left text-xs tracking-wide uppercase">
                                    <tr>
                                        <th className="py-2 pr-4 font-medium">Description</th>
                                        <th className="py-2 pr-4 text-right font-medium">Qty</th>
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
                                            <td className="py-3 pr-4 text-right whitespace-nowrap tabular-nums">
                                                {Number(item.quantity)} {item.unit}
                                            </td>
                                            {showsPrices && (
                                                <>
                                                    <td className="hidden py-3 pr-4 text-right tabular-nums sm:table-cell">
                                                        {money(item.unit_price ?? 0)}
                                                    </td>
                                                    <td className="hidden py-3 pr-4 text-right tabular-nums sm:table-cell">
                                                        {formatRate(item.tax_rate ?? '0')}
                                                    </td>
                                                    <td className="py-3 text-right tabular-nums">{money(item.net_amount ?? 0)}</td>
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
                                <dt className="text-muted-foreground">VAT</dt>
                                <dd className="text-right tabular-nums">{money(document.tax_total)}</dd>
                                <dt className="border-t pt-2 font-semibold">Total</dt>
                                <dd className="border-t pt-2 text-right font-semibold tabular-nums">{money(document.total)}</dd>
                                {(document.amount_paid > 0 || document.amount_credited > 0) && document.balance_due !== null && (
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

                    <p className="text-muted-foreground text-center text-xs">
                        Questions? Contact {document.business.name}
                        {document.business.email && (
                            <>
                                {' '}
                                at{' '}
                                <a href={`mailto:${document.business.email}`} className="underline">
                                    {document.business.email}
                                </a>
                            </>
                        )}
                        {document.business.phone && ` or ${document.business.phone}`}.
                    </p>
                </div>
            </div>
        </>
    );
}
