@extends('layouts.app')
@section('title', $tenant->name)
@section('content')
@php
    $tenantInitials = collect(explode(' ', $tenant->name))->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('');
    $tabs = [
        'tenancy' => ['label' => __('Tenancy'), 'icon' => 'bi-house-door'],
        'personal' => ['label' => __('Personal details'), 'icon' => 'bi-person-vcard'],
        'documents' => ['label' => __('Documents'), 'icon' => 'bi-folder2-open'],
        'agreements' => ['label' => __('Agreements'), 'icon' => 'bi-file-earmark-text'],
        'invoices' => ['label' => __('Invoices'), 'icon' => 'bi-receipt'],
        'maintenance' => ['label' => __('Maintenance requests'), 'icon' => 'bi-tools'],
        'rent-history' => ['label' => __('Rent history'), 'icon' => 'bi-clock-history'],
        'deposit' => ['label' => __('Deposit'), 'icon' => 'bi-safe'],
    ];
@endphp
<div class="page-intro">
    <div class="tenant-profile-heading">
        @if($tenant->profile_photo_path)
            <img class="tenant-profile-photo" src="{{ route('tenants.photo', $tenant) }}" alt="{{ __('Photo of :name', ['name' => $tenant->name]) }}">
        @else
            <span class="tenant-profile-photo tenant-profile-fallback" aria-hidden="true">{{ $tenantInitials }}</span>
        @endif
        <div><span class="section-label">{{ __('Tenant profile') }}</span><h2>{{ $tenant->name }}.</h2><p>{{ $tenant->email }} · {{ $tenant->phone ?? __('No phone recorded') }}</p></div>
    </div>
    <div class="page-actions"><button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editTenant">{{ __('Edit') }}</button><form method="POST" action="{{ route('tenants.destroy', $tenant) }}" data-confirm="{{ __('Delete or deactivate this tenant? Financial and tenancy history will be preserved.') }}">@csrf @method('DELETE')<button class="btn btn-outline-danger">{{ __('Delete') }}</button></form></div>
</div>
<div class="dashboard-card-grid four mb-4"><x-dashboard-card label="{{ __('Contact status') }}" :value="$tenant->is_active ? __('Active') : __('Inactive')" icon="bi-person-check" /><x-dashboard-card label="{{ __('Current home') }}" :value="$activeLease?->unit?->unit_number ?? __('None')" :note="$activeLease?->unit?->property?->name" icon="bi-house" /><x-dashboard-card label="{{ __('Lease ends') }}" :value="$activeLease?->ends_on?->format('M j, Y') ?? '—'" icon="bi-calendar2" /><x-dashboard-card label="{{ __('Deposit held') }}" :value="\App\Support\Currency::format($activeLease?->deposit ?? 0)" icon="bi-safe" /></div>

<ul class="nav nav-tabs tenant-tabs" id="tenantProfileTabs" role="tablist" aria-label="{{ __('Tenant record sections') }}">
    @foreach($tabs as $tabId => $tab)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="{{ $tabId }}-tab" data-bs-toggle="tab" data-bs-target="#{{ $tabId }}" type="button" role="tab" aria-controls="{{ $tabId }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"><i class="bi {{ $tab['icon'] }}" aria-hidden="true"></i><span>{{ $tab['label'] }}</span></button>
        </li>
    @endforeach
