<?php

namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\AppNotification;
use App\Models\Lease;
use App\Models\RentReview;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LeaseController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $query = Lease::with('unit.property', 'tenant', 'agreement');
        if ($user->role === 'tenant') {
            $query->where('tenant_id', $user->id);
        } elseif ($user->role === 'landlord') {
            $query->where('landlord_id', $user->id);
        } else {
            $query->where('organization_id', $this->organizationId());
        }

        return view('leases.index', ['leases' => $query->latest()->paginate(12)]);
    }

    public function createOffer(Request $request, Lease $lease): RedirectResponse
    {
        $this->authorizeOrganization($lease);
        $data = $request->validate([
            'rent' => ['required', 'numeric', 'min:0'],
            'months' => ['required', 'integer', 'in:6,12,18,24'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $lease->update([
            'renewal_offer' => $data + ['status' => 'pending'],
            'renewal_offered_at' => now(),
            'renewal_token' => Str::random(64),
        ]);
        AppNotification::create([
            'organization_id' => $lease->organization_id,
            'user_id' => $lease->tenant_id,
            'title' => __('Lease renewal is ready'),
            'body' => __('Review your private renewal offer for ').$lease->unit->unit_number.'.',
            'type' => 'lease',
        ]);

        return back()->with('success', __('Renewal offer sent to the tenant.'));
    }

    public function agreements(): View
    {
        $user = Auth::user();
        $query = Agreement::with('lease.unit.property', 'lease.tenant')->where('organization_id', $this->organizationId())->latest();
        if ($user->role === 'tenant') $query->whereHas('lease', fn ($q) => $q->where('tenant_id', $user->id));

        return view('agreements.index', ['agreements' => $query->paginate(15)]);
    }

    public function offers(): View
    {
        $this->authorizeModule('leasing');

        return view('lease-offers.index', ['leases' => Lease::with('unit.property', 'tenant')->where('organization_id', $this->organizationId())->whereNotNull('renewal_offered_at')->latest('renewal_offered_at')->paginate(15)]);
    }

    public function rentReviews(): View
    {
        $this->authorizeModule('leasing');

        return view('rent-reviews.index', [
            'reviews' => RentReview::with('lease.tenant', 'lease.unit.property', 'reviewer')->where('organization_id', $this->organizationId())->latest()->paginate(15),
            'leases' => Lease::with('unit.property', 'tenant')->where('organization_id', $this->organizationId())->where('status', 'active')->get(),
        ]);
    }

    public function storeRentReview(Request $request): RedirectResponse
    {
        $this->authorizeModule('leasing');
        $data = $request->validate([
            'lease_id' => ['required', 'exists:leases,id'], 'proposed_rent' => ['required', 'numeric', 'min:0'],
            'effective_on' => ['required', 'date', 'after_or_equal:today'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $lease = Lease::where('organization_id', $this->organizationId())->where('status', 'active')->findOrFail($data['lease_id']);
        $review = RentReview::create($data + ['organization_id' => $this->organizationId(), 'current_rent' => $lease->rent]);
        $this->logActivity('rent_review.created', 'Created rent review for '.$lease->tenant->name, $review);

        return back()->with('success', __('Rent review created.'));
    }

    public function updateRentReview(Request $request, RentReview $review): RedirectResponse
    {
        $this->authorizeOrganization($review);
        $this->authorizeModule('leasing');
        abort_if($review->status !== 'pending', 422, __('This rent review has already been decided.'));
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $review->update($data + ['reviewed_by' => Auth::id()]);
        if ($data['status'] === 'approved' && $review->effective_on->isToday()) $review->lease()->update(['rent' => $review->proposed_rent]);
        $this->logActivity('rent_review.'.$data['status'], ucfirst($data['status']).' rent review #'.$review->id, $review);

        return back()->with('success', __('Rent review ').$data['status'].'.');
    }

    public function publicOffer(string $token): View
    {
        $lease = Lease::with('unit.property', 'tenant')->where('renewal_token', $token)->firstOrFail();
        abort_unless($lease->renewal_offer, 404);

        return view('public.lease-offer', compact('lease'));
    }

    public function respondOffer(Request $request, string $token): RedirectResponse
    {
        $lease = Lease::where('renewal_token', $token)->firstOrFail();
        $data = $request->validate(['decision' => ['required', 'in:accepted,declined']]);
        $offer = $lease->renewal_offer;
        abort_if(($offer['status'] ?? 'pending') !== 'pending', 422, __('This offer has already been answered.'));

        if ($data['decision'] === 'accepted') {
            $lease->ends_on = $lease->ends_on->addMonths((int) $offer['months']);
            $lease->rent = $offer['rent'];
        }
        $offer['status'] = $data['decision'];
        $offer['responded_at'] = now()->toIso8601String();
        $lease->renewal_offer = $offer;
        $lease->save();

        AppNotification::create([
            'organization_id' => $lease->organization_id,
            'user_id' => $lease->tenant_id,
            'title' => __('Renewal response recorded'),
            'body' => __('Your renewal decision: ').$data['decision'].'.',
            'type' => 'lease',
        ]);

        return back()->with('success', __('Your response has been recorded.'));
    }

    public function agreement(Agreement $agreement): View
    {
        $this->authorizeOrganization($agreement);
        abort_unless(Auth::user()->isManager() || $agreement->lease->tenant_id === Auth::id(), 404);
        $agreement->load('lease.unit.property', 'lease.tenant');

        return view('agreements.show', compact('agreement'));
    }

    public function updateAgreement(Request $request, Agreement $agreement): RedirectResponse
    {
        $this->authorizeOrganization($agreement);
        abort_unless(Auth::user()->role === 'owner', 403);
        abort_if($agreement->signed_at || $agreement->owner_signed_at, 422, __('Agreement content is locked after either party signs.'));
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'min:20', 'max:50000'],
        ]);
        $agreement->update($data + [
            'content_updated_by' => Auth::id(),
            'content_updated_at' => now(),
        ]);
        $this->logActivity('agreement.content_updated', __('Updated agreement content for :property', ['property' => $agreement->lease->unit->property->name]), $agreement);

        return back()->with('success', __('Agreement content updated. It is now ready for both parties to review and sign.'));
    }

    public function signAsOwner(Request $request, Agreement $agreement): RedirectResponse
    {
        $this->authorizeOrganization($agreement);
        abort_unless(Auth::user()->role === 'owner', 403);
        abort_if($agreement->owner_signed_at, 422, __('The owner has already signed this agreement.'));
        $data = $request->validate([
            'signer_name' => ['required', 'string', 'max:120'],
            'consent' => ['accepted'],
        ]);
        $agreement->update([
            'status' => $agreement->signed_at ? 'signed' : 'owner_signed',
            'owner_signed_by' => Auth::id(),
            'owner_signer_name' => $data['signer_name'],
            'owner_signature_text' => $data['signer_name'],
            'owner_signer_ip' => $request->ip(),
            'owner_signed_at' => now(),
        ]);
        if ($agreement->signed_at) $agreement->lease->update(['signed_at' => now()]);
        AppNotification::create([
            'organization_id' => $agreement->organization_id,
            'user_id' => $agreement->lease->tenant_id,
            'title' => __('Owner signature recorded'),
            'body' => __('The owner has signed your rental agreement. Review the current signing status.'),
            'type' => 'lease',
        ]);

        return back()->with('success', $agreement->signed_at
            ? __('Both parties have signed. The completed agreement PDF is ready.')
            : __('Owner signature saved. The agreement is ready for the tenant to sign.'));
    }

    public function sign(Request $request, Agreement $agreement): RedirectResponse
    {
        $this->authorizeOrganization($agreement);
        abort_unless($agreement->lease->tenant_id === Auth::id(), 403);
        abort_if($agreement->signed_at, 422, __('This agreement is already signed.'));
        $data = $request->validate([
            'signer_name' => ['required', 'string', 'max:120'],
            'consent' => ['accepted'],
        ]);
        $agreement->update([
            'status' => $agreement->owner_signed_at ? 'signed' : 'tenant_signed',
            'signer_name' => $data['signer_name'],
            'signature_text' => $data['signer_name'],
            'signer_ip' => $request->ip(),
            'signed_at' => now(),
        ]);
        if ($agreement->owner_signed_at) $agreement->lease->update(['signed_at' => now()]);

        return back()->with('success', $agreement->owner_signed_at
            ? __('Both parties have signed. The completed agreement PDF is ready.')
            : __('Tenant signature saved. The agreement is ready for the owner to sign.'));
    }

    public function agreementPdf(Agreement $agreement)
    {
        $this->authorizeOrganization($agreement);
        abort_unless(Auth::user()->isManager() || $agreement->lease->tenant_id === Auth::id(), 404);
        abort_unless($agreement->signed_at && $agreement->owner_signed_at, 404, __('Both parties must sign before the completed agreement PDF is available.'));
        $agreement->load('lease.unit.property', 'lease.tenant', 'lease.unit.property.organization');

        return Pdf::loadView('pdf.agreement', compact('agreement'))->download('signed-lease-'.$agreement->lease->unit->unit_number.'.pdf');
    }
}
