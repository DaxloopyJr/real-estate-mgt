@extends('layouts.app')
@section('title', __('Create invoice'))
@section('content')
<div class="page-intro"><div><span class="section-label">{{ __('Finance') }}</span><h2>{{ __('Issue a clear, itemised charge.') }}</h2><p>{{ __('Link rent, utilities, deposits, or completed maintenance to an active tenancy.') }}</p></div><a class="btn btn-outline-secondary" href="{{ route('invoices.index') }}">{{ __('Back to invoices') }}</a></div>
<section class="panel"><form class="panel-body" method="POST" action="{{ route('invoices.store') }}">@csrf
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="invoiceLease">{{ __('Active lease') }}</label><select class="form-select" id="invoiceLease" name="lease_id" required><option value="">{{ __('Choose tenant and unit') }}</option>@foreach($leases as $lease)<option value="{{ $lease->id }}" @selected(old('lease_id') == $lease->id)>{{ $lease->tenant->name }} · {{ $lease->unit->property->name }} {{ $lease->unit->unit_number }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="invoiceRepair">{{ __('Linked repair (optional)') }}</label><select class="form-select" id="invoiceRepair" name="maintenance_request_id"><option value="">{{ __('No linked repair') }}</option>@foreach($repairs as $repair)<option value="{{ $repair->id }}" @selected(old('maintenance_request_id') == $repair->id)>#{{ $repair->id }} · {{ $repair->unit->property->name }} {{ $repair->unit->unit_number }} · {{ $repair->title }}</option>@endforeach</select><span class="form-text">{{ __('The repair must belong to the selected lease unit.') }}</span></div>
<div class="col-md-4"><label class="form-label">{{ __('Invoice type') }}</label><select class="form-select" name="type" required>@foreach(['rent','utility','maintenance','deposit','other'] as $type)<option value="{{ $type }}" @selected(old('type') === $type)>{{ __(ucfirst($type)) }}</option>@endforeach</select></div>
<div class="col-md-8"><label class="form-label">{{ __('Description') }}</label><input class="form-control" name="description" value="{{ old('description') }}" maxlength="200" required></div>
<div class="col-md-6"><label class="form-label">{{ __('Issue date') }}</label><input class="form-control" type="date" name="issue_date" value="{{ old('issue_date', today()->toDateString()) }}" required></div>
<div class="col-md-6"><label class="form-label">{{ __('Due date') }}</label><input class="form-control" type="date" name="due_date" value="{{ old('due_date', today()->addDays(5)->toDateString()) }}" required></div>
<div class="col-md-4"><label class="form-label">{{ __('Subtotal') }}</label><input class="form-control" id="invoiceSubtotal" type="number" name="subtotal" value="{{ old('subtotal') }}" min="0.01" step="0.01" required></div>
<div class="col-md-4"><label class="form-label">{{ __('Tax') }}</label><input class="form-control" id="invoiceTax" type="number" name="tax" value="{{ old('tax', 0) }}" min="0" step="0.01"></div>
<div class="col-md-4"><label class="form-label">{{ __('Late fee') }}</label><input class="form-control" id="invoiceLateFee" type="number" name="late_fee" value="{{ old('late_fee', 0) }}" min="0" step="0.01"></div>
<div class="col-12"><div class="d-flex justify-content-between align-items-center border-top pt-3"><span>{{ __('Invoice total') }}</span><strong class="fs-4 money" id="invoiceTotal">0.00</strong></div></div>
</div><div class="action-row mt-4"><button class="btn btn-primary" type="submit">{{ __('Create and notify tenant') }}</button><a class="btn btn-outline-secondary" href="{{ route('invoices.index') }}">{{ __('Cancel') }}</a></div>
</form></section>
@endsection
