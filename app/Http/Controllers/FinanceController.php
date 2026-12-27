<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\UtilityBill;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function utilities(): View
    {
        $orgId = $this->organizationId();

        return view('finance.utilities', [
            'bills' => UtilityBill::with('unit.property', 'lease.tenant', 'invoice')->where('organization_id', $orgId)->latest('period_end')->paginate(15),
            'units' => Unit::with('property', 'activeLease.tenant')->whereHas('property', fn ($q) => $q->where('organization_id', $orgId))->orderBy('unit_number')->get(),
        ]);
    }

    public function storeUtility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'exists:units,id'], 'utility' => ['required', 'in:electricity,water,gas,internet,waste,other'],
            'units_used' => ['required', 'numeric', 'min:0'], 'rate' => ['required', 'numeric', 'min:0'],
            'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ]);
        $unit = Unit::with('activeLease')->whereKey($data['unit_id'])->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()))->firstOrFail();
        UtilityBill::create($data + [
            'organization_id' => $this->organizationId(), 'lease_id' => $unit->activeLease?->id,
            'amount' => round((float) $data['units_used'] * (float) $data['rate'], 2), 'status' => 'draft',
        ]);
        $this->logActivity('utility.created', 'Recorded '.$data['utility'].' usage for unit '.$unit->unit_number, $unit);

        return back()->with('success', __('Utility bill saved as a draft.'));
    }

    public function invoiceUtility(UtilityBill $bill): RedirectResponse
    {
        $this->authorizeOrganization($bill);
        abort_if($bill->invoice_id, 422, __('This utility bill already has an invoice.'));
        $bill->load('lease.tenant', 'unit.property');
        abort_unless($bill->lease && $bill->lease->status === 'active', 422, __('An active lease is required before invoicing.'));

        $invoice = DB::transaction(function () use ($bill) {
            $locked = UtilityBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->invoice_id, 422, __('This utility bill already has an invoice.'));
            $invoice = Invoice::create([
                'organization_id' => $locked->organization_id, 'lease_id' => $locked->lease_id, 'tenant_id' => $locked->lease->tenant_id,
                'number' => 'UTIL-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)), 'type' => 'utility',
                'description' => ucfirst($locked->utility).' · '.$locked->period_start->format('M j').'–'.$locked->period_end->format('M j, Y'),
                'issue_date' => today(), 'due_date' => today()->addDays(7), 'subtotal' => $locked->amount,
                'total' => $locked->amount, 'status' => 'open', 'pay_token' => Str::random(64),
            ]);
            $locked->update(['invoice_id' => $invoice->id, 'status' => 'invoiced']);

            return $invoice;
        });
        AppNotification::create(['organization_id' => $invoice->organization_id, 'user_id' => $invoice->tenant_id, 'title' => __('New utility invoice'), 'body' => $invoice->description, 'type' => 'payment']);
        $this->logActivity('utility.invoiced', 'Generated '.$invoice->number.' from utility bill', $invoice);

        return redirect()->route('invoices.show', $invoice)->with('success', __('Utility invoice generated and tenant notified.'));
    }

    public function banking(): View
    {
        $orgId = $this->organizationId();

        return view('finance.banking', [
            'transactions' => BankTransaction::with('payment.invoice.tenant')->where('organization_id', $orgId)->latest('transaction_date')->paginate(15),
            'payments' => Payment::with('invoice.tenant')->where('organization_id', $orgId)->whereDoesntHave('bankTransaction')->latest('paid_at')->limit(200)->get(),
        ]);
    }

    public function storeBankTransaction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_reference' => ['required', 'string', 'max:100', 'unique:bank_transactions,bank_reference'],
            'transaction_date' => ['required', 'date'], 'amount' => ['required', 'numeric', 'min:0.01'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        BankTransaction::create($data + ['organization_id' => $this->organizationId(), 'status' => 'unmatched']);

        return back()->with('success', __('Bank transaction added. Match it to an approved payment to reconcile.'));
    }

    public function importBankTransactions(Request $request): RedirectResponse
    {
        $request->validate(['statement' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $handle = fopen($request->file('statement')->getRealPath(), 'r');
        abort_unless($handle, 422, __('The statement could not be read.'));
        $header = fgetcsv($handle);
        abort_unless($header, 422, __('The statement is empty.'));
        $header = array_map(fn ($name) => Str::slug(trim((string) $name), '_'), $header);
        $created = 0; $skipped = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $item = array_combine($header, array_pad($row, count($header), null));
            $reference = trim((string) ($item['reference'] ?? $item['bank_reference'] ?? ''));
            $date = $item['date'] ?? $item['transaction_date'] ?? null;
            $amount = $item['amount'] ?? null;
            if (! $reference || ! $date || ! is_numeric($amount) || (float) $amount <= 0 || BankTransaction::where('bank_reference', $reference)->exists()) {
                $skipped++; continue;
            }
            try {
                BankTransaction::create(['organization_id' => $this->organizationId(), 'bank_reference' => $reference, 'transaction_date' => $date, 'amount' => $amount, 'notes' => $item['notes'] ?? null, 'status' => 'unmatched']);
                $created++;
            } catch (\Throwable) {
                $skipped++;
            }
        }
        fclose($handle);
        $this->logActivity('bank.imported', "Imported {$created} bank transactions; skipped {$skipped}.");

        return back()->with('success', "Statement processed: {$created} added, {$skipped} skipped.");
    }

    public function reconcile(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->authorizeOrganization($transaction);
        $data = $request->validate(['payment_id' => ['required', 'exists:payments,id']]);
        abort_if($transaction->status === 'reconciled', 422, __('This transaction is already reconciled.'));
        $payment = Payment::where('organization_id', $this->organizationId())->whereKey($data['payment_id'])->firstOrFail();
        abort_if(BankTransaction::where('payment_id', $payment->id)->whereKeyNot($transaction->id)->exists(), 422, __('This payment is already matched.'));
        abort_unless(abs((float) $transaction->amount - (float) $payment->amount) < 0.01, 422, __('Transaction and payment amounts must match.'));
        $transaction->update(['payment_id' => $payment->id, 'status' => 'reconciled']);
        $this->logActivity('bank.reconciled', 'Reconciled '.$transaction->bank_reference, $transaction);

        return back()->with('success', __('Bank transaction reconciled.'));
    }

    public function exportStatement(): StreamedResponse
    {
        $rows = BankTransaction::with('payment.invoice')->where('organization_id', $this->organizationId())->latest('transaction_date')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w'); fputcsv($out, ['Reference', 'Date', 'Amount', 'Status', 'Invoice']);
            foreach ($rows as $row) fputcsv($out, [$row->bank_reference, $row->transaction_date->toDateString(), $row->amount, $row->status, $row->payment?->invoice?->number]);
            fclose($out);
        }, 'bank-reconciliation-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }
}
