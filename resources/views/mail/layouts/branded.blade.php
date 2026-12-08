{{--
    The HTML frame for every email: a header with the logo, a white card for the content and a footer.
    Built with tables and inline styles so it looks the same in Gmail, Outlook and Apple Mail.

    Needs $brand (App\Support\EmailBrand). Optional: $preheader, the preview text inbox lists show.
--}}
@php
    $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $logoSrc = null;
    if ($brand->logo) {
        $logoName = 'logo.'.(str_contains($brand->logo['mime'], 'png') ? 'png' : (str_contains($brand->logo['mime'], 'gif') ? 'gif' : 'jpg'));
        // Embedded in the email itself, so it shows without "load images" and the logo can stay private.
        $logoSrc = isset($message) && is_object($message) && method_exists($message, 'embedData')
            ? $message->embedData($brand->logo['data'], $logoName, $brand->logo['mime'])
            : 'data:'.$brand->logo['mime'].';base64,'.base64_encode($brand->logo['data']);
    }
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subjectLine ?? $brand->name }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: collapse; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
        a { color: {{ $brand->accentText() }}; }
        @media only screen and (max-width: 620px) {
            .email-container { width: 100% !important; }
            .email-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .email-amount { font-size: 26px !important; }
            .email-button a { display: block !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #F1F4F9;">
    @if (! empty($preheader))
        <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #F1F4F9; opacity: 0;">{{ $preheader }}&#8202;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;</div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F1F4F9;">
        <tr>
            <td align="center" style="padding: 32px 12px;">
                <table role="presentation" class="email-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width: 600px; max-width: 600px;">
                    {{-- Header --}}
                    @if ($brand->isEstymate)
                        <tr>
                            <td class="email-pad" style="background-color: {{ $brand->colour }}; border-radius: 12px 12px 0 0; padding: 22px 32px; border-bottom: 4px solid {{ \App\Support\EmailBrand::ESTYMATE_TURQUOISE }};">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        @if ($logoSrc)
                                            <td style="padding-right: 12px; vertical-align: middle;">
                                                <img src="{{ $logoSrc }}" width="{{ $brand->logo['width'] }}" height="{{ $brand->logo['height'] }}" alt="" style="display: block; border-radius: 9px;">
                                            </td>
                                        @endif
                                        <td style="vertical-align: middle; font-family: {{ $font }}; font-size: 22px; font-weight: 700; letter-spacing: -0.3px; color: #FFFFFF;">
                                            {{ $brand->name }}
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @else
                        <tr>
                            <td height="6" style="height: 6px; line-height: 6px; font-size: 6px; background-color: {{ $brand->colour }}; border-radius: 12px 12px 0 0;">&nbsp;</td>
                        </tr>
                        <tr>
                            <td class="email-pad" style="background-color: #FFFFFF; padding: 26px 32px 18px 32px;">
                                @if ($logoSrc)
                                    <img src="{{ $logoSrc }}" width="{{ $brand->logo['width'] }}" height="{{ $brand->logo['height'] }}" alt="{{ $brand->name }}" style="display: block; max-width: 100%; height: auto;">
                                @else
                                    <div style="font-family: {{ $font }}; font-size: 22px; font-weight: 700; letter-spacing: -0.3px; color: {{ $brand->colourText() }};">{{ $brand->name }}</div>
                                @endif
                            </td>
                        </tr>
                    @endif

                    {{-- Content --}}
                    <tr>
                        <td class="email-pad" style="background-color: #FFFFFF; border-radius: 0 0 12px 12px; padding: {{ $brand->isEstymate ? '32px' : '8px' }} 32px 32px 32px; font-family: {{ $font }}; font-size: 16px; line-height: 1.6; color: #1F2937;">
                            @yield('content')
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td class="email-pad" align="center" style="padding: 24px 32px 8px 32px; font-family: {{ $font }}; font-size: 13px; line-height: 1.6; color: #6B7280;">
                            @unless ($brand->isEstymate)
                                <div style="font-weight: 600; color: #374151;">{{ $brand->name }}</div>
                            @endunless
                            @foreach ($brand->footer as $line)
                                <div>{{ $line }}</div>
                            @endforeach
                            @if ($brand->isEstymate)
                                <div>{{ $brand->name }} · Invoicing for small businesses · <a href="{{ config('app.url') }}" style="color: #6B7280;">{{ preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')) }}</a></div>
                            @else
                                <div style="padding-top: 14px; font-size: 12px; color: #9CA3AF;">Sent with <a href="{{ config('app.url') }}" style="color: #9CA3AF;">{{ config('app.name', 'Estymate') }}</a></div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
