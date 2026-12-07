{{--
    Modern (ADR 0111): a band of the main colour carries the logo and the title
    — down the side of a landscape page, across the top of a portrait one —
    edged with an accent stripe; the rest reads left to right.
    Params: $part ('style' | 'body').
--}}
@php
    $c = $s['c'];
    $w = $s['w'];
    $h = $s['h'];
    $portrait = $s['portrait'];
    $band = $portrait ? round($h * 0.27, 2) : round($w * 0.3, 2);
    $stripe = 2.2;
    $pad = 13;
    $left = $portrait ? 18 : round($band + $stripe + 17, 2);
    $cw = $s['contentWidth'];
    $top = $portrait ? round($band + $stripe + 12, 2) : round($h * 0.1, 2);
    $signBottom = $portrait ? 36 : 30;
    // The words are centred in the height above the signatures.
    $areaHeight = round($h - $top - $signBottom - 30, 2);
@endphp
@if ($part === 'style')
    .m-band { position: absolute; left: 0; top: 0; background: {{ $c['primary'] }}; }
    .m-stripe { position: absolute; background: {{ $c['accent'] }}; }
    .m-logo { position: absolute; left: {{ $pad }}mm; top: {{ $pad + 2 }}mm; background: {{ $c['paper'] }}; padding: 2.4mm 3mm; border-radius: 1.6mm; }
    .m-logo img { height: {{ round($s['logoHeight'] * 0.85, 2) }}mm; display: block; }
    .m-title { position: absolute; left: {{ $pad }}mm; width: {{ $portrait ? round($w - 2 * $pad - ($s['qr'] ? $s['qr']['size'] + 8 : 0), 2) : round($band - 2 * $pad, 2) }}mm; font-size: {{ $s['pt']['title'] }}pt; color: {{ $c['onPrimary'] }}; }
    .m-rule { width: 16mm; height: 1.2mm; background: {{ $c['accent'] }}; margin-top: 4.5mm; }
    .m-company { position: absolute; left: {{ $pad }}mm; font-size: {{ $s['pt']['company'] }}pt; letter-spacing: 0.8pt; color: {{ $c['onPrimaryMuted'] }}; }
    .m-verify { position: absolute; }
    .m-verify .verify { color: {{ $c['onPrimaryMuted'] }}; }
    .m-verify .verify strong { color: {{ $c['onPrimary'] }}; }
    .m-content { position: absolute; left: {{ $left }}mm; width: {{ $cw }}mm; top: {{ $top }}mm; height: {{ $areaHeight }}mm; border-collapse: collapse; }
    .m-content td { padding: 0; vertical-align: middle; height: {{ $areaHeight }}mm; }
    .m-subtitle { font-size: {{ $s['pt']['subtitle'] }}pt; color: {{ $c['muted'] }}; }
    .m-name { font-size: {{ $s['pt']['name'] }}pt; color: {{ $c['name'] }}; margin-top: 1.5mm; }
    .m-name-rule { width: 26mm; height: 0.9mm; background: {{ $c['accent'] }}; margin-top: 4mm; }
    .m-body { margin-top: 5mm; line-height: {{ round(1.5 * $s['lh']['body'], 3) }}; }
    .m-body p { margin-top: 2mm; }
    .m-signs { position: absolute; left: {{ $left }}mm; width: {{ $cw }}mm; bottom: {{ $signBottom }}mm; }
    .m-meta { position: absolute; left: {{ $left }}mm; width: {{ $cw }}mm; bottom: 14mm; }
    .m-seal { position: absolute; right: 16mm; top: {{ $portrait ? round($band + $stripe + 12, 2) : 16 }}mm; }
    .m-seal .seal { margin: 0; }
