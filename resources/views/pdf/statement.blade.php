{{-- A client statement: every invoice, payment, credit note and refund with a running balance, in the business's invoice design. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    @include('pdf.partials.head')
    @php($tint = \App\Support\DocumentDesign::tint($design->colour, 0.07))
    <style>
        .top-rule { height: 4px; background: {{ $design->colour }}; margin-bottom: 18px; }
        h1 { font-size: 22px; letter-spacing: 0.5px; color: {{ $design->colourText() }}; margin-top: 6px; }
        .accent { color: {{ $design->accentText() }}; }
        .parties { margin: 24px 0 18px; }
        table.summary { width: 100%; margin-bottom: 20px; }
        table.summary td { background: {{ $tint }}; padding: 9px 10px; width: 20%; border-left: 3px solid #ffffff; }
        table.summary td:first-child { border-left: 0; }
        table.summary .value { font-size: 12px; font-weight: bold; margin-top: 2px; }
        table.summary td.due { background: {{ $design->colour }}; color: {{ $design->onColour() }}; }
        table.summary td.due .label { color: {{ $design->onColour() }}; opacity: 0.85; }
        h2 { font-size: 11px; margin: 22px 0 8px; color: {{ $design->colourText() }}; }
        @if ($filledHeader)
            table.items th { background: {{ $design->colour }}; color: {{ $design->onColour() }}; }
        @else
            table.items th { color: #6b7280; border-bottom: 1px solid {{ $design->colour }}; }
        @endif
        table.items td { border-bottom: 1px solid #f0f0f0; }
        table.items tr.opening td, table.items tr.closing td { background: {{ $tint }}; font-weight: bold; }
        .overdue { color: #b91c1c; }
        .how-to-pay { margin-top: 24px; }
    </style>
</head>
<body>
@include('pdf.partials.footer')
<div class="sheet">
    @if ($filledHeader)
        <div class="top-rule"></div>
    @endif
    <table class="w-full">
        <tr>
            <td>
                @include('pdf.partials.logo', ['maxWidth' => 180, 'maxHeight' => 60])
                <h1>STATEMENT</h1>
                <div class="accent">{{ $statement->periodLabel() }}</div>
            </td>
            <td class="right">
                @include('pdf.partials.business')
            </td>
        </tr>
    </table>

    <table class="w-full parties">
        <tr>
            <td style="width: 55%">
                <div class="label">Statement for</div>
                <strong>{{ $client->name }}</strong><br>
                @if ($client->contact_name){{ $client->contact_name }}<br>@endif
                @foreach ($client->addressLines() as $line){{ $line }}<br>@endforeach
                @if ($client->vat_number)VAT: {{ $client->vat_number }}<br>@endif
            </td>
            <td class="right">
                <table class="meta" style="margin-left: auto">
                    <tr><td class="muted">Statement date</td><td class="right">{{ $statement->to->format('j M Y') }}</td></tr>
                    <tr><td class="muted">Period</td><td class="right">{{ $statement->from ? $statement->from->format('j M Y').' – '.$statement->to->format('j M Y') : 'All transactions' }}</td></tr>
                    <tr><td class="muted">Balance due</td><td class="right"><strong>{{ $signed($statement->closingBalance) }}</strong></td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><div class="label">Opening balance</div><div class="value">{{ $signed($statement->openingBalance) }}</div></td>
            <td><div class="label">Invoiced</div><div class="value">{{ $money($statement->invoiced) }}</div></td>
            <td><div class="label">Paid</div><div class="value">{{ $money($statement->paid) }}</div></td>
            <td><div class="label">Credited{{ $statement->refunded ? ' less refunds' : '' }}</div><div class="value">{{ $signed($statement->credited - $statement->refunded) }}</div></td>
            <td class="due"><div class="label">Balance due</div><div class="value">{{ $signed($statement->closingBalance) }}</div></td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 70px">Date</th>
                <th>Details</th>
                <th style="width: 80px">Number</th>
                <th class="num" style="width: 75px">Charges</th>
                <th class="num" style="width: 75px">Credits</th>
                <th class="num" style="width: 80px">Balance</th>
            </tr>
        </thead>
        <tbody>
            @if ($statement->from)
                <tr class="opening">
                    <td>{{ $statement->from->format('j M Y') }}</td>
                    <td colspan="4">Balance brought forward</td>
                    <td class="num">{{ $signed($statement->openingBalance) }}</td>
                </tr>
            @endif
            @forelse ($statement->entries as $entry)
                <tr>
                    <td>{{ $entry['date']->format('j M Y') }}</td>
                    <td>{{ $entry['description'] }}</td>
                    <td>{{ $entry['number'] }}</td>
                    <td class="num">{{ $entry['debit'] ? $money($entry['debit']) : '' }}</td>
                    <td class="num">{{ $entry['credit'] ? $money($entry['credit']) : '' }}</td>
                    <td class="num">{{ $signed($entry['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No invoices, payments or credit notes in this period.</td></tr>
            @endforelse
            <tr class="closing">
                <td>{{ $statement->to->format('j M Y') }}</td>
                <td colspan="4">{{ $statement->closingBalance < 0 ? 'In credit' : 'Balance due' }} {{ $statement->currency }}</td>
                <td class="num">{{ $signed($statement->closingBalance) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($statement->outstanding)
        <h2>Outstanding invoices</h2>
        <table class="items">
            <thead>
                <tr>
                    <th style="width: 80px">Number</th>
                    <th style="width: 70px">Date</th>
                    <th style="width: 70px">Due</th>
                    <th>Status</th>
                    <th class="num" style="width: 80px">Total</th>
                    <th class="num" style="width: 80px">Still owed</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement->outstanding as $invoice)
                    <tr>
                        <td>{{ $invoice['number'] }}</td>
                        <td>{{ $invoice['issue_date']->format('j M Y') }}</td>
                        <td>{{ $invoice['due_date']?->format('j M Y') }}</td>
                        <td class="{{ $invoice['days_overdue'] > 0 ? 'overdue' : 'muted' }}">
                            {{ $invoice['days_overdue'] > 0 ? 'Overdue by '.$invoice['days_overdue'].' '.($invoice['days_overdue'] === 1 ? 'day' : 'days') : 'Not yet due' }}
                        </td>
                        <td class="num">{{ $money($invoice['total']) }}</td>
                        <td class="num"><strong>{{ $money($invoice['balance']) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($statement->overdue() > 0)
            <p class="overdue" style="margin-top: 8px;"><strong>{{ $money($statement->overdue()) }} is overdue.</strong></p>
        @endif
    @endif

    @if ($statement->closingBalance > 0 && $business->payment_details)
        <div class="how-to-pay">
            <div class="label">How to pay</div>
            <div style="white-space: pre-line">{{ $business->payment_details }}</div>
        </div>
    @endif
</div>
</body>
</html>
