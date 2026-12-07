{{--
    The foot of a certificate: its number, dates and small print on one side,
    and on the other the QR code with the address it opens and the code to type
    there. Params: $width (mm).
--}}
@if (count($s['meta']) > 0 || $s['qr'] || $s['footer'] !== '')
    <table style="width: {{ $width }}mm; border-collapse: collapse;">
        <tr>
            <td class="meta" style="vertical-align: bottom; padding: 0;">
                @foreach ($s['meta'] as $item)
                    <div><span class="meta-label">{{ $item['label'] }}</span>&nbsp; <span class="meta-value">{{ $item['value'] }}</span></div>
                @endforeach
                @if ($s['footer'] !== '')
                    <div style="font-style: italic;">{!! $s['footer'] !!}</div>
                @endif
            </td>
            @if ($s['qr'])
                <td class="verify" style="vertical-align: bottom; text-align: right; padding: 0 2.5mm 0 0; width: 54mm;">
                    Scan, or check it’s genuine at<br>
                    {{ $s['qr']['address'] }} with the code<br>
                    <strong>{{ $s['qr']['code'] }}</strong>
                </td>
                <td style="vertical-align: bottom; padding: 0; width: {{ $s['qr']['size'] + 2.4 }}mm;">
                    <div class="qr-box"><img src="{{ $s['qr']['image'] }}" alt="QR code to check this certificate"></div>
                </td>
            @endif
        </tr>
    </table>
@endif
