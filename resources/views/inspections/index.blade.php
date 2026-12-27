@extends('layouts.app')
@section('title', __('Inspections'))

@section('content')
<div class="page-intro">
    <div><span class="section-label">{{ __('Operations') }}</span><h2>{{ __('Condition, clearly agreed.') }}</h2><p>{{ __('Schedule visits, record room notes, and sign completed inspection records.') }}</p></div>
    @if(in_array(auth()->user()->role, ['owner', 'staff']))
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newInspection"><i class="bi bi-plus-lg me-1"></i>{{ __('Schedule inspection') }}</button>
    @endif
</div>
<form class="filter-bar" method="GET">
    <select class="form-select" name="status"><option value="">{{ __('All inspections') }}</option>
        @foreach(['scheduled', 'in_progress', 'completed', 'signed', 'cancelled'] as $status)
            <option value="{{ $status }}" @selected(request('status') === $status)>{{ __(ucfirst(str_replace('_', ' ', $status))) }}</option>
        @endforeach
    </select>
    <button class="btn btn-outline-secondary">{{ __('Filter') }}</button>
</form>
<div class="content-stack">
@forelse($inspections as $inspection)
    @php
        $canUpdate = auth()->user()->isManager() || (auth()->user()->role === 'maintainer' && $inspection->inspector_id === auth()->id());
    @endphp
    <section class="panel">
        <div class="panel-header"><div><span class="section-label">{{ $inspection->unit->property->name }} · {{ $inspection->unit->unit_number }}</span><h2>{{ __(ucfirst(str_replace('_', ' ', $inspection->type))) }} {{ __('inspection') }}</h2></div><span class="badge-status badge-{{ in_array($inspection->status, ['completed', 'signed']) ? 'paid' : 'pending' }}">{{ __(ucfirst(str_replace('_', ' ', $inspection->status))) }}</span></div>
        <div class="panel-body">
            <p class="text-muted small">Scheduled {{ $inspection->scheduled_at->format('M j, Y · H:i') }}@if($inspection->lease?->tenant) · {{ $inspection->lease->tenant->name }}@endif</p>
            @if(auth()->user()->role === 'tenant' && !$inspection->signed_at)
                <form method="POST" action="{{ route('inspections.sign', $inspection) }}" data-confirm="{{ __('Sign this inspection and confirm that the room notes are accurate?') }}">
                    @csrf
                    <div class="row g-3">
                        @foreach($inspection->rooms ?? [] as $room => $note)
                            <div class="col-md-6"><label class="form-label">{{ $room }}</label><textarea class="form-control" name="rooms[{{ $room }}]">{{ $note }}</textarea></div>
                        @endforeach
                    </div>
                    <div class="my-3"><label class="form-label">{{ __('Type your full name to sign') }}</label><input class="form-control" name="signer_name" value="{{ auth()->user()->name }}" required></div>
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="consent" value="1" id="inspectionConsent{{ $inspection->id }}" required><label class="form-check-label" for="inspectionConsent{{ $inspection->id }}">{{ __('I agree that these room notes accurately record the inspection.') }}</label></div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-pen me-1"></i>{{ __('Sign inspection') }}</button>
                </form>
            @else
                <form method="POST" action="{{ route('inspections.update', $inspection) }}">
                    @csrf
                    @method('PATCH')
                    <div class="row g-3">
                        @foreach($inspection->rooms ?? [] as $room => $note)
                            <div class="col-md-6"><label class="form-label">{{ $room }}</label><textarea class="form-control" name="rooms[{{ $room }}]" @disabled(!$canUpdate)>{{ $note }}</textarea></div>
                        @endforeach
                    </div>
                    @if($canUpdate)
                        <div class="action-row mt-3"><select class="form-select w-auto" name="status">
                            @foreach(['scheduled', 'in_progress', 'completed', 'cancelled'] as $status)
                                <option value="{{ $status }}" @selected($inspection->status === $status)>{{ __(ucfirst(str_replace('_', ' ', $status))) }}</option>
                            @endforeach
                        </select><button class="btn btn-outline-primary">{{ __('Save inspection') }}</button></div>
                    @endif
                </form>
                @if($inspection->signed_at)
                    <div class="alert alert-success mt-4 mb-0"><strong>{{ __('Signed by') }} {{ $inspection->signer_name }}</strong><br>{{ $inspection->signed_at->format('M j, Y · H:i:s') }}</div>
                @endif
            @endif
        </div>
    </section>
@empty
    <div class="panel empty-state"><i class="bi bi-clipboard2-check"></i><h3>{{ __('No inspections') }}</h3><p>{{ __('Scheduled and completed inspections will appear here.') }}</p></div>
@endforelse
</div>
@endsection

@section('modals')
@if(in_array(auth()->user()->role, ['owner', 'staff']))
<div class="modal fade" id="newInspection" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered">
    <form class="modal-content app-modal" method="POST" action="{{ route('inspections.store') }}">
        @csrf
        <div class="modal-header"><h2 class="modal-title fs-4">{{ __('Schedule inspection') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">{{ __('Unit') }}</label><select class="form-select" name="unit_id" required><option value="">{{ __('Choose unit') }}</option>
                @foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->property->name }} · {{ $unit->unit_number }} · {{ $unit->activeLease?->tenant?->name ?? __('Vacant')  }}</option>@endforeach
            </select></div>
            <div class="col-md-6"><label class="form-label">{{ __('Inspector') }}</label><select class="form-select" name="inspector_id"><option value="">{{ __('Assign later') }}</option>
                @foreach($inspectors as $inspector)<option value="{{ $inspector->id }}">{{ $inspector->name }}</option>@endforeach
            </select></div>
            <div class="col-md-6"><label class="form-label">{{ __('Type') }}</label><select class="form-select" name="type"><option value="routine">{{ __('Routine') }}</option><option value="move_in">{{ __('Move in') }}</option><option value="move_out">{{ __('Move out') }}</option><option value="maintenance">{{ __('Maintenance')  }}</option></select></div>
            <div class="col-md-6"><label class="form-label">{{ __('Date and time') }}</label><input class="form-control" type="datetime-local" name="scheduled_at" value="{{ now()->addDay()->format('Y-m-d\TH:i') }}" required></div>
            <div class="col-12"><label class="form-label">{{ __('Rooms / areas (comma separated)') }}</label><input class="form-control" name="room_names" value="Kitchen, Bathroom, Bedroom, Living room" required></div>
            <div class="col-12"><label class="form-label">{{ __('Initial notes') }}</label><textarea class="form-control" name="notes" rows="3"></textarea></div>
        </div></div>
        <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Schedule inspection') }}</button></div>
    </form>
</div></div>
@endif
@endsection
