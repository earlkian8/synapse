{{--
    Your own artwork (ADR 0111): the page is the company's picture, drawn by
    the sheet as its background at full strength, and each element is set in
    the box the company placed it in — worked out, in millimetres and fitted,
    by App\Support\Certificates\CertificateArtwork. A box clips what it holds,
    so nothing can run over the artwork. A text box is a one-cell table, the
    way the PDF renderer aligns a text to the box's top, middle or foot.
    Params: $part ('style' | 'body').
--}}
@if ($part === 'style')
    .aw { position: absolute; overflow: hidden; }
    .aw-cell { border-collapse: collapse; table-layout: fixed; }
    .aw-cell td { padding: 0; }
    .aw-text p { margin: 0; }
    .aw-nowrap { white-space: nowrap; }
    .aw-signs { border-collapse: collapse; table-layout: fixed; }
    .aw-signs td { padding: 0 2mm; vertical-align: bottom; }
    .aw-ink { overflow: hidden; }
    .aw-qr { position: absolute; background: #FFFFFF; padding: 1.2mm; }
    .aw-qr img { display: block; }
    .aw-caption { position: absolute; }
    .aw-logo { position: absolute; }
@else
    @foreach ($s['artwork'] as $el)
        @if ($el['type'] === 'text')
            <div class="aw" style="left: {{ $el['left'] }}mm; top: {{ $el['top'] }}mm; width: {{ $el['width'] }}mm; height: {{ $el['height'] }}mm;">
                <table class="aw-cell" style="width: {{ $el['width'] }}mm; height: {{ $el['height'] }}mm;">
                    <tr>
                        <td class="aw-text{{ $el['nowrap'] ? ' aw-nowrap' : '' }}" style="height: {{ $el['height'] }}mm; vertical-align: {{ $el['valign'] }}; text-align: {{ $el['align'] }}; font-family: {!! $el['font'] !!}; font-size: {{ $el['pt'] }}pt; line-height: {{ $el['lh'] }}; color: {{ $el['color'] }}; font-weight: {{ $el['bold'] ? 'bold' : 'normal' }};">
                            @foreach ($el['paragraphs'] as $paragraph)
                                <p @if (! $loop->first) style="margin-top: {{ $el['gap'] }}mm;" @endif>{!! $paragraph !!}</p>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </div>
        @elseif ($el['type'] === 'signatures')
            <div class="aw" style="left: {{ $el['left'] }}mm; top: {{ $el['top'] }}mm; width: {{ $el['width'] }}mm; height: {{ $el['height'] }}mm;">
                <table class="aw-cell" style="width: {{ $el['width'] }}mm; height: {{ $el['height'] }}mm;">
                    <tr>
                        <td style="height: {{ $el['height'] }}mm; vertical-align: {{ $el['valign'] }};">
                            <table class="aw-signs" style="width: {{ $el['row'] }}mm; margin-left: {{ $el['offset'] }}mm;">
                                <tr>
                                    @foreach ($el['signatories'] as $person)
                                        <td style="width: {{ $el['cell'] }}mm; text-align: {{ $el['align'] }}; font-family: {!! $el['font'] !!}; color: {{ $el['color'] }};">
                                            @if ($el['ink'] > 0)
                                                <div class="aw-ink" style="height: {{ $el['ink'] }}mm;">
                                                    @if ($person['signature'])
                                                        <img src="{{ $person['signature'] }}" alt="" style="max-height: {{ $el['ink'] }}mm; max-width: 100%;">
                                                    @endif
                                                </div>
                                            @endif
                                            <div style="border-top: 0.6pt solid {{ $el['rule'] }}; padding-top: 1.2mm;">
                                                @if ($person['name'] !== '')
                                                    <div style="font-weight: bold; font-size: {{ $el['pt'] }}pt; line-height: {{ $el['lh'] }};">{!! $person['name'] !!}</div>
                                                @endif
                                                @if ($person['title'] !== '')
                                                    <div style="font-size: {{ $el['titlePt'] }}pt; line-height: {{ $el['lh'] }};">{!! $person['title'] !!}</div>
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </div>
        @elseif ($el['type'] === 'qr')
            <div class="aw-qr" style="left: {{ $el['qrLeft'] }}mm; top: {{ $el['qrTop'] }}mm; width: {{ $el['qrSize'] }}mm; height: {{ $el['qrSize'] }}mm;">
                <img src="{{ $el['image'] }}" alt="" style="width: {{ $el['qrImage'] }}mm; height: {{ $el['qrImage'] }}mm;">
            </div>
            @if ($el['caption'])
                <div class="aw-caption" style="left: {{ $el['left'] }}mm; top: {{ $el['caption']['top'] }}mm; width: {{ $el['width'] }}mm; text-align: {{ $el['align'] }}; font-family: {!! $el['caption']['font'] !!}; font-size: {{ $el['caption']['pt'] }}pt; line-height: {{ $el['caption']['lh'] }}; color: {{ $el['color'] }};">
                    <div class="aw-nowrap">Code <strong>{{ $el['caption']['code'] }}</strong></div>
                    <div class="aw-nowrap">{{ $el['caption']['address'] }}</div>
                </div>
            @endif
        @elseif ($el['type'] === 'logo')
            <img class="aw-logo" src="{{ $el['src'] }}" alt="" style="left: {{ $el['imgLeft'] }}mm; top: {{ $el['imgTop'] }}mm; width: {{ $el['imgWidth'] }}mm; height: {{ $el['imgHeight'] }}mm;">
        @endif
    @endforeach
@endif
