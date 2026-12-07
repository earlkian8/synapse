{{--
    The signatures, side by side, each over a line at the same height, with the
    seal among them when the layout sets it there. A lone signatory beside the
    seal has the date across from it (`$s['dateCell']`). Each takes an equal
    share of the row, up to 66mm, and the row is centred in (or set at the
    start of) `$width` millimetres.
    Params: $width, $align ('center' | 'left'), $withSeal.
--}}
@php
    $cells = array_map(fn (array $person): array => ['type' => 'sign', 'person' => $person], $s['signatories']);

    if ($withSeal && $s['seal']['show']) {
        // Date, seal, signature — or the seal in the middle of the signatures.
        $at = $s['dateCell'] ? 0 : (int) ceil(count($cells) / 2);
        array_splice($cells, $at, 0, [['type' => 'seal', 'person' => null]]);

        if ($s['dateCell']) {
            array_unshift($cells, ['type' => 'date', 'person' => null]);
        }
    }

    $cellWidth = count($cells) === 0 ? 0 : min(66, $width / count($cells));
    $tableWidth = round($cellWidth * count($cells), 2);
    $offset = $align === 'center' ? round(($width - $tableWidth) / 2, 2) : 0;
@endphp
@if (count($cells) > 0)
    <table class="signs" style="width: {{ $tableWidth }}mm; margin-left: {{ $offset }}mm;">
        <tr>
            @foreach ($cells as $cell)
                <td style="width: {{ round($cellWidth, 2) }}mm; text-align: {{ $align }};">
                    @if ($cell['type'] === 'seal')
                        <div class="seal">
                            <img src="{{ $s['seal']['image'] }}" alt="">
                            <div class="seal-text">{{ $s['seal']['text'] }}</div>
                        </div>
                    @elseif ($cell['type'] === 'date')
                        <div class="sign-ink"><div class="sign-date">{{ $s['dateCell']['value'] }}</div></div>
                        <div class="sign-line"><div class="sign-title">Date</div></div>
                    @else
                        <div class="sign-ink">
                            @if ($cell['person']['signature'])
                                <img src="{{ $cell['person']['signature'] }}" alt="">
                            @endif
                        </div>
                        <div class="sign-line">
                            @if ($cell['person']['name'] !== '')
                                <div class="sign-name">{!! $cell['person']['name'] !!}</div>
                            @endif
                            @if ($cell['person']['title'] !== '')
                                <div class="sign-title">{!! $cell['person']['title'] !!}</div>
                            @endif
                        </div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
@endif
