{{-- A button that works in every email client, Outlook included. Needs $brand, $url and $label. --}}
<table role="presentation" class="email-button" cellpadding="0" cellspacing="0" border="0" style="margin: {{ $margin ?? '0' }};">
    <tr>
        <td align="center" style="border-radius: 8px; background-color: {{ $brand->accent }};">
            <a href="{{ $url }}" target="_blank" style="display: inline-block; padding: 13px 28px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 16px; font-weight: 600; line-height: 1.2; color: {{ $brand->onAccent() }}; text-decoration: none; border-radius: 8px; border: 1px solid {{ $brand->accent }};">{{ $label }}</a>
        </td>
    </tr>
</table>
