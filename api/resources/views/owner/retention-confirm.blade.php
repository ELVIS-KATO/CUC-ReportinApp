@use('App\Support\Owner\Format')
@extends('owner.layout')

{{-- L340.6 (D47): the confirm page of a retention change: what the next run removes, from which year and when (L340.8). No name and no figure. --}}
@section('content')
<h1>{{ $title }}</h1>
<div class="card">
  @if ($action === 'confirm' && $conference['kept'])
    {{-- D101 (L342.6): while the action is keep, the run removes nothing. --}}
    <p>{{ __('owner.retention.confirm_kept', ['conference' => $conference['name']]) }}</p>
  @elseif ($action === 'confirm')
    <p>{{ __('owner.retention.confirm_text', ['conference' => $conference['name'], 'date' => Format::time($conference['next_run_at']), 'year' => $conference['last_year']]) }}</p>
    <p>{{ __('owner.retention.confirm_reach') }}</p>
    <p class="warning">{{ __('owner.retention.confirm_years') }}</p>
  @else
    <p>{{ __('owner.retention.withdraw_text', ['conference' => $conference['name']]) }}</p>
  @endif
  <dl class="facts">
    @foreach ($conference['rules'] as $rule)
      <dt>{{ __('owner.retention.types.'.$rule['type']) }}</dt>
      <dd>{{ __('owner.retention.years', ['years' => $rule['years']]) }} · {{ __('owner.retention.actions.'.$rule['action']) }}</dd>
    @endforeach
    @if ($action === 'confirm' && ! $conference['kept'])
      <dt>{{ __('owner.retention.next_run') }}</dt>
      <dd>{{ Format::time($conference['next_run_at']) }}</dd>
      <dt>{{ __('owner.retention.removes') }}</dt>
      <dd>{{ __('owner.retention.removes_year', ['year' => $conference['last_year']]) }}</dd>
    @endif
  </dl>
  <form method="post" action="/retention" class="stack">
    @csrf
    <input type="hidden" name="conference_id" value="{{ $conference['id'] }}">
    <input type="hidden" name="confirmed" value="{{ $action === 'confirm' ? '1' : '0' }}">
    <label>{{ __('owner.retention.note') }}<span class="hint">{{ __('owner.retention.note_hint') }}</span>
      <textarea name="note" required minlength="2" maxlength="500">{{ old('note') }}</textarea></label>
    <div class="actions">
      <button type="submit" @class(['danger' => $action === 'confirm'])>{{ __("owner.retention.{$action}") }}</button>
      <a href="/retention">{{ __('owner.cancel') }}</a>
    </div>
  </form>
</div>
@endsection
