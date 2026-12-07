{{-- A document (invoice, estimate...) or a reminder sent to a client, in the business's own colours. --}}
@extends('mail.layouts.branded')

@section('content')
    {{-- Summary card --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: {{ $brand->tint(0.06) }}; border-radius: 10px; border-left: 4px solid {{ $brand->colour }};">
        <tr>
            <td style="padding: 20px 22px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td style="font-size: 13px; font-weight: 600; letter-spacing: 0.4px; text-transform: uppercase; color: {{ $brand->colourText() }};">{{ $summary['title'] }}</td>
                        @if ($summary['badge'])
                            <td align="right" style="white-space: nowrap;">
                                <span style="display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; {{ $summary['badgeIsAlert'] ? 'background-color: #FEE2E2; color: #B91C1C;' : 'background-color: #DCFCE7; color: #15803D;' }}">{{ $summary['badge'] }}</span>
                            </td>
                        @endif
                    </tr>
                </table>

                @if ($summary['amount'])
                    <div style="padding-top: 10px; font-size: 13px; color: #6B7280;">{{ $summary['amountLabel'] }}</div>
                    <div class="email-amount" style="font-size: 32px; font-weight: 700; line-height: 1.2; letter-spacing: -0.5px; color: #111827;">{{ $summary['amount'] }}</div>
                @endif

                @if ($summary['details'])
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 12px;">
                        @foreach ($summary['details'] as [$detailLabel, $detailValue])
                            <tr>
                                <td style="padding: 2px 16px 2px 0; font-size: 14px; color: #6B7280; white-space: nowrap;">{{ $detailLabel }}</td>
                                <td style="padding: 2px 0; font-size: 14px; font-weight: 600; color: #111827;">{{ $detailValue }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif

                @include('mail.partials.button', ['url' => $button['url'], 'label' => $button['label'], 'margin' => '18px 0 0 0'])
            </td>
        </tr>
    </table>

    {{-- The message, as written in the send dialog --}}
    <div style="padding-top: 24px;">
        @foreach ($paragraphs as $paragraph)
            <p style="margin: 0 0 16px 0;">{!! $paragraph !!}</p>
        @endforeach
    </div>

    {{-- Attachment note --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top: 1px solid #E5E7EB;">
        <tr>
            <td style="padding-top: 16px; font-size: 14px; color: #6B7280;">
                <span style="display: inline-block; padding: 2px 6px; margin-right: 6px; border-radius: 4px; background-color: #FEE2E2; color: #B91C1C; font-size: 11px; font-weight: 700; letter-spacing: 0.3px;">PDF</span>
                <span style="color: #374151; font-weight: 600;">{{ $attachmentName }}</span> is attached
            </td>
        </tr>
    </table>
@endsection
