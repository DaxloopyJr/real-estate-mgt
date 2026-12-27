<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $query = Document::with('user', 'property', 'lease')->latest();
        $user->isManager()
            ? $query->where('organization_id', $this->organizationId())
            : $query->where('user_id', $user->id);

        return view('documents.index', ['documents' => $query->paginate(15)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->isManager() || $user->role === 'tenant', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'in:id,income,insurance,police_verification,agreement,inspection,other'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,txt'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        $lease = $user->role === 'tenant' ? $user->leases()->where('status', 'active')->first() : null;
        $path = $request->file('file')->store('documents/'.$this->organizationId(), 'public');
        Document::create([
            'organization_id' => $this->organizationId(),
            'user_id' => $user->role === 'tenant' ? $user->id : null,
            'lease_id' => $lease?->id,
            'name' => $data['name'],
            'type' => $data['type'],
            'path' => $path,
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        return back()->with('success', __('Document added to the secure vault.'));
    }

    public function download(Document $document): StreamedResponse
    {
        $user = Auth::user();
        abort_unless(($user->isManager() && $document->organization_id === $user->organization_id) || $document->user_id === $user->id, 404);

        return Storage::disk('public')->download($document->path, $document->name.'.'.pathinfo($document->path, PATHINFO_EXTENSION));
    }
}
