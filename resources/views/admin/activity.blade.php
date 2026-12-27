@extends('layouts.app')
@section('title', __('Activity log'))
@section('content')
<div class="page-intro"><div><span class="section-label">{{ __('Administration') }}</span><h2>{{ __('A trace of important changes.') }}</h2><p>{{ __('User, time, action, record, and network address for workspace audit events.') }}</p></div></div>
<section class="panel table-responsive"><table class="table align-middle"><thead><tr><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Description') }}</th><th>{{ __('IP address') }}</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $log->created_at->format('M j, Y H:i:s') }}</td><td>{{ $log->user?->name ?? __('System')  }}</td><td><span class="mono">{{ $log->action }}</span></td><td>{{ $log->description }}@if($log->subject_type)<small class="d-block text-muted">{{ class_basename($log->subject_type) }} #{{ $log->subject_id }}</small>@endif</td><td class="mono">{{ $log->ip_address }}</td></tr>@empty<tr><td colspan="5"><div class="empty-state"><p>{{ __('No activity has been logged yet.') }}</p></div></td></tr>@endforelse</tbody></table></section>{{ $logs->links() }}
@endsection
