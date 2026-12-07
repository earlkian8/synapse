{{--
    One certificate (ADR 0111), as the PDF renderer and a browser both draw it.
    Everything is worked out by App\Support\Certificates\CertificateSheet and
    placed here in millimetres on a page of fixed size. Only CSS the PDF
    renderer draws is used: no variables, no flex, no transforms. Every line
    height goes through `$s['lh']`, which makes a line as tall in the PDF as in
    the browser.
--}}
@php
    $c = $s['c'];
    $lh = $s['lh'];
    $ink = round(13 * max($s['scale'], 0.85), 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $s['documentTitle'] }}</title>
    <style>
        {!! $s['fontFaces'] !!}
        @page { margin: 0; size: {{ $s['w'] }}mm {{ $s['h'] }}mm; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { background: {{ $c['surface'] }}; }
        .sheet {
            position: relative; overflow: hidden;
            width: {{ $s['w'] }}mm; height: {{ $s['h'] }}mm;
            background: {{ $c['surface'] }}; color: {{ $c['text'] }};
            font-family: {!! $s['font']['body'] !!}; font-size: {{ $s['pt']['body'] }}pt; line-height: {{ round(1.4 * $lh['body'], 3) }};
        }
        p { margin: 0; }
        img { border: 0; }
        strong { font-weight: bold; }
        em { font-style: italic; }
        .heading { font-family: {!! $s['font']['heading'] !!}; font-weight: bold; line-height: {{ round(1.12 * $lh['heading'], 3) }}; }
        .name { font-family: {!! $s['font']['name'] !!}; line-height: {{ round(1.2 * $lh['name'], 3) }}; }
        .bg { position: absolute; left: 0; top: 0; width: {{ $s['w'] }}mm; height: {{ $s['h'] }}mm; opacity: {{ $s['backgroundOpacity'] }}; }
        .frame { position: absolute; }
        .corner { position: absolute; width: {{ $s['cornerSize'] }}mm; height: {{ $s['cornerSize'] }}mm; }

        /* Signatures, shared by every layout: each over a line at the same height. */
        table.signs { border-collapse: collapse; table-layout: fixed; }
        table.signs td { vertical-align: top; padding: 0 3mm; }
        .sign-ink { height: {{ $ink }}mm; overflow: hidden; }
        .sign-ink img { max-height: {{ $ink }}mm; max-width: 100%; }
        .sign-date { padding-top: {{ round($ink - 6, 2) }}mm; font-size: {{ $s['pt']['sign'] }}pt; font-weight: bold; line-height: {{ round(1.3 * $lh['body'], 3) }}; }
        .sign-line { border-top: 0.6pt solid {{ $c['line'] }}; padding-top: 1.4mm; }
        .sign-name { font-weight: bold; font-size: {{ $s['pt']['sign'] }}pt; line-height: {{ round(1.25 * $lh['body'], 3) }}; }
        .sign-title { font-size: {{ $s['pt']['signTitle'] }}pt; color: {{ $c['muted'] }}; line-height: {{ round(1.3 * $lh['body'], 3) }}; }
        .seal { position: relative; width: {{ $s['seal']['size'] }}mm; height: {{ $s['seal']['size'] }}mm; margin: {{ round($ink - $s['seal']['size'] / 2, 2) }}mm auto 0; }
        .seal img { position: absolute; left: 0; top: 0; width: {{ $s['seal']['size'] }}mm; height: {{ $s['seal']['size'] }}mm; }
        @php
            $sealRatio = mb_strlen($s['seal']['text']) > 3 ? 0.11 : 0.15;
            $sealFont = $s['seal']['size'] * $sealRatio;
        @endphp
        .seal-text {
            position: absolute; left: 0; width: {{ $s['seal']['size'] }}mm;
            top: {{ round($s['seal']['size'] / 2 - $sealFont * 0.5, 2) }}mm;
            text-align: center; color: {{ $c['sealRing'] }};
            font-family: {!! $s['font']['heading'] !!}; font-weight: bold;
            font-size: {{ round($sealFont * 2.835, 2) }}pt; line-height: {{ round(1 * $lh['heading'], 3) }};
        }

        /* The small print: number, dates, and how to check it. */
        .meta { font-size: {{ $s['pt']['meta'] }}pt; line-height: {{ round(1.5 * $lh['body'], 3) }}; color: {{ $c['muted'] }}; }
        .meta-label { color: {{ $c['muted'] }}; }
        .meta-value { color: {{ $c['text'] }}; font-weight: bold; }
        .qr-box { background: #FFFFFF; padding: 1.2mm; }
        .qr-box img { display: block; width: {{ $s['qr']['size'] ?? 20 }}mm; height: {{ $s['qr']['size'] ?? 20 }}mm; }
        .verify { font-size: {{ $s['pt']['label'] }}pt; line-height: {{ round(1.4 * $lh['body'], 3) }}; color: {{ $c['muted'] }}; }
        .verify strong { color: {{ $c['text'] }}; letter-spacing: 0.4pt; }

        @include('documents.certificates.layouts.'.$s['layout'], ['part' => 'style'])
    </style>
</head>
<body>
    <div class="sheet">
        @if ($s['background'])
            <img class="bg" src="{{ $s['background'] }}" alt="">
        @endif

        @include('documents.certificates.layouts.'.$s['layout'], ['part' => 'body'])
    </div>
</body>
</html>
