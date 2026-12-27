<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Notice;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\VisitorPass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CommunityController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $orgId = $this->organizationId();
        $bookings = FacilityBooking::with('facility', 'tenant')->whereHas('facility', fn ($q) => $q->where('organization_id', $orgId));
        $passes = VisitorPass::with('unit.property', 'tenant')->where('organization_id', $orgId);
        if ($user->role === 'tenant') {
            $bookings->where('tenant_id', $user->id);
            $passes->where('tenant_id', $user->id);
        }

        return view('community.index', [
            'notices' => Notice::where('organization_id', $orgId)->latest('published_at')->limit(6)->get(),
            'facilities' => Facility::with('property')->where('organization_id', $orgId)->get(),
            'bookings' => $bookings->orderBy('starts_at')->limit(10)->get(),
            'passes' => $passes->latest()->limit(8)->get(),
            'polls' => Poll::with('votes')->where('organization_id', $orgId)->where('closes_at', '>', now())->latest()->get(),
        ]);
    }

    public function storeNotice(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->isManager(), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
        ]);
        Notice::create($data + ['organization_id' => $this->organizationId(), 'published_at' => now()]);

        return back()->with('success', __('Notice published to residents.'));
    }

    public function book(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'tenant', 403);
        $data = $request->validate([
            'facility_id' => ['required', 'exists:facilities,id'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);
        $facility = Facility::where('organization_id', $this->organizationId())->findOrFail($data['facility_id']);
        $start = \Carbon\Carbon::parse($data['starts_at']);
        $end = \Carbon\Carbon::parse($data['ends_at']);
        abort_unless($start->isSameDay($end) && $start->diffInMinutes($end) <= 240, 422, __('Choose a same-day booking of up to four hours.'));
        abort_if($start->format('H:i') < $facility->opens_at || $end->format('H:i') > $facility->closes_at, 422, __('Choose a time inside the facility opening hours.'));

        DB::transaction(function () use ($facility, $start, $end) {
            Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();
            $overlap = FacilityBooking::where('facility_id', $facility->id)
                ->where('status', 'confirmed')
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->count();
            if ($overlap >= $facility->capacity) {
                throw ValidationException::withMessages(['starts_at' => 'This time is fully booked. Choose another slot.']);
            }
            FacilityBooking::create([
                'facility_id' => $facility->id,
                'tenant_id' => Auth::id(),
                'starts_at' => $start,
                'ends_at' => $end,
            ]);
        });

        return back()->with('success', $facility->name.' is booked for '.$start->format('D, M j at H:i').'.');
    }

    public function visitor(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'tenant', 403);
        $lease = Auth::user()->leases()->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'visitor_name' => ['required', 'string', 'max:140'],
            'valid_from' => ['required', 'date', 'after_or_equal:now'],
            'valid_until' => ['required', 'date', 'after:valid_from', 'before:+3 days'],
        ]);
        $pass = VisitorPass::create($data + [
            'organization_id' => $this->organizationId(),
            'unit_id' => $lease->unit_id,
            'tenant_id' => Auth::id(),
            'pass_code' => 'GATE-'.random_int(1000, 9999),
        ]);

        return back()->with('success', __('Visitor pass ').$pass->pass_code.' created.');
    }

    public function gateCheck(string $code): RedirectResponse
    {
        abort_unless(Auth::user()->isManager(), 403);
        $pass = VisitorPass::where('organization_id', $this->organizationId())->where('pass_code', $code)->firstOrFail();
        abort_if($pass->checked_in_at, 422, __('This pass was already checked in.'));
        abort_if(now()->lt($pass->valid_from) || now()->gt($pass->valid_until), 422, __('This pass is outside its valid time window.'));
        $pass->update(['checked_in_at' => now()]);

        return back()->with('success', $pass->visitor_name.' checked in successfully.');
    }

    public function vote(Request $request, Poll $poll): RedirectResponse
    {
        $this->authorizeOrganization($poll);
        abort_unless(Auth::user()->role === 'tenant', 403);
        abort_if($poll->closes_at->isPast(), 422, __('This poll has closed.'));
        $data = $request->validate(['option_index' => ['required', 'integer', 'min:0']]);
        abort_unless(array_key_exists((int) $data['option_index'], $poll->options), 422);
        PollVote::firstOrCreate(
            ['poll_id' => $poll->id, 'tenant_id' => Auth::id()],
            ['option_index' => $data['option_index']]
        );

        return back()->with('success', __('Your vote is recorded. Poll totals are shown below.'));
    }
}
