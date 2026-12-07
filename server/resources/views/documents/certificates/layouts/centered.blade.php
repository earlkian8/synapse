{{--
    The centred certificate that Heritage, Gala and Geometric share: the words
    stacked down the middle and, at the foot, the signatures with the seal
    between them. On a landscape page the foot is one row — the details on the
    left, the signatures in the middle, the QR code on the right; on a portrait
    page, which has the height and not the width, the details and QR code sit
    in a band under the signatures. `$variant` decides what crowns it — a
    logo, a laurel, or angled shapes — and the colours it is drawn in.
    Params: $part ('style' | 'body'), $variant.
--}}
@php
    $c = $s['c'];
    $lh = $s['lh'];
    $in = $s['inset'];
    $short = $s['short'];
    $cw = $s['contentWidth'];
    $side = round(($s['w'] - $cw) / 2, 2);
    $portrait = $s['portrait'];
    $top = round($in + $short * ($portrait ? 0.11 : ($variant === 'gala' ? 0.055 : 0.07)), 2);
    $display = $s['font']['headingCategory'] === 'display';
    $dark = $variant === 'gala';

    // The foot: clear of the corner ornaments, and of the bar along the
    // bottom of the Geometric layout.
    $footSide = round($side + ($s['border'] === 'ornate' ? 5 : 0), 2);
    $footWidth = round($s['w'] - 2 * $footSide, 2);
    $footBottom = round($in + 4.5 + ($variant === 'geometric' ? 5.2 : 0) + ($s['border'] === 'ornate' ? 1.5 : 0), 2);
    $qrColumn = $s['qr'] ? round($s['qr']['size'] + 2.4, 2) : 0;
    $detailsColumn = round(min(52, $footWidth * 0.24), 2);
    $sideColumn = max($qrColumn + 14, $detailsColumn);
    $signsWidth = round($footWidth - 2 * $sideColumn - 12, 2);
    $bandHeight = $s['qr'] ? $qrColumn + 1 : max(1, count($s['meta']) + ($s['footer'] !== '' ? 1 : 0)) * 3.8;

    $laurelWidth = round($short * 0.2, 2);
    $laurelHeight = round($laurelWidth * 0.6, 2);

    // The words are centred in the height between the top and the foot, so a
    // short certificate is not crowded at the top and a long one still fits.
    $signsHeight = max(round(13 * max($s['scale'], 0.85), 2) + 10, $s['seal']['show'] ? $s['seal']['size'] / 2 + 13 : 0);
    $footHeight = $portrait
        ? $bandHeight + 6 + $signsHeight
        : max($signsHeight, $s['qr'] ? $qrColumn + 7 : 0, count($s['meta']) * 4);
    $areaHeight = round($s['h'] - $top - $footBottom - $footHeight - 6, 2);
@endphp
@if ($part === 'style')
    .c-content { position: absolute; left: {{ $side }}mm; width: {{ $cw }}mm; top: {{ $top }}mm; height: {{ $areaHeight }}mm; border-collapse: collapse; }
    .c-content td { padding: 0; vertical-align: middle; text-align: center; height: {{ $areaHeight }}mm; }
    .c-logo img { height: {{ $s['logoHeight'] }}mm; }
    .c-company { font-size: {{ $s['pt']['company'] }}pt; letter-spacing: 0.9pt; color: {{ $dark ? $c['onPrimaryMuted'] : $c['muted'] }}; margin-top: 2.5mm; line-height: {{ round(1.3 * $lh['body'], 3) }}; }
    .c-title { font-size: {{ $s['pt']['title'] }}pt; color: {{ $c['heading'] }}; margin-top: 4mm; letter-spacing: {{ $display ? '1.6pt' : '0.2pt' }}; }
    .c-divider { margin-top: 3.5mm; line-height: 1; }
    .c-divider img { width: 42mm; height: 4.2mm; }
    .c-subtitle { font-size: {{ $s['pt']['subtitle'] }}pt; font-style: italic; color: {{ $c['muted'] }}; margin-top: 6mm; }
    .c-name { font-size: {{ $s['pt']['name'] }}pt; color: {{ $c['name'] }}; margin-top: 2mm; }
    .c-body { width: {{ round($cw * 0.8, 2) }}mm; margin: 4mm 0 0 {{ round($cw * 0.1, 2) }}mm; line-height: {{ round(1.5 * $lh['body'], 3) }}; }
    .c-body p { margin-top: 2mm; }
    .c-foot { position: absolute; left: {{ $footSide }}mm; width: {{ $footWidth }}mm; bottom: {{ $footBottom }}mm; }
    .c-signs { position: absolute; left: {{ $footSide }}mm; width: {{ $footWidth }}mm; bottom: {{ round($footBottom + $bandHeight + 6, 2) }}mm; }
    .c-qr-note { font-size: {{ $s['pt']['label'] }}pt; line-height: {{ round(1.35 * $lh['body'], 3) }}; color: {{ $c['muted'] }}; text-align: center; margin-top: 1.2mm; }
    .c-qr-note strong { color: {{ $c['text'] }}; letter-spacing: 0.3pt; }
    .c-laurel { position: relative; width: {{ $laurelWidth }}mm; height: {{ $laurelHeight }}mm; margin: 0 auto; }
    .c-laurel img.wreath { position: absolute; left: 0; top: 0; width: {{ $laurelWidth }}mm; height: {{ $laurelHeight }}mm; }
    .c-laurel-inner { position: absolute; left: 0; width: {{ $laurelWidth }}mm; top: {{ round($laurelHeight * 0.18, 2) }}mm; text-align: center; }
    .c-laurel-inner img { height: {{ round(min($s['logoHeight'], $laurelHeight * 0.52), 2) }}mm; max-width: {{ round($laurelWidth * 0.5, 2) }}mm; }
    .c-laurel-initials { font-family: {!! $s['font']['heading'] !!}; font-weight: bold; color: {{ $c['accent'] }}; font-size: {{ round($laurelHeight * 0.34 * 2.835, 2) }}pt; line-height: {{ round(1 * $lh['heading'], 3) }}; padding-top: {{ round($laurelHeight * 0.1, 2) }}mm; }
    .angle { position: absolute; top: 0; width: {{ $s['anglesSize'] }}mm; height: {{ $s['anglesSize'] }}mm; }
    .floor { position: absolute; left: 0; width: {{ $s['w'] }}mm; }
