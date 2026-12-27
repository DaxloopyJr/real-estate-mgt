<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\ContactEntry;
use App\Models\Message;
use App\Models\Notice;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CommunicationController extends Controller
{
    public function messages(Request $request): View
    {
        $user = Auth::user(); $orgId = $this->organizationId();
        $contacts = $this->messageContacts($user, $orgId);
        $selected = null; $conversation = collect();
        if ($request->filled('contact')) {
            $selected = $contacts->firstWhere('id', (int) $request->query('contact'));
            abort_unless($selected, 404);
            $conversation = Message::with('sender')->where('organization_id', $orgId)->where(function ($q) use ($user, $selected) {
                $q->where(fn ($pair) => $pair->where('sender_id', $user->id)->where('recipient_id', $selected->id))
                  ->orWhere(fn ($pair) => $pair->where('sender_id', $selected->id)->where('recipient_id', $user->id));
            })->orderBy('created_at')->get();
            Message::where('organization_id', $orgId)->where('sender_id', $selected->id)->where('recipient_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
        }
        $latest = Message::where('organization_id', $orgId)->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))->latest()->get()
            ->groupBy(fn ($message) => $message->sender_id === $user->id ? $message->recipient_id : $message->sender_id);

        return view('communication.messages', compact('contacts', 'selected', 'conversation', 'latest'));
    }

    public function sendMessage(Request $request): RedirectResponse
    {
        $data = $request->validate(['recipient_id' => ['required', 'exists:users,id'], 'body' => ['required', 'string', 'max:3000']]);
        $user = Auth::user(); $contacts = $this->messageContacts($user, $this->organizationId());
        $recipient = $contacts->firstWhere('id', (int) $data['recipient_id']); abort_unless($recipient, 404);
        Message::create(['organization_id' => $this->organizationId(), 'sender_id' => $user->id, 'recipient_id' => $recipient->id, 'body' => $data['body']]);
        AppNotification::create(['organization_id' => $this->organizationId(), 'user_id' => $recipient->id, 'title' => __('New message from ').$user->name, 'body' => Str::limit($data['body'], 120), 'type' => 'message']);

        return redirect()->route('communication.messages', ['contact' => $recipient->id]);
    }

    public function diary(): View
    {
        $orgId = $this->organizationId();

        return view('communication.diary', [
            'entries' => ContactEntry::with('user')->where('organization_id', $orgId)->latest('created_at')->paginate(20),
            'contacts' => User::where('organization_id', $orgId)->whereIn('role', ['tenant', 'landlord', 'maintainer'])->orderBy('name')->get(),
        ]);
    }

    public function storeDiary(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'exists:users,id'], 'contact_name' => ['required', 'string', 'max:140'],
            'contact_type' => ['required', 'in:call,email,meeting,visit,note'], 'subject' => ['required', 'string', 'max:180'],
            'notes' => ['required', 'string', 'max:3000'], 'follow_up_at' => ['nullable', 'date'],
        ]);
        if ($data['user_id'] ?? null) abort_unless(User::whereKey($data['user_id'])->where('organization_id', $this->organizationId())->exists(), 404);
        ContactEntry::create($data + ['organization_id' => $this->organizationId()]);

        return back()->with('success', __('Contact diary entry saved.'));
    }

    public function support(): View
    {
        $user = Auth::user(); $query = SupportTicket::with('user', 'assignee')->where('organization_id', $this->organizationId())->latest();
        if (! $user->isManager()) $query->where('user_id', $user->id);

        return view('communication.support', ['tickets' => $query->paginate(15)]);
    }

    public function storeSupport(Request $request): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:180'], 'description' => ['required', 'string', 'max:4000'], 'priority' => ['required', 'in:low,normal,high,urgent']]);
        $ticket = SupportTicket::create($data + ['organization_id' => $this->organizationId(), 'user_id' => Auth::id(), 'reference' => 'SUP-'.Str::upper(Str::random(8)), 'status' => 'open']);
        TicketMessage::create(['organization_id' => $this->organizationId(), 'support_ticket_id' => $ticket->id, 'user_id' => Auth::id(), 'body' => $data['description']]);

        return redirect()->route('support.show', $ticket)->with('success', __('Support ticket ').$ticket->reference.' created.');
    }

    public function showSupport(SupportTicket $ticket): View
    {
        $this->authorizeTicket($ticket); $ticket->load('user', 'assignee', 'messages.user');

        return view('communication.support-show', [
            'ticket' => $ticket,
            'agents' => User::where('organization_id', $this->organizationId())->whereIn('role', ['owner', 'staff'])->where('is_active', true)->get(),
        ]);
    }

    public function replySupport(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($ticket); $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        abort_if($ticket->status === 'closed', 422, __('Reopen the ticket before replying.'));
        TicketMessage::create(['organization_id' => $this->organizationId(), 'support_ticket_id' => $ticket->id, 'user_id' => Auth::id(), 'body' => $data['body']]);
        if ($ticket->status === 'open' && Auth::user()->isManager()) $ticket->update(['status' => 'in_progress', 'assigned_to' => $ticket->assigned_to ?? Auth::id()]);
        $recipient = Auth::id() === $ticket->user_id ? $ticket->assigned_to : $ticket->user_id;
        if ($recipient) AppNotification::create(['organization_id' => $this->organizationId(), 'user_id' => $recipient, 'title' => __('Support reply ').$ticket->reference, 'body' => Str::limit($data['body'], 120), 'type' => 'support']);

        return back()->with('success', __('Reply added.'));
    }

    public function updateSupport(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeOrganization($ticket); abort_unless(Auth::user()->isManager(), 403);
        $data = $request->validate(['status' => ['required', 'in:open,in_progress,resolved,closed'], 'assigned_to' => ['nullable', 'exists:users,id']]);
        if ($data['assigned_to'] ?? null) abort_unless(User::whereKey($data['assigned_to'])->where('organization_id', $this->organizationId())->whereIn('role', ['owner', 'staff'])->exists(), 422);
        $ticket->update($data);

        return back()->with('success', __('Ticket assignment and status updated.'));
    }

    public function notices(): View
    {
        $user = Auth::user(); $query = Notice::with('property')->where('organization_id', $this->organizationId())->whereNotNull('published_at')->latest('published_at');
        if ($user->role === 'tenant') {
            $propertyIds = $user->leases()->where('status', 'active')->with('unit')->get()->pluck('unit.property_id');
            $query->where(fn ($q) => $q->whereNull('property_id')->orWhereIn('property_id', $propertyIds));
        }

        return view('communication.notices', ['notices' => $query->paginate(15)]);
    }

    public function reviews(): View
    {
        $query = Review::with('user', 'property')->where('organization_id', $this->organizationId())->latest();
        if (! Auth::user()->isManager()) $query->where(fn ($q) => $q->where('user_id', Auth::id())->orWhere('status', 'approved'));

        return view('communication.reviews', ['reviews' => $query->paginate(15), 'lease' => Auth::user()->leases()->with('unit.property')->where('status', 'active')->first()]);
    }

    public function storeReview(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'tenant', 403);
        $lease = Auth::user()->leases()->with('unit')->where('status', 'active')->firstOrFail();
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'title' => ['required', 'string', 'max:140'], 'body' => ['required', 'string', 'max:2500']]);
        Review::create($data + ['organization_id' => $this->organizationId(), 'user_id' => Auth::id(), 'property_id' => $lease->unit->property_id, 'status' => 'pending']);

        return back()->with('success', __('Review submitted for moderation.'));
    }

    public function updateReview(Request $request, Review $review): RedirectResponse
    {
        $this->authorizeOrganization($review); $data = $request->validate(['status' => ['required', 'in:pending,approved,rejected']]); $review->update($data);

        return back()->with('success', __('Review moderation status updated.'));
    }

    private function messageContacts(User $user, int $orgId)
    {
        $query = User::where('organization_id', $orgId)->where('is_active', true)->whereKeyNot($user->id);
        match ($user->role) {
            'tenant' => $query->whereIn('role', ['owner', 'staff']),
            'owner', 'staff' => $query->whereIn('role', ['tenant', 'maintainer', 'landlord']),
            'maintainer' => $query->where(function ($q) use ($user) {
                $q->whereIn('role', ['owner', 'staff'])->orWhereHas('leases.unit.maintenanceRequests', fn ($jobs) => $jobs->where('maintainer_id', $user->id));
            }),
            default => $query->whereIn('role', ['owner', 'staff']),
        };

        return $query->orderBy('name')->get();
    }

    private function authorizeTicket(SupportTicket $ticket): void
    {
        $this->authorizeOrganization($ticket);
        abort_unless(Auth::user()->isManager() || $ticket->user_id === Auth::id(), 404);
    }
}
