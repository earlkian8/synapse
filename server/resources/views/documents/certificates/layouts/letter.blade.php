{{--
    Letter (ADR 0111): a letter on the company's letterhead — numbered and
    dated, titled, addressed, set in justified paragraphs and signed — the form
    a Certificate of Employment takes. The QR code sits at the foot, above the
    line of small print.
    Params: $part ('style' | 'body').
--}}
@php
    $c = $s['c'];
    $margin = 20;
    $cw = $s['contentWidth'];
    $issued = collect($s['meta'])->firstWhere('label', 'Issued');
    $number = collect($s['meta'])->firstWhere('label', 'Certificate no.');
@endphp
@if ($part === 'style')
    .l-page { position: absolute; left: {{ $margin }}mm; top: {{ $margin + 2 }}mm; width: {{ $cw }}mm; }
    .l-head td { vertical-align: middle; padding: 0; }
    .l-head img { max-height: {{ round($s['logoHeight'] * 1.15, 2) }}mm; max-width: 30mm; }
    .l-legal { font-family: {!! $s['font']['heading'] !!}; font-weight: bold; font-size: {{ round(14 * $s['scale'], 2) }}pt; color: {{ $c['primary'] }}; letter-spacing: 0.2pt; }
    .l-line { font-size: 8.5pt; color: {{ $c['muted'] }}; line-height: {{ round(1.4 * $s['lh']['body'], 3) }}; }
    .l-rule { height: 0.7mm; background: {{ $c['accent'] }}; margin: 3.5mm 0 6mm; }
    .l-meta td { padding: 0; font-size: 9pt; color: {{ $c['muted'] }}; }
    .l-meta strong { color: {{ $c['text'] }}; }
    .l-title { text-align: center; margin: 9mm 0 0; font-size: {{ $s['pt']['title'] }}pt; color: {{ $c['primary'] }}; }
    .l-accent { width: 14mm; height: 0.7mm; background: {{ $c['accent'] }}; margin: 3mm auto 10mm; }
    .l-salutation { font-size: {{ $s['pt']['body'] }}pt; margin-bottom: 6mm; }
    .l-name { font-size: {{ $s['pt']['name'] }}pt; color: {{ $c['primary'] }}; margin: 0 0 5mm; }
    .l-body { font-size: {{ $s['pt']['body'] }}pt; line-height: {{ round(1.75 * $s['lh']['body'], 3) }}; }
    .l-body p { margin: 0 0 4.5mm; text-align: justify; }
    .l-signs { margin-top: 12mm; margin-left: -3mm; }
    .l-foot { position: absolute; left: {{ $margin }}mm; width: {{ $cw }}mm; bottom: 11mm; font-size: 7.5pt; color: {{ $c['muted'] }}; border-top: 0.5pt solid {{ $c['faint'] }}; padding-top: 2mm; }
    .l-verify { position: absolute; right: {{ $margin }}mm; bottom: 19mm; }
@else
    @include('documents.certificates.partials.frame', ['color' => $c['primary']])

    <div class="l-page">
        <table class="l-head" style="border-collapse: collapse;">
            <tr>
                @if ($s['logo'])
                    <td style="padding-right: 4mm;"><img src="{{ $s['logo'] }}" alt=""></td>
                @endif
                <td>
                    <div class="l-legal">{{ $s['company']['legal_name'] }}</div>
                    @if ($s['company']['address'])
                        <div class="l-line">{{ $s['company']['address'] }}</div>
                    @endif
                    @if ($s['company']['phone'] || $s['company']['email'])
                        <div class="l-line">{{ collect([$s['company']['phone'], $s['company']['email']])->filter()->implode('  |  ') }}</div>
                    @endif
                </td>
            </tr>
        </table>
        <div class="l-rule"></div>

        @if ($number || $issued)
            <table class="l-meta" style="width: {{ $cw }}mm; border-collapse: collapse;">
                <tr>
                    <td>@if ($number) Certificate no. <strong>{{ $number['value'] }}</strong> @endif</td>
                    <td style="text-align: right;">@if ($issued) {{ $issued['value'] }} @endif</td>
                </tr>
            </table>
        @endif

        <div class="heading l-title">{!! $s['title'] !!}</div>
        <div class="l-accent"></div>

        @if ($s['subtitle'] !== '')
            <div class="l-salutation">{!! $s['subtitle'] !!}</div>
        @endif
        @if (! $s['nameInBody'] && $s['name'] !== '')
            <div class="name l-name">{{ $s['name'] }}</div>
        @endif

        <div class="l-body">
            @foreach ($s['paragraphs'] as $paragraph)
                <p>{!! $paragraph !!}</p>
            @endforeach
        </div>

        <div class="l-signs">
            @include('documents.certificates.partials.signatures', ['width' => $cw, 'align' => 'left', 'withSeal' => false])
        </div>
    </div>

    @if ($s['qr'])
        <div class="l-verify">
            <table style="border-collapse: collapse;">
                <tr>
                    <td class="verify" style="padding: 0 2.5mm 0 0; vertical-align: bottom; text-align: right;">
                        Scan, or check it’s genuine at<br>{{ $s['qr']['address'] }} with the code<br><strong>{{ $s['qr']['code'] }}</strong>
                    </td>
                    <td style="padding: 0; vertical-align: bottom;"><div class="qr-box"><img src="{{ $s['qr']['image'] }}" alt="QR code to check this certificate"></div></td>
                </tr>
            </table>
        </div>
    @endif

    <div class="l-foot">
        {{ collect([
            $s['company']['name'],
            $number ? 'Certificate no. '.$number['value'] : null,
        ])->filter()->implode(' · ') }}@if ($s['footer'] !== '') · {!! $s['footer'] !!}@endif
    </div>
@endif