@else
    @if ($variant === 'geometric')
        <img class="angle" src="{{ $s['ornaments']['angleLeft'] }}" style="left: 0;" alt="">
        <img class="angle" src="{{ $s['ornaments']['angleRight'] }}" style="right: 0;" alt="">
        <div class="floor" style="bottom: 0; height: 3.6mm; background: {{ $c['primary'] }};"></div>
        <div class="floor" style="bottom: 3.6mm; height: 1.2mm; background: {{ $c['accent'] }};"></div>
    @endif

    @include('documents.certificates.partials.frame', ['color' => $dark ? $c['accent'] : $c['primary']])

    <table class="c-content"><tr><td>
        @if ($variant === 'gala')
            <div class="c-laurel">
                <img class="wreath" src="{{ $s['ornaments']['laurel'] }}" alt="">
                <div class="c-laurel-inner">
                    @if ($s['logo'])
                        <img src="{{ $s['logo'] }}" alt="">
                    @else
                        <div class="c-laurel-initials">{{ $s['seal']['text'] }}</div>
                    @endif
                </div>
            </div>
        @elseif ($s['logo'])
            <div class="c-logo"><img src="{{ $s['logo'] }}" alt=""></div>
        @endif

        <div class="c-company">{{ $s['company']['name'] }}</div>
        <div class="heading c-title">{!! $s['title'] !!}</div>
        <div class="c-divider"><img src="{{ $s['ornaments']['divider'] }}" alt=""></div>

        @if ($s['subtitle'] !== '')
            <div class="c-subtitle">{!! $s['subtitle'] !!}</div>
        @endif
        @if ($s['name'] !== '')
            <div class="name c-name">{{ $s['name'] }}</div>
        @endif

        @if (count($s['paragraphs']) > 0)
            <div class="c-body">
                @foreach ($s['paragraphs'] as $paragraph)
                    <p>{!! $paragraph !!}</p>
                @endforeach
            </div>
        @endif
    </td></tr></table>

    @if ($portrait)
        <div class="c-signs">
            @include('documents.certificates.partials.signatures', ['width' => $footWidth, 'align' => 'center', 'withSeal' => true])
        </div>
        <div class="c-foot">
            @include('documents.certificates.partials.band', ['width' => $footWidth])
        </div>
    @else
        <div class="c-foot">
            <table style="width: {{ $footWidth }}mm; border-collapse: collapse; table-layout: fixed;">
                <tr>
                    <td class="meta" style="width: {{ $sideColumn }}mm; padding: 0; vertical-align: bottom;">
                        @foreach ($s['meta'] as $item)
                            <div><span class="meta-label">{{ $item['label'] }}</span>&nbsp; <span class="meta-value">{{ $item['value'] }}</span></div>
                        @endforeach
                        @if ($s['footer'] !== '')
                            <div style="font-style: italic;">{!! $s['footer'] !!}</div>
                        @endif
                    </td>
                    <td style="padding: 0 6mm; vertical-align: bottom;">
                        @include('documents.certificates.partials.signatures', ['width' => $signsWidth, 'align' => 'center', 'withSeal' => true])
                    </td>
                    <td style="width: {{ $sideColumn }}mm; padding: 0; vertical-align: bottom; text-align: right;">
                        @if ($s['qr'])
                            <div style="display: inline-block; width: {{ $qrColumn + 14 }}mm; text-align: center;">
                                <div class="qr-box" style="display: inline-block;"><img src="{{ $s['qr']['image'] }}" alt="QR code to check this certificate"></div>
                                <div class="c-qr-note">{{ $s['qr']['address'] }}<br><strong>{{ $s['qr']['code'] }}</strong></div>
                            </div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    @endif
@endif
