@extends('layouts.app')
@section('title', __('Notice board'))
@section('content')
<div class="page-intro"><div><span class="section-label">{{ __('Communication') }}</span><h2>{{ __('Building updates, in one place.') }}</h2><p>{{ __('Published notices relevant to your home and workspace.') }}</p></div>@if(in_array(auth()->user()->role, ['owner','staff']))<a class="btn btn-primary" href="{{ route('community.index') }}">{{ __('Publish a notice') }}</a>@endif</div>
<div class="content-stack">@forelse($notices as $notice)<article class="panel panel-body"><div class="d-flex justify-content-between gap-3"><div><span class="section-label">{{ $notice->property?->name ?? __('All properties')  }}</span><h2 class="fs-4">{{ $notice->title }}</h2></div><time class="text-muted small">{{ $notice->published_at->format('M j, Y') }}</time></div><p class="mb-0 mt-3" style="white-space:pre-line">{{ $notice->body }}</p></article>@empty<div class="panel empty-state"><i class="bi bi-megaphone"></i><h3>{{ __('No published notices') }}</h3><p>{{ __('New building announcements will appear here.') }}</p></div>@endforelse</div>{{ $notices->links() }}
@endsection