</ul>
<div class="tab-content tenant-tab-content" id="tenantProfileContent">
    <section class="tab-pane fade show active" id="tenancy" role="tabpanel" aria-labelledby="tenancy-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Tenancy & Move in') }}</h2></div><div class="panel-body">@if($activeLease)<dl class="detail-grid mb-0"><div class="detail-item"><dt>{{ __('Property') }}</dt><dd>{{ $activeLease->unit->property->name }}</dd></div><div class="detail-item"><dt>{{ __('Unit') }}</dt><dd>{{ $activeLease->unit->unit_number }}</dd></div><div class="detail-item"><dt>{{ __('Move in / agreement from') }}</dt><dd>{{ $activeLease->starts_on->format('M j, Y') }}</dd></div><div class="detail-item"><dt>{{ __('Agreement end') }}</dt><dd>{{ $activeLease->ends_on->format('M j, Y') }}</dd></div><div class="detail-item"><dt>{{ __('Monthly rent') }}</dt><dd>@money($activeLease->rent)</dd></div><div class="detail-item"><dt>{{ __('Status') }}</dt><dd>{{ __(ucfirst($activeLease->status)) }}</dd></div></dl>@else<div class="empty-state"><p>{{ __('No active tenancy.') }}</p></div>@endif</div></div></section>

    <section class="tab-pane fade" id="personal" role="tabpanel" aria-labelledby="personal-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Personal details') }}</h2></div><div class="panel-body"><dl class="detail-grid mb-0"><div class="detail-item"><dt>{{ __('Full name') }}</dt><dd>{{ $tenant->name }}</dd></div><div class="detail-item"><dt>{{ __('Email') }}</dt><dd>{{ $tenant->email }}</dd></div><div class="detail-item"><dt>{{ __('Phone') }}</dt><dd>{{ $tenant->phone ?? __('—') }}</dd></div><div class="detail-item"><dt>{{ __('Account created') }}</dt><dd>{{ $tenant->created_at->format('M j, Y') }}</dd></div></dl></div></div></section>

    <section class="tab-pane fade" id="documents" role="tabpanel" aria-labelledby="documents-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Documents') }}</h2><span class="badge-status badge-open">{{ $documents->count() }}</span></div><div class="record-list">@forelse($documents as $document)<div class="record-row"><div class="record-primary"><strong>{{ $document->name }}</strong><small>{{ __(ucfirst($document->type)) }} {{ __('· Expires') }} {{ $document->expires_at?->format('M j, Y') ?? __('never') }}</small></div><a class="btn btn-sm btn-outline-secondary" href="{{ route('documents.download', $document) }}">{{ __('Download') }}</a></div>@empty<div class="empty-state"><p>{{ __('No tenant documents.') }}</p></div>@endforelse</div></div></section>

    <section class="tab-pane fade" id="agreements" role="tabpanel" aria-labelledby="agreements-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Agreements') }}</h2></div><div class="record-list">@forelse($leases->flatMap->agreement as $agreement)<div class="record-row"><div class="record-primary"><strong>{{ $agreement->title }}</strong><small>{{ __(ucfirst(str_replace('_', ' ', $agreement->status))) }} · {{ $agreement->signed_at?->format('M j, Y') }}</small></div><a class="btn btn-sm btn-outline-secondary" href="{{ route('agreements.show', $agreement) }}">{{ __('Open') }}</a></div>@empty<div class="empty-state"><p>{{ __('No agreements.') }}</p></div>@endforelse</div></div></section>

    <section class="tab-pane fade" id="invoices" role="tabpanel" aria-labelledby="invoices-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Invoices') }}</h2><span class="badge-status badge-open">{{ $invoices->count() }}</span></div><div class="table-responsive"><table class="table"><thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Issue / due') }}</th><th>{{ __('Total') }}</th><th>{{ __('Paid') }}</th><th>{{ __('Balance') }}</th><th>{{ __('Status') }}</th></tr></thead><tbody>@forelse($invoices as $invoice)<tr><td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a></td><td>{{ $invoice->issue_date->format('M j, Y') }} / {{ $invoice->due_date->format('M j, Y') }}</td><td>@money($invoice->total)</td><td>@money($invoice->amount_paid)</td><td>@money($invoice->balance())</td><td><span class="badge-status badge-{{ $invoice->status }}">{{ __(ucfirst(str_replace('_', ' ', $invoice->status))) }}</span></td></tr>@empty<tr><td colspan="6">{{ __('No invoice history.') }}</td></tr>@endforelse</tbody></table></div></div></section>

    <section class="tab-pane fade" id="maintenance" role="tabpanel" aria-labelledby="maintenance-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Maintenance requests') }}</h2><span class="badge-status badge-open">{{ $repairs->count() }}</span></div><div class="record-list">@forelse($repairs as $repair)<a class="record-row record-link" href="{{ route('repairs.show', $repair) }}"><div class="record-primary"><strong>{{ $repair->title }}</strong><small>{{ $repair->unit->property->name }} {{ $repair->unit->unit_number }}</small></div><span class="record-meta">{{ $repair->maintainer?->name ?? __('Unassigned') }}</span><span class="badge-status badge-{{ $repair->status }}">{{ __(ucfirst(str_replace('_', ' ', $repair->status))) }}</span></a>@empty<div class="empty-state"><p>{{ __('No maintenance requests.') }}</p></div>@endforelse</div></div></section>

    <section class="tab-pane fade" id="rent-history" role="tabpanel" aria-labelledby="rent-history-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Rent history') }}</h2><span class="badge-status badge-active">{{ $payments->count() }}</span></div><div class="table-responsive"><table class="table"><thead><tr><th>{{ __('Receipt / reference') }}</th><th>{{ __('Invoice') }}</th><th>{{ __('Paid at') }}</th><th>{{ __('Method') }}</th><th>{{ __('Amount') }}</th></tr></thead><tbody>@forelse($payments as $payment)<tr><td><strong>{{ $payment->reference }}</strong></td><td>@if($payment->invoice)<a href="{{ route('invoices.show', $payment->invoice) }}">{{ $payment->invoice->number }}</a>@else{{ __('—') }}@endif</td><td>{{ $payment->paid_at->format('M j, Y H:i') }}</td><td>{{ __(ucfirst(str_replace('_', ' ', $payment->method))) }}</td><td class="money">@money($payment->amount)</td></tr>@empty<tr><td colspan="5">{{ __('No rent payments recorded yet.') }}</td></tr>@endforelse</tbody></table></div></div></section>

    <section class="tab-pane fade" id="deposit" role="tabpanel" aria-labelledby="deposit-tab" tabindex="0"><div class="panel"><div class="panel-header"><h2>{{ __('Deposit') }}</h2></div><div class="panel-body">@if($activeLease)<div class="d-flex justify-content-between gap-3"><span>{{ __('Deposit recorded for current lease') }}</span><strong class="money">@money($activeLease->deposit)</strong></div>@else<p class="text-muted">{{ __('No current deposit.') }}</p>@endif</div></div></section>
