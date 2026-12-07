{{--
    Minimal (ADR 0111): plenty of paper, set flush left — a small title in the
    accent, one large name, a short rule — and the signatures and details laid
    out in a row along the foot.
    Params: $part ('style' | 'body').
--}}
@php
    $c = $s['c'];
    $side = round($s['short'] * 0.12, 2);
    $cw = $s['contentWidth'];
    $top = round($s['h'] * ($s['portrait'] ? 0.25 : 0.27), 2);
@endphp
@if ($part === 'style')
    .n-head { position: absolute; left: {{ $side }}mm; top: {{ round($side * 0.8, 2) }}mm; width: {{ $cw }}mm; }
    .n-head img { height: {{ round($s['logoHeight'] * 0.8, 2) }}mm; }
    .n-company { font-size: {{ $s['pt']['company'] }}pt; letter-spacing: 0.6pt; color: {{ $c['muted'] }}; }
    .n-content { position: absolute; left: {{ $side }}mm; width: {{ $cw }}mm; top: {{ $top }}mm; }
    .n-title { font-size: {{ $s['pt']['title'] }}pt; color: {{ $c['heading'] }}; letter-spacing: 0.8pt; }
    .n-subtitle { font-size: {{ $s['pt']['subtitle'] }}pt; color: {{ $c['muted'] }}; margin-top: 7mm; }
    .n-name { font-size: {{ $s['pt']['name'] }}pt; color: {{ $c['name'] }}; margin-top: 1mm; }
    .n-rule { width: 28mm; height: 0.8mm; background: {{ $c['accent'] }}; margin-top: 5mm; }
    .n-body { width: {{ round($cw * 0.66, 2) }}mm; margin-top: 5mm; line-height: {{ round(1.55 * $s['lh']['body'], 3) }}; color: {{ $c['text'] }}; }
    .n-body p { margin-top: 2mm; }
    .n-foot { position: absolute; left: {{ $side }}mm; width: {{ $cw }}mm; bottom: {{ round($side * 0.6, 2) }}mm; border-top: 0.5pt solid {{ $c['faint'] }}; padding-top: 3.5mm; }
    .n-signs { position: absolute; left: {{ round($side - 3, 2) }}mm; width: {{ $cw }}mm; bottom: {{ round($side * 0.6 + ($s['qr'] ? $s['qr']['size'] + 2.4 : 12) + 9, 2) }}mm; }
    .n-seal { position: absolute; right: {{ $side }}mm; top: {{ round($side * 0.8, 2) }}mm; }
    .n-seal .seal { margin: 0; }
@else
    @include('documents.certificates.partials.frame', ['color' => $c['primary']])

    <div class="n-head">
        <table style="border-collapse: collapse;">
            <tr>
                @if ($s['logo'])
                    <td style="padding: 0 4mm 0 0; vertical-align: middle;"><img src="{{ $s['logo'] }}" alt=""></td>
                @endif
                <td class="n-company" style="padding: 0; vertical-align: middle;">{{ $s['company']['name'] }}</td>
            </tr>
        </table>
    </div>

    @if ($s['seal']['show'])
        <div class="n-seal">
            <div class="seal">
                <img src="{{ $s['seal']['image'] }}" alt="">
                <div class="seal-text">{{ $s['seal']['text'] }}</div>
            </div>
        </div>
    @endif

    <div class="n-content">
        <div class="heading n-title">{!! $s['title'] !!}</div>
        @if ($s['subtitle'] !== '')
            <div class="n-subtitle">{!! $s['subtitle'] !!}</div>
        @endif
        @if ($s['name'] !== '')
            <div class="name n-name">{{ $s['name'] }}</div>
        @endif
        <div class="n-rule"></div>
        @if (count($s['paragraphs']) > 0)
            <div class="n-body">
                @foreach ($s['paragraphs'] as $paragraph)
                    <p>{!! $paragraph !!}</p>
                @endforeach
            </div>
        @endif
    </div>

    <div class="n-signs">
        @include('documents.certificates.partials.signatures', ['width' => $cw, 'align' => 'left', 'withSeal' => false])
    </div>
    <div class="n-foot">
        @include('documents.certificates.partials.band', ['width' => $cw])
    </div>
@endif
