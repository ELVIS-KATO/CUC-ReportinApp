<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
    .head { display: table; width: 100%; border-bottom: 2px solid #003365; padding-bottom: 6px; margin-bottom: 10px; }
    .head .logo { display: table-cell; width: 60px; vertical-align: middle; }
    .head .logo img { width: 52px; }
    .head .titles { display: table-cell; vertical-align: middle; }
    .conf { font-size: 8pt; letter-spacing: 1px; color: #555; text-transform: uppercase; }
    .lh { font-size: 7pt; color: #555; }
    h1 { font-size: 13pt; margin: 2px 0; color: #003365; text-transform: uppercase; }
    .meta { font-size: 8pt; color: #444; }
    .meta b { color: #111; }
    h2 { font-size: 10pt; color: #003365; text-transform: uppercase; margin: 14px 0 4px; border-bottom: 1px solid #ccc; }
    .caption { font-size: 9pt; font-weight: bold; margin: 8px 0 2px; color: #00585e; }
    table.grid { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.grid th, table.grid td { border: 0.6pt solid #999; padding: 3px 5px; font-size: 8pt; text-align: left; vertical-align: top; }
    table.grid th { background: #e8eef6; color: #003365; font-weight: bold; }
    td.num { text-align: right; }
    tr.totals td { font-weight: bold; background: #f2f5f9; }
    td.heading { font-weight: bold; background: #eef2f7; }
    .warn { margin-top: 12px; font-size: 8pt; }
    .footer { margin-top: 18px; font-size: 8pt; color: #444; }
    .sign { display: table; width: 100%; margin-top: 24px; }
    .sign div { display: table-cell; width: 33%; border-top: 1px solid #555; padding-top: 4px; font-size: 8pt; color: #333; }
    .review { color: #777; font-size: 7pt; text-transform: uppercase; }
</style>
</head>
<body>
<div class="head">
    @if($logo)<div class="logo"><img src="{{ $logo }}"></div>@endif
    <div class="titles">
        <div class="conf">{{ $conference }}</div>
        @foreach($letterhead ?? [] as $line)<div class="lh">{{ $line }}</div>@endforeach
        <h1>{{ $form_title }}</h1>
        <div class="meta">
            <b>Period:</b> {{ $period_label }} &nbsp;·&nbsp;
            <b>{{ $subject_level === 'zone' ? $level_names['zone'].'/'.$level_names['station'] : ($subject_level === 'church' ? $level_names['church'] : $level_names['district']) }}:</b> {{ $subject }} &nbsp;·&nbsp;
            <b>Reference:</b> {{ $reference_no }}
            <br><b>Submitted:</b> {{ $submitted_at ?? '—' }}{{ $submitted_by ? ' by '.$submitted_by : '' }}
            &nbsp;·&nbsp; <b>Date received:</b> {{ $received_at ?? '—' }}
        </div>
    </div>
</div>

@foreach($sections as $section)
    <h2>{{ $section['title'] }} @if($section['review_panel'] && $office_use_label !== '')<span class="review">{{ $office_use_label }}</span>@endif</h2>
    @foreach($section['tables'] as $table)
        @if(!empty($table['caption']))<div class="caption">{{ $table['caption'] }}</div>@endif
        <table class="grid">
            @if(!empty($table['group_header']))
            <tr>@foreach($table['group_header'] as $h)<th>{{ $h }}</th>@endforeach</tr>
            @endif
            <tr>@foreach($table['columns'] as $h)<th>{{ $h }}</th>@endforeach</tr>
            @foreach($table['rows'] as $row)
            <tr class="{{ str_starts_with($row[0] ?? '', '*totals*') ? 'totals' : '' }}">
                @foreach($row as $i => $cell)
                    @if($cell === '*heading*')
                        <td colspan="{{ count($table['columns']) }}" class="heading">{{ $row[$i+1] ?? '' }}</td>
                        @php break; @endphp
                    @else
                        <td>{{ str_starts_with((string) $cell, '*totals*') ? substr($cell, 8) : $cell }}</td>
                    @endif
                @endforeach
            </tr>
            @endforeach
        </table>
    @endforeach
@endforeach

@if(!empty($warnings))
<div class="warn">
    <b>Acknowledged warnings</b>
    <ul>
        @foreach($warnings as $w)
        <li>{{ $w['message'] }}@if($w['note']) — <i>{{ $w['note'] }}</i>@endif</li>
        @endforeach
    </ul>
</div>
@endif

<div class="sign">
    <div>Signature of person reporting</div>
    <div>Date</div>
    <div>Official stamp / received by</div>
</div>
@if (!empty($sign_off))
<div class="footer">
    <b>Treasurer:</b> {{ $sign_off['treasurer']['by'] ?? '—' }} {{ isset($sign_off['treasurer']['at']) ? substr($sign_off['treasurer']['at'], 0, 10) : '' }}
    &nbsp;·&nbsp; <b>Pastor:</b> {{ $sign_off['pastor']['by'] ?? '—' }} {{ isset($sign_off['pastor']['at']) ? substr($sign_off['pastor']['at'], 0, 10) : '' }}
</div>
@endif
<div class="footer">@if($footer_text !== ''){{ $footer_text }} — reference @else Reference @endif{{ $reference_no }}.@if (!empty($edited)) Edited {{ $edited['count'] }} time(s) after sending; last on {{ $edited['at'] }}{{ $edited['by'] ? ' by '.$edited['by'] : '' }}.@endif</div>
</body>
</html>
