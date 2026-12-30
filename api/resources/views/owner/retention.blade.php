@use('App\Support\Owner\Format')
@extends('owner.layout')

{{-- L340.4 (D47): the retention of givers' names per conference, and its confirmation. No name and no figure. --}}
@section('content')
<h1>{{ __('owner.nav.retention') }}</h1>
<p class="muted">{{ __('owner.retention.intro') }}</p>
<p class="warning">{{ __('owner.retention.effect') }}</p>
@foreach ($conferences as $conference)
  <h2>{{ $conference['name'] }}</h2>
  <div class="card">
    <div class="table-wrap"><table>
      <thead><tr><th>{{ __('owner.retention.record_type') }}</th><th>{{ __('owner.retention.kept_for') }}</th><th>{{ __('owner.retention.then') }}</th></tr></thead>
      <tbody>
      @foreach ($conference['rules'] as $rule)
        <tr><td>{{ __('owner.retention.types.'.$rule['type']) }}</td>
          <td>{{ __('owner.retention.years', ['years' => $rule['years']]) }}</td>
          <td>{{ __('owner.retention.actions.'.$rule['action']) }}</td></tr>
      @endforeach
      </tbody>
    </table></div>
    @if ($conference['kept'])
      <p class="muted">{{ __('owner.retention.kept_effect') }}</p>
    @endif
    <dl class="facts">
      <dt>{{ __('owner.retention.state') }}</dt>
      <dd>@if ($conference['confirmed'])<span class="pill good">{{ __('owner.retention.confirmed') }}</span>@else<span class="pill warn">{{ __('owner.retention.not_confirmed') }}</span>@endif</dd>
      <dt>{{ __('owner.retention.last_change') }}</dt>
      <dd>{{ $conference['change'] === null ? __('owner.retention.never') : __('owner.retention.changes.'.$conference['change'], ['at' => Format::time($conference['changed_at'])]) }}</dd>
    </dl>
    {{-- L340.6: each change behind a confirm page. --}}
    @php($action = $conference['confirmed'] ? 'withdraw' : 'confirm')
    <div class="actions"><a class="button" href="/retention/confirm?{{ http_build_query(['conference_id' => $conference['id'], 'action' => $action]) }}">{{ __("owner.retention.{$action}") }}</a></div>
  </div>
@endforeach
@if ($conferences === [])
  <p class="muted">{{ __('owner.none') }}</p>
@endif
@endsection
