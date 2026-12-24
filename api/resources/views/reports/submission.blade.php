{{--
    The PDF of one report: the paper model (L109, App\Services\Export\PaperData) drawn as the paper
    original (D9). $print comes from App\Services\Export\PaperPrint (view composer). Table headers
    repeat on every page; no generic signature or stamp block (D3); never a late mark (D53).
    A block may carry its own size (`font_pt`, `line_pt`): a table that does not fit at the form's
    size (ColumnFit) and every block of a church sheet that fits its page only smaller (SheetFit).
--}}
@use('App\Services\Export\PaperPrint')
@php
    $m = $page['margins_mm'];
    $font = $page['font_pt'];
    $small = max(6, $font - 2);
    $footerBottom = max(3, $m['bottom'] - 3);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale ?? 'en' }}">
<head>
<meta charset="utf-8">
<style>
    @page { size: {{ $page['size'] }} {{ $page['orientation'] }}; margin: {{ $m['top'] }}mm {{ $m['right'] }}mm {{ $m['bottom'] }}mm {{ $m['left'] }}mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $font }}pt; color: #111; line-height: 1.25; }
    /* The footer band of every page sits in the bottom margin (at least FOOTER_MM of PaperData): the
       QR code of the verify link (L132) beside the reference, version and verify link. */
    .pfoot { position: fixed; left: 0; right: 0; bottom: -{{ $footerBottom }}mm; font-size: {{ $small }}pt; color: #444; line-height: 1.15; }
    .pfoot table { width: 100%; border-collapse: collapse; }
    .pfoot td { padding: 0; vertical-align: bottom; }
    .pfoot td.pqr { width: {{ PaperPrint::QR_MM + 2 }}mm; }
    .pfoot td.pqr img { width: {{ PaperPrint::QR_MM }}mm; height: {{ PaperPrint::QR_MM }}mm; display: block; }
    .head { display: table; width: 100%; border-bottom: 1.4pt solid #003365; padding-bottom: 4px; margin-bottom: 6px; }
    .head .logo { display: table-cell; width: 16mm; vertical-align: middle; }
    .head .logo img { width: 14mm; }
    .head .titles { display: table-cell; vertical-align: middle; text-align: center; }
    .conf { font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
    .lh { font-size: {{ $small }}pt; color: #444; }
    h1 { font-size: {{ $font + 3 }}pt; margin: 3px 0 1px; text-align: center; text-transform: uppercase; }
    .subtitle { text-align: center; font-weight: bold; margin-bottom: 3px; }
    table.tb { width: 100%; border-collapse: collapse; margin: 3px 0 4px; }
    table.tb td { padding: 1px 4px 1px 0; vertical-align: bottom; }
    .meta { font-size: {{ $small }}pt; color: #333; margin: 2px 0 6px; }
    h2 { font-size: {{ $font + 1 }}pt; margin: 9px 0 3px; text-transform: uppercase; page-break-after: avoid; }
    h2.caption { font-size: {{ $font + 1 }}pt; border-bottom: 0.8pt solid #333; padding-bottom: 1px; }
    h3 { font-size: {{ $font }}pt; margin: 7px 0 2px; page-break-after: avoid; }
    .office { font-weight: normal; font-size: {{ $small }}pt; color: #555; text-transform: none; }
    .instructions { font-style: italic; margin: 0 0 3px; page-break-after: avoid; }
    /* Fixed layout: the column weights (placed by PaperPrint) decide the widths, never a long word,
       so every column stays on the page (D44); long words and numbers wrap. The first row is a
       zero-height row of one cell per column, as fixed layout takes the widths from the first row. */
    table.grid { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 2px 0 6px; }
    table.grid th, table.grid td { border: 0.6pt solid #333; padding: 2px 3px; vertical-align: top; overflow-wrap: anywhere; }
    table.grid tr.sizer th { border: none; padding: 0; height: 0; font-size: 0; line-height: 0; background: none; }
    table.grid th { font-weight: bold; text-align: center; vertical-align: middle; background: #f0f0f0; }
    table.grid thead { display: table-header-group; }
    table.grid tr { page-break-inside: avoid; }
    /* A table never leaves its header, or a heading row, alone at the foot of a page: the header
       stays with the first rows, and the totals row with the last one. */
    table.grid thead tr, table.grid tr.lead, table.grid tr.heading, table.grid tr.before-totals { page-break-after: avoid; }
    /* A header too tall to share a page with its first rows prints once and the rows flow (R1). */
    table.grid thead.once { display: table-row-group; }
    table.grid thead.once tr { page-break-after: auto; }
    td.heading { font-weight: bold; background: #f6f6f6; }
    tr.totals td { font-weight: bold; }
    td.calc { background: #fafafa; }
    td.dotted { height: {{ round($font * 0.55, 1) }}mm; }
    .a-left { text-align: left; } .a-center { text-align: center; } .a-right { text-align: right; }
    table.lines { width: 100%; border-collapse: collapse; margin: 1px 0 5px; }
    table.lines td { padding: 2px 4px 2px 0; vertical-align: bottom; }
    table.lines td.lab { width: 55%; }
    table.lines tr.h td { font-weight: bold; padding-top: 5px; }
    table.lines tr.h, table.lines tr.lead { page-break-after: avoid; }
    .dots { border-bottom: 0.7pt dotted #333; }
    .val { border-bottom: 0.4pt dotted #999; }
    .narr { margin: 3px 0 6px; }
    .narr .lab { font-weight: bold; }
    .narr .text { white-space: pre-wrap; margin: 2px 0; }
    .ruled { border-bottom: 0.7pt dotted #333; height: {{ round($font * 0.6, 1) }}mm; }
    .note { margin: 3px 0 5px; }
    .note.instructions-note { font-style: italic; }
    table.sign { width: 100%; border-collapse: collapse; margin: 6px 0 8px; }
    table.sign td { padding: 4px 6px 2px 0; vertical-align: bottom; }
    /* A sign-off never starts a page alone: it moves to the next page with at least the last row or
       item before it (and, by the rules above, that block's heading). It never splits. */
    table.sign { page-break-before: avoid; page-break-inside: avoid; }
    table.sign tr { page-break-inside: avoid; }
    .with-prev { page-break-before: avoid; }
    .confirmed { font-size: {{ $small }}pt; color: #555; }
    .keep { page-break-inside: avoid; }
    .pb { page-break-before: always; height: 0; }
    .warn { margin-top: 8px; font-size: {{ $small }}pt; }
</style>
</head>
<body>
<div class="pfoot"><table><tr>@if($print['qr'])<td class="pqr"><img class="qr" src="{{ $print['qr'] }}" alt=""></td>@endif<td>{{ $print['footer_line'] }}</td></tr></table></div>

<div class="head">
    @if($print['logo_path'])<div class="logo"><img src="{{ $print['logo_path'] }}" alt=""></div>@endif
    <div class="titles">
        <div class="conf">{{ $letterhead['conference'] }}</div>
        @foreach($letterhead['lines'] as $line)<div class="lh">{{ $line }}</div>@endforeach
    </div>
</div>

<h1>{{ $title }}</h1>
@if($subtitle)<div class="subtitle">{{ $subtitle }}</div>@endif

@if(!empty($title_block))
<table class="tb"><tr>
    @foreach($title_block as $item)
        <td><b>{{ $item['label'] }}:</b> @if($item['value'] !== null){{ $item['value'] }}@else<span class="dots">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span>@endif</td>
        @if($loop->iteration % 3 === 0 && !$loop->last)</tr><tr>@endif
    @endforeach
</tr></table>
@endif

<div class="meta">
    @foreach($print['meta_lines'] as $line)
        @foreach($line as $part)@if($part['label'] !== '')<b>{{ $part['label'] }}:</b> @endif{{ $part['value'] }}@if(!$loop->last) &nbsp;·&nbsp; @endif @endforeach
        @if(!$loop->last)<br>@endif
    @endforeach
</div>

@foreach($print['groups'] as $group)
<div class="{{ trim(($group['keep'] ? 'keep' : '').' '.(! empty($group['with_prev']) ? 'with-prev' : '')) }}">
@foreach($group['blocks'] as $block)
    @php
        // The block's own size (SheetFit, ColumnFit), else the form's.
        $bfont = (float) ($block['font_pt'] ?? $font);
        $bstyle = PaperPrint::blockStyle($block);
    @endphp
    @switch($block['kind'])
        @case('page_break')
            <div class="pb"></div>
            @break

        @case('section_title')
            @if(!empty($block['caption']))
                <h2 class="caption"@if($bstyle !== '') style="{{ PaperPrint::blockStyle($block, 1) }}"@endif>{{ PaperPrint::sectionHeading($block) }}</h2>
            @elseif(!empty($block['block']))
                <h3 @if($bstyle !== '') style="{{ $bstyle }}"@endif>{{ PaperPrint::sectionHeading($block) }}@if($block['review_panel'] && $letterhead['office_use_label'] !== '') <span class="office">{{ $letterhead['office_use_label'] }}</span>@endif</h3>
            @elseif(PaperPrint::sectionHeading($block) !== '')
                <h2 @if($bstyle !== '') style="{{ PaperPrint::blockStyle($block, 1) }}"@endif>{{ PaperPrint::sectionHeading($block) }}@if($block['review_panel'] && $letterhead['office_use_label'] !== '') <span class="office">{{ $letterhead['office_use_label'] }}</span>@endif</h2>
            @endif
            @if($block['instructions'])<div class="instructions"@if($bstyle !== '') style="{{ $bstyle }}"@endif>{{ $block['instructions'] }}</div>@endif
            @break

        @case('table')
            @php $t = PaperPrint::placeTable($block); @endphp
            @php
                $dataRows = count($t['rows']);
                $rowClass = function (int $i, array $row) use ($dataRows, $t) {
                    $classes = [];
                    if ($i < PaperPrint::LEAD_ROWS - 1) { $classes[] = 'lead'; }
                    if ($row['kind'] === 'heading') { $classes[] = 'heading'; }
                    if ($t['totals'] && $i === $dataRows - 1) { $classes[] = 'before-totals'; }
                    return implode(' ', $classes);
                };
            @endphp
            {{-- A table whose figures do not fit across the page prints smaller (ColumnFit, D44, R1). --}}
            <table class="grid"@if($bstyle !== '') style="{{ $bstyle }}"@endif>
                <thead class="{{ ($block['repeat_header'] ?? true) ? '' : 'once' }}">
                    <tr class="sizer">@foreach($t['widths'] as $w)<th style="width: {{ $w }}%"></th>@endforeach</tr>
                    @foreach($t['header'] as $hr)
                    <tr>@foreach($hr as $h)<th colspan="{{ $h['colspan'] }}" rowspan="{{ $h['rowspan'] }}" style="width: {{ $h['width'] }}%">{{ $h['text'] }}</th>@endforeach</tr>
                    @endforeach
                </thead>
                <tbody>
                    @foreach($t['rows'] as $row)
                    <tr class="{{ $rowClass($loop->index, $row) }}">@foreach($row['cells'] as $c)<td colspan="{{ $c['colspan'] }}" style="width: {{ $c['width'] }}%" class="{{ $c['kind'] === 'heading' ? 'heading a-left' : $c['kind'].' a-'.$c['align'] }}">{{ $c['text'] ?? '' }}</td>@endforeach</tr>
                    @endforeach
                    @if($t['totals'])
                    <tr class="totals">@foreach($t['totals'] as $c)<td colspan="{{ $c['colspan'] }}" style="width: {{ $c['width'] }}%" class="{{ $c['kind'] === 'heading' ? 'a-left' : $c['kind'].' a-'.$c['align'] }}">{{ $c['text'] ?? '' }}</td>@endforeach</tr>
                    @endif
                </tbody>
            </table>
            @break

        @case('lines')
            <table class="lines"@if($bstyle !== '') style="{{ $bstyle }}"@endif>
                @foreach($block['items'] as $item)
                    @if(!empty($item['heading']))
                        <tr class="h"><td colspan="2">{{ $item['no'] ? $item['no'].'. ' : '' }}{{ $item['label'] }}</td></tr>
                    @else
                        <tr class="{{ $loop->index < PaperPrint::LEAD_ROWS - 1 ? 'lead' : '' }}"><td class="lab">{{ $item['no'] ? $item['no'].'. ' : '' }}{{ PaperPrint::lineLabel($item['label']) }}</td>
                            <td class="{{ $item['value'] === null ? 'dots' : 'val' }}">{{ $item['value'] ?? '' }}&nbsp;</td></tr>
                    @endif
                @endforeach
            </table>
            @break

        @case('narrative')
            @php
                $chars = max(30, (int) (($page['width_mm'] - $m['left'] - $m['right']) / ($bfont * 0.19)));
                $used = $block['text'] === null ? 0 : max(1, (int) ceil(mb_strlen($block['text']) / $chars) + substr_count($block['text'], "\n"));
                $left = max(0, $block['lines'] - $used);
            @endphp
            <div class="narr"@if($bstyle !== '') style="{{ $bstyle }}"@endif>
                <div class="lab">{{ $block['label'] }}</div>
                @if($block['text'] !== null)<div class="text val">{{ $block['text'] }}</div>@endif
                @for($i = 0; $i < $left; $i++)<div class="ruled"@if($bstyle !== '') style="height: {{ round($bfont * 0.6, 1) }}mm"@endif></div>@endfor
            </div>
            @break

        @case('note')
            <div class="note{{ ($block['role'] ?? null) === 'instructions' ? ' instructions-note' : '' }}"@if($bstyle !== '') style="{{ $bstyle }}"@endif>{{ $block['text'] }}</div>
            @break

        @case('sign_off')
            <table class="sign"@if($bstyle !== '') style="{{ $bstyle }}"@endif>
                @foreach($block['entries'] as $e)
                <tr>
                    <td style="width: 34%"><b>{{ $e['label'] }}</b></td>
                    <td style="width: 38%">{{ __('cuc.print.name', [], $locale ?? 'en') }}: @if($e['name'])<span class="val">{{ $e['name'] }}</span> <span class="confirmed"@if($bstyle !== '') style="font-size: {{ max(6, $bfont - 2) }}pt"@endif>({{ __('cuc.print.confirmed', [], $locale ?? 'en') }})</span>@else<span class="dots">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span>@endif</td>
                    <td style="width: 28%">{{ __('cuc.print.date', [], $locale ?? 'en') }}: @if($e['at'])<span class="val">{{ PaperPrint::dateTime($e['at']) }}</span>@else<span class="dots">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span>@endif</td>
                </tr>
                @endforeach
            </table>
            @break
    @endswitch
@endforeach
</div>
@endforeach

@if(!empty($warnings))
<div class="warn">
    <b>{{ __('cuc.print.warnings', [], $locale ?? 'en') }}</b>
    <ul>
        @foreach($warnings as $w)
        <li>{{ $w['message'] }}@if($w['note']) — <i>{{ $w['note'] }}</i>@endif</li>
        @endforeach
    </ul>
</div>
@endif
</body>
</html>
