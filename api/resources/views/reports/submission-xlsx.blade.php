<table>
    <tr><td colspan="4"><b>{{ $conference }}</b></td></tr>
@foreach($letterhead ?? [] as $line)
    <tr><td colspan="4">{{ $line }}</td></tr>
@endforeach
    <tr><td colspan="4"><b>{{ $form_title }}</b></td></tr>
    <tr><td>Period: {{ $period_label }}</td><td>{{ $subject_level === 'zone' ? $level_names['zone'] : $level_names['district'] }}: {{ $subject }}</td><td colspan="2">Reference: {{ $reference_no }}</td></tr>
    <tr><td>Submitted: {{ $submitted_at ?? '—' }}{{ $submitted_by ? ' by '.$submitted_by : '' }}</td><td>Received: {{ $received_at ?? '—' }}</td><td colspan="2"></td></tr>
    <tr></tr>
@foreach($sections as $section)
    <tr><td colspan="4"><b>{{ $section['title'] }}</b></td></tr>
    @foreach($section['tables'] as $table)
        @if(!empty($table['caption']))<tr><td colspan="4"><b>{{ $table['caption'] }}</b></td></tr>@endif
        <tr>@foreach($table['columns'] as $h)<td><b>{{ $h }}</b></td>@endforeach</tr>
        @foreach($table['rows'] as $row)
        <tr>
            @if(($row[0] ?? '') === '*heading*')
                <td colspan="{{ count($table['columns']) }}"><b>{{ $row[1] ?? '' }}</b></td>
            @else
                @foreach($row as $cell)<td>{{ str_starts_with((string) $cell, '*totals*') ? substr($cell, 8) : $cell }}</td>@endforeach
            @endif
        </tr>
        @endforeach
        <tr></tr>
    @endforeach
@endforeach
@foreach($warnings as $w)
    <tr><td colspan="4">Warning: {{ $w['message'] }}@if($w['note']) — {{ $w['note'] }}@endif</td></tr>
@endforeach
</table>
