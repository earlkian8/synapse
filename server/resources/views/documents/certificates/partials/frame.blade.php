{{--
    The frame around the page: a single or double rule in `$color`, with a
    hairline in the accent inside a double one and, when ornate, a flourish in
    each corner. Params: $color.
--}}
@php
    $in = $s['inset'];
    $rule = $s['border'] === 'single' ? '1.1pt solid' : '3.4pt double';
    $hairline = round($in + 2.8, 2);
    $corner = round($in + 3.6, 2);
@endphp
@if ($s['border'] !== 'none')
    <div class="frame" style="left: {{ $in }}mm; top: {{ $in }}mm; right: {{ $in }}mm; bottom: {{ $in }}mm; border: {{ $rule }} {{ $color }};"></div>
    @if ($s['border'] !== 'single')
        <div class="frame" style="left: {{ $hairline }}mm; top: {{ $hairline }}mm; right: {{ $hairline }}mm; bottom: {{ $hairline }}mm; border: 0.5pt solid {{ $s['c']['accent'] }};"></div>
    @endif
    @if ($s['border'] === 'ornate')
        <img class="corner" src="{{ $s['ornaments']['tl'] }}" style="left: {{ $corner }}mm; top: {{ $corner }}mm;" alt="">
        <img class="corner" src="{{ $s['ornaments']['tr'] }}" style="right: {{ $corner }}mm; top: {{ $corner }}mm;" alt="">
        <img class="corner" src="{{ $s['ornaments']['bl'] }}" style="left: {{ $corner }}mm; bottom: {{ $corner }}mm;" alt="">
        <img class="corner" src="{{ $s['ornaments']['br'] }}" style="right: {{ $corner }}mm; bottom: {{ $corner }}mm;" alt="">
    @endif
@endif