</div>
@endsection

@section('modals')
<div class="modal fade" id="editTenant" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content app-modal" method="POST" action="{{ route('tenants.update', $tenant) }}" enctype="multipart/form-data">@csrf @method('PATCH')<div class="modal-header"><h2 class="modal-title fs-4">{{ __('Edit tenant') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div><div class="modal-body">
    @if($tenant->profile_photo_path)<div class="edit-photo-preview"><img src="{{ route('tenants.photo', $tenant) }}" alt="{{ __('Current profile photo') }}"><span>{{ __('Current profile photo') }}</span></div>@endif
    <div class="mb-3"><label class="form-label">{{ __('Name') }}</label><input class="form-control" name="name" value="{{ $tenant->name }}" required></div><div class="mb-3"><label class="form-label">{{ __('Email') }}</label><input class="form-control" type="email" name="email" value="{{ $tenant->email }}" required></div><div class="mb-3"><label class="form-label">{{ __('Phone') }}</label><input class="form-control" name="phone" value="{{ $tenant->phone }}"></div><div class="mb-3"><label class="form-label">{{ __('Profile image') }}</label><input class="form-control" type="file" name="profile_photo" accept="image/*"></div><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="tenantActive" @checked($tenant->is_active)><label class="form-check-label" for="tenantActive">{{ __('Active account') }}</label></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save details') }}</button></div></form></div></div>
@endsection
