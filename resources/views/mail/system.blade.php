{{-- An email from Estymate itself (password reset, team invitation), in Estymate's colours. --}}
@extends('mail.layouts.branded')

@section('content')
    <h1 style="margin: 0 0 16px 0; font-size: 24px; line-height: 1.3; font-weight: 700; letter-spacing: -0.3px; color: {{ $brand->colourText() }};">{{ $heading }}</h1>

    @foreach ($paragraphs as $paragraph)
        <p style="margin: 0 0 16px 0;">{!! $paragraph !!}</p>
    @endforeach

    @include('mail.partials.button', ['url' => $button['url'], 'label' => $button['label'], 'margin' => '8px 0 24px 0'])

    @foreach ($after ?? [] as $paragraph)
        <p style="margin: 0 0 16px 0; font-size: 14px; color: #4B5563;">{!! $paragraph !!}</p>
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top: 1px solid #E5E7EB;">
        <tr>
            <td style="padding-top: 16px; font-size: 12px; line-height: 1.5; color: #6B7280; word-break: break-all;">
                If the button doesn't work, copy this link into your browser:<br>
                <a href="{{ $button['url'] }}" style="color: {{ $brand->accentText() }};">{{ $button['url'] }}</a>
            </td>
        </tr>
    </table>
@endsection
