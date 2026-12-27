@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
    @includeWhen($role === 'tenant', 'dashboards.tenant')
    @includeWhen(in_array($role, ['owner', 'staff']), 'dashboards.owner')
    @includeWhen($role === 'maintainer', 'dashboards.maintainer')
    @includeWhen($role === 'super_admin', 'dashboards.super-admin')
    @includeWhen($role === 'landlord', 'dashboards.landlord')
@endsection
@section('modals')
@if($role === 'super_admin')
<div class="modal fade" id="newOrganization" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content app-modal" method="POST" action="{{ route('admin.organizations') }}">@csrf<div class="modal-header"><h2 class="modal-title fs-4">{{ __('Create customer workspace') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div><div class="modal-body"><div class="mb-3"><label class="form-label" for="orgName">{{ __('Business name') }}</label><input class="form-control" id="orgName" name="name" required></div><div class="mb-3"><label class="form-label" for="ownerName">{{ __('Owner name') }}</label><input class="form-control" id="ownerName" name="owner_name" required></div><div><label class="form-label" for="ownerEmail">{{ __('Owner email') }}</label><input class="form-control" id="ownerEmail" name="owner_email" type="email" required><span class="form-text">{{ __('An account setup email will be queued.') }}</span></div></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary" type="submit">{{ __('Create workspace') }}</button></div></form></div></div>
@endif
@endsection
