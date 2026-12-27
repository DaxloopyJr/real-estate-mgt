@extends('layouts.app')
@section('title', auth()->user()->role === 'tenant' ? __('Payments') : __('Invoices'))
@section('content')
<div class="page-intro"><div><span class="section-label">{{ __('Rent & charges') }}</span><h2>{{ auth()->user()->role === 'tenant' ? __('Payments, clearly kept.') : __('Every invoice, one ledger.') }}</h2><p>{{ auth()->user()->role === 'tenant' ? __('Pay a balance, review previous charges, and download receipts.') : __('Track open, partially paid and settled invoices.') }}</p></div>@if(in_array(auth()->user()->role, ['owner','staff']) || (auth()->user()->role === 'super_admin' && session('active_organization_id')))<a class="btn btn-primary" href="{{ route('invoices.create') }}"><i class="bi bi-plus-lg me-1"></i>{{ __('Create invoice') }}</a>@endif</div>
<section class="panel">
    <div class="record-list">
        <div class="record-row record-head"><span>{{ __('Invoice / resident') }}</span><span>{{ __('Home') }}</span><span>{{ __('Due') }}</span><span>{{ __('Amount') }}</span></div>
        @forelse($invoices as $invoice)
            <div class="record-row">
                <div class="record-primary"><strong><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a></strong><small>{{ $invoice->description }} · {{ $invoice->tenant->name }}</small></div>
                <span class="record-meta">{{ $invoice->lease->unit->property->name }} · {{ $invoice->lease->unit->unit_number }}</span>
                <span class="record-meta">{{ $invoice->due_date->format('M j, Y') }}</span>
                <div class="record-actions"><strong class="money me-2">@money($invoice->balance())</strong><span class="badge-status badge-{{ $invoice->status !== 'paid' && $invoice->due_date->isPast() ? 'overdue' : $invoice->status }}">{{ __(ucfirst($invoice->status !== 'paid' && $invoice->due_date->isPast() ? 'overdue' : str_replace('_', ' ', $invoice->status))) }}</span><a class="btn btn-sm btn-outline-secondary" href="{{ route('invoices.show', $invoice) }}">{{ __('Open')  }}</a></div>
            </div>
        @empty<div class="empty-state"><i class="bi bi-receipt"></i><h3>{{ __('No invoices yet') }}</h3><p>{{ __('Your invoices and payment receipts will appear here.') }}</p></div>@endforelse
    </div>
</section>
<div class="mt-3">{{ $invoices->links() }}</div>
@endsection
