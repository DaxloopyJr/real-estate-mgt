<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $query = Invoice::with('tenant', 'lease.unit.property')->latest('issue_date');

        if ($user->role === 'tenant') {
            $query->where('tenant_id', $user->id);
        } elseif ($user->role === 'landlord') {
            $query->whereHas('lease', fn ($q) => $q->where('landlord_id', $user->id));
        } elseif ($user->role === 'maintainer') {
            $query->where('maintainer_id', $user->id);
        } else {
            $query->where('organization_id', $this->organizationId());
        }

        return view('invoices.index', ['invoices' => $query->paginate(15)]);
    }

    public function show(Invoice $invoice): View
    {
        $this->authorizeInvoice($invoice);
        $invoice->load('tenant', 'lease.unit.property', 'payments', 'lease.agreement');

        return view('invoices.show', compact('invoice'));
    }

    public function create(): View
    {
        $this->authorizeModule('finance');

        return view('invoices.create', [
            'leases' => Lease::with('tenant', 'unit.property')->where('organization_id', $this->organizationId())->where('status', 'active')->get(),
            'repairs' => MaintenanceRequest::with('unit.property', 'maintainer')->where('organization_id', $this->organizationId())->latest()->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeModule('finance');
        $data = $request->validate([
            'lease_id' => ['required', 'exists:leases,id'], 'maintenance_request_id' => ['nullable', 'exists:maintenance_requests,id'],
            'type' => ['required', 'in:rent,utility,maintenance,deposit,other'], 'description' => ['required', 'string', 'max:200'],
            'issue_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'subtotal' => ['required', 'numeric', 'min:0.01'], 'tax' => ['nullable', 'numeric', 'min:0'], 'late_fee' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lease = Lease::where('organization_id', $this->organizationId())->findOrFail($data['lease_id']);
        $repair = isset($data['maintenance_request_id']) ? MaintenanceRequest::where('organization_id', $this->organizationId())->findOrFail($data['maintenance_request_id']) : null;
        abort_if($repair && $repair->unit_id !== $lease->unit_id, 422, __('Choose a repair belonging to the selected lease unit.'));
        $invoice = Invoice::create([
            'organization_id' => $this->organizationId(), 'lease_id' => $lease->id, 'tenant_id' => $lease->tenant_id,
            'maintenance_request_id' => $repair?->id, 'maintainer_id' => $repair?->maintainer_id,
            'number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)), 'type' => $data['type'], 'description' => $data['description'],
            'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'], 'subtotal' => $data['subtotal'],
            'tax' => $data['tax'] ?? 0, 'late_fee' => $data['late_fee'] ?? 0,
            'total' => (float) $data['subtotal'] + (float) ($data['tax'] ?? 0) + (float) ($data['late_fee'] ?? 0),
            'status' => 'open', 'pay_token' => Str::random(64),
        ]);
        AppNotification::create(['organization_id' => $invoice->organization_id, 'user_id' => $invoice->tenant_id, 'title' => __('New invoice ').$invoice->number, 'body' => $invoice->description.' · Due '.$invoice->due_date->format('M j, Y'), 'type' => 'payment']);
        $this->logActivity('invoice.created', 'Created invoice '.$invoice->number, $invoice);

        return redirect()->route('invoices.show', $invoice)->with('success', __('Invoice created and the tenant has been notified.'));
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($invoice);
        abort_if(Auth::user()->role === 'maintainer', 403);
        $validated = $this->validatePayment($request);
        $this->settle($invoice, $validated['method'], $validated['amount'] ?? null, $validated['reference'] ?? null);

        return back()->with('success', __('Payment recorded and the receipt is ready.'));
    }

    public function publicShow(string $token): View
    {
        $invoice = Invoice::with('tenant', 'lease.unit.property', 'lease.unit.property.organization')->where('pay_token', $token)->firstOrFail();

        return view('public.pay', compact('invoice'));
    }

    public function publicPay(Request $request, string $token): RedirectResponse
    {
        $invoice = Invoice::where('pay_token', $token)->firstOrFail();
        $validated = $this->validatePayment($request);
        $this->settle($invoice, $validated['method'], $validated['amount'] ?? null, $validated['reference'] ?? null);

        return back()->with('success', __('Payment recorded. Your receipt is now available.'));
    }

    public function receipt(Invoice $invoice)
    {
        $this->authorizeInvoice($invoice);
        abort_unless($invoice->payments()->exists(), 404, __('No payment has been recorded yet.'));
        $invoice->load('tenant', 'lease.unit.property', 'payments', 'lease.unit.property.organization');

        return Pdf::loadView('pdf.receipt', compact('invoice'))->download($invoice->number.'-receipt.pdf');
    }

    public function autopay(Request $request, Lease $lease): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'tenant' && $lease->tenant_id === Auth::id(), 404);
        $lease->update(['autopay' => $request->boolean('autopay')]);

        return back()->with('success', $lease->autopay ? 'Autopay preference enabled. Connect Stripe or Razorpay before live collection.' : 'Autopay preference disabled.');
    }

    private function validatePayment(Request $request): array
    {
        return $request->validate([
            'method' => ['required', 'in:demo,bank_transfer'],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,bank_transfer'],
        ]);
    }

    private function settle(Invoice $invoice, string $method, ?string $amount, ?string $reference): void
    {
        DB::transaction(function () use ($invoice, $method, $amount, $reference) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status === 'paid', 422, __('This invoice is already paid.'));
            $balance = $locked->balance();
            $paymentAmount = $amount !== null ? min((float) $amount, $balance) : $balance;
            abort_if($paymentAmount <= 0 || $paymentAmount > $balance, 422, __('Enter an amount no greater than the outstanding balance.'));

            Payment::create([
                'organization_id' => $locked->organization_id,
                'invoice_id' => $locked->id,
                'tenant_id' => $locked->tenant_id,
                'amount' => $paymentAmount,
                'method' => $method,
                'reference' => $reference ?: 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
                'status' => 'approved',
                'paid_at' => now(),
            ]);

            $newPaid = (float) $locked->amount_paid + $paymentAmount;
            $locked->update([
                'amount_paid' => $newPaid,
                'status' => $newPaid >= (float) $locked->total ? 'paid' : 'partially_paid',
                'paid_at' => $newPaid >= (float) $locked->total ? now() : null,
            ]);

            AppNotification::create([
                'organization_id' => $locked->organization_id,
                'user_id' => $locked->tenant_id,
                'title' => __('Payment received'),
                'body' => number_format($paymentAmount, 2).' was recorded against '.$locked->number.'.',
                'type' => 'payment',
            ]);
        });
    }

    private function authorizeInvoice(Invoice $invoice): void
    {
        $user = Auth::user();
        $allowed = match ($user->role) {
            'tenant' => $invoice->tenant_id === $user->id,
            'landlord' => $invoice->lease()->where('landlord_id', $user->id)->exists(),
            'maintainer' => $invoice->maintainer_id === $user->id,
            'owner', 'staff', 'super_admin' => $invoice->organization_id === $this->organizationId(),
            default => false,
        };
        abort_unless($allowed, 404);
    }
}