@else
    @if ($portrait)
        <div class="m-band" style="width: {{ $w }}mm; height: {{ $band }}mm;"></div>
        <div class="m-stripe" style="left: 0; top: {{ $band }}mm; width: {{ $w }}mm; height: {{ $stripe }}mm;"></div>
    @else
        <div class="m-band" style="width: {{ $band }}mm; height: {{ $h }}mm;"></div>
        <div class="m-stripe" style="left: {{ $band }}mm; top: 0; width: {{ $stripe }}mm; height: {{ $h }}mm;"></div>
    @endif

    @include('documents.certificates.partials.frame', ['color' => $c['primary']])

    @if ($s['logo'])
        <div class="m-logo"><img src="{{ $s['logo'] }}" alt=""></div>
    @endif

    <div class="heading m-title" style="{{ $portrait ? 'bottom: '.round($h - $band + 13, 2).'mm;' : 'top: '.round($h * 0.36, 2).'mm;' }}">
        {!! $s['title'] !!}
        <div class="m-rule"></div>
    </div>

    @if ($portrait)
        <div class="m-company" style="top: {{ $pad + 4 }}mm; left: {{ $s['logo'] ? round($pad + 44, 2) : $pad }}mm;">{{ $s['company']['name'] }}</div>
    @else
        <div class="m-company" style="width: {{ round($band - 2 * $pad, 2) }}mm; {{ $s['qr'] ? 'top: '.round($h * 0.36 - 9, 2).'mm;' : 'bottom: 14mm;' }}">{{ $s['company']['name'] }}</div>
    @endif

    @if ($s['qr'])
        @if ($portrait)
            <div class="m-verify" style="right: {{ $pad }}mm; top: {{ $pad + 2 }}mm;">
                <div class="qr-box"><img src="{{ $s['qr']['image'] }}" alt="QR code to check this certificate"></div>
            </div>
        @else
            <div class="m-verify" style="left: {{ $pad }}mm; bottom: 14mm; width: {{ round($band - 2 * $pad, 2) }}mm;">
                <table style="border-collapse: collapse;">
                    <tr>
                        <td style="padding: 0; vertical-align: bottom; width: {{ $s['qr']['size'] + 2.4 }}mm;"><div class="qr-box"><img src="{{ $s['qr']['image'] }}" alt="QR code to check this certificate"></div></td>
                        <td class="verify" style="padding: 0 0 0 3mm; vertical-align: bottom;">
                            Scan, or check it at<br>{{ $s['qr']['address'] }}<br><strong>{{ $s['qr']['code'] }}</strong>
                        </td>
                    </tr>
                </table>
            </div>
        @endif
    @endif

    @if ($s['seal']['show'])
        <div class="m-seal">
            <div class="seal">
                <img src="{{ $s['seal']['image'] }}" alt="">
                <div class="seal-text">{{ $s['seal']['text'] }}</div>
            </div>
        </div>
    @endif

    <table class="m-content"><tr><td>
        @if ($s['subtitle'] !== '')
            <div class="m-subtitle">{!! $s['subtitle'] !!}</div>
        @endif
        @if ($s['name'] !== '')
            <div class="name m-name">{{ $s['name'] }}</div>
        @endif
        <div class="m-name-rule"></div>
        @if (count($s['paragraphs']) > 0)
            <div class="m-body">
                @foreach ($s['paragraphs'] as $paragraph)
                    <p>{!! $paragraph !!}</p>
                @endforeach
            </div>
        @endif
    </td></tr></table>

    <div class="m-signs">
        @include('documents.certificates.partials.signatures', ['width' => $cw, 'align' => 'left', 'withSeal' => false])
    </div>

    <div class="m-meta">
        <table style="border-collapse: collapse;">
            <tr>
                @foreach ($s['meta'] as $item)
                    <td class="meta" style="padding: 0 7mm 0 0; vertical-align: bottom;">
                        <div class="meta-label">{{ $item['label'] }}</div>
                        <div class="meta-value">{{ $item['value'] }}</div>
                    </td>
                @endforeach
                @if ($portrait && $s['qr'])
                    <td class="verify" style="padding: 0; vertical-align: bottom;">
                        Scan, or check it’s genuine at {{ $s['qr']['address'] }}<br>with the code <strong>{{ $s['qr']['code'] }}</strong>
                    </td>
                @endif
            </tr>
        </table>
        @if ($s['footer'] !== '')
            <div class="meta" style="font-style: italic; margin-top: 1.5mm;">{!! $s['footer'] !!}</div>
        @endif
    </div>
@endif
