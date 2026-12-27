<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private array $reports = [
        'income' => 'Income report', 'expenses' => 'Expense report', 'profit-loss' => 'Profit & loss',
        'expense-category' => 'Expenses by category', 'ledger' => 'General ledger', 'deposits' => 'Deposits held',
        'arrears' => 'Arrears ageing', 'property-performance' => 'Property performance', 'rent-roll' => 'Rent roll',
        'property-units' => 'Property units', 'vacancy' => 'Vacancy report', 'lease-expiry' => 'Lease expiry',
        'tenant-history' => 'Tenant history', 'leads-applications' => 'Leads & applications',
        'maintenance' => 'Maintenance report', 'maintainer-performance' => 'Maintainer performance',
    ];

    public function index(): View
    {
        $orgId = $this->organizationId(); $income = Payment::where('organization_id', $orgId)->sum('amount'); $expenses = Expense::where('organization_id', $orgId)->sum('amount');
        $unpaid = Invoice::where('organization_id', $orgId)->where('status', '!=', 'paid')->get();

        return view('reports.index', ['reports' => $this->reports, 'income' => $income, 'expenses' => $expenses, 'profit' => $income - $expenses, 'receivables' => $unpaid->sum(fn ($invoice) => $invoice->balance()), 'vacant' => Unit::whereHas('property', fn ($q) => $q->where('organization_id', $orgId))->where('status', 'vacant')->count()]);
    }

    public function show(Request $request, string $report): View
    {
        abort_unless(isset($this->reports[$report]), 404);
        [$from, $to] = $this->range($request); $data = $this->build($report, $from, $to);

        return view('reports.show', ['report' => $report, 'title' => $this->reports[$report], 'columns' => $data['columns'], 'rows' => $data['rows'], 'from' => $from, 'to' => $to]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        abort_unless(isset($this->reports[$report]), 404);
        [$from, $to] = $this->range($request); $data = $this->build($report, $from, $to);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w'); fputcsv($out, $data['columns']);
            foreach ($data['rows'] as $row) fputcsv($out, $row);
            fclose($out);
        }, $report.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [$data['from'] ?? null, $data['to'] ?? null];
    }

    private function build(string $report, ?string $from, ?string $to): array
    {
        $orgId = $this->organizationId();
        $payments = Payment::with('invoice.tenant', 'invoice.lease.unit.property')->where('organization_id', $orgId)->when($from, fn ($q) => $q->whereDate('paid_at', '>=', $from))->when($to, fn ($q) => $q->whereDate('paid_at', '<=', $to))->latest('paid_at')->get();
        $expenses = Expense::with('property')->where('organization_id', $orgId)->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))->latest('expense_date')->get();
        $leases = Lease::with('tenant', 'unit.property')->where('organization_id', $orgId)->get();
        $units = Unit::with('property', 'activeLease.tenant')->whereHas('property', fn ($q) => $q->where('organization_id', $orgId))->get();
        $invoices = Invoice::with('tenant', 'lease.unit.property')->where('organization_id', $orgId)->where('status', '!=', 'paid')->get();

        return match ($report) {
            'income' => ['columns' => ['Paid at', 'Invoice', 'Tenant', 'Method', 'Reference', 'Amount'], 'rows' => $payments->map(fn ($p) => [$p->paid_at?->format('Y-m-d H:i'), $p->invoice->number, $p->invoice->tenant->name, $p->method, $p->reference, $p->amount])],
            'expenses' => ['columns' => ['Date', 'Property', 'Category', 'Vendor', 'Notes', 'Amount'], 'rows' => $expenses->map(fn ($e) => [$e->expense_date->toDateString(), $e->property?->name, $e->category, $e->vendor, $e->notes, $e->amount])],
            'profit-loss' => ['columns' => ['Metric', 'Amount'], 'rows' => collect([['Recorded income', $payments->sum('amount')], ['Operating expenses', $expenses->sum('amount')], ['Net operating result', $payments->sum('amount') - $expenses->sum('amount')]])],
            'expense-category' => ['columns' => ['Category', 'Transactions', 'Total'], 'rows' => $expenses->groupBy('category')->map(fn ($items, $category) => [$category, $items->count(), $items->sum('amount')])->values()],
            'ledger' => ['columns' => ['Date', 'Entry', 'Reference', 'Debit', 'Credit'], 'rows' => $payments->map(fn ($p) => [$p->paid_at?->toDateString(), 'Payment · '.$p->invoice->tenant->name, $p->invoice->number, '', $p->amount])->concat($expenses->map(fn ($e) => [$e->expense_date->toDateString(), 'Expense · '.$e->vendor, $e->category, $e->amount, '']))->sortByDesc(0)->values()],
            'deposits' => ['columns' => ['Tenant', 'Property', 'Unit', 'Lease status', 'Deposit held'], 'rows' => $leases->map(fn ($l) => [$l->tenant->name, $l->unit->property->name, $l->unit->unit_number, $l->status, $l->deposit])],
            'arrears' => ['columns' => ['Invoice', 'Tenant', 'Property / unit', 'Due date', 'Age bucket', 'Balance'], 'rows' => $invoices->map(fn ($i) => [$i->number, $i->tenant->name, $i->lease->unit->property->name.' '.$i->lease->unit->unit_number, $i->due_date->toDateString(), $this->ageBucket($i), $i->balance()])],
            'property-performance' => ['columns' => ['Property', 'Units', 'Occupancy', 'Income', 'Expenses', 'Net'], 'rows' => Property::withCount('units')->where('organization_id', $orgId)->get()->map(function ($p) use ($units, $payments, $expenses) { $propertyUnits = $units->where('property_id', $p->id); $income = $payments->filter(fn ($payment) => $payment->invoice->lease->unit->property_id === $p->id)->sum('amount'); $cost = $expenses->where('property_id', $p->id)->sum('amount'); return [$p->name, $p->units_count, $propertyUnits->count() ? round($propertyUnits->where('status', 'occupied')->count() / $propertyUnits->count() * 100).'%' : '0%', $income, $cost, $income - $cost]; })],
            'rent-roll' => ['columns' => ['Property', 'Unit', 'Tenant', 'Lease start', 'Lease end', 'Rent', 'Status'], 'rows' => $leases->map(fn ($l) => [$l->unit->property->name, $l->unit->unit_number, $l->tenant->name, $l->starts_on->toDateString(), $l->ends_on->toDateString(), $l->rent, $l->status])],
            'property-units' => ['columns' => ['Property', 'Unit', 'Bedrooms', 'Bathrooms', 'Rent type', 'Rent', 'Status'], 'rows' => $units->map(fn ($u) => [$u->property->name, $u->unit_number, $u->bedrooms, $u->bathrooms, $u->rent_type, $u->rent, $u->status])],
            'vacancy' => ['columns' => ['Property', 'Unit', 'Bedrooms', 'Rent', 'Status'], 'rows' => $units->where('status', 'vacant')->map(fn ($u) => [$u->property->name, $u->unit_number, $u->bedrooms, $u->rent, $u->status])->values()],
            'lease-expiry' => ['columns' => ['Tenant', 'Property', 'Unit', 'Ends on', 'Days remaining', 'Current rent'], 'rows' => $leases->where('status', 'active')->whereBetween('ends_on', [today(), today()->addDays(90)])->map(fn ($l) => [$l->tenant->name, $l->unit->property->name, $l->unit->unit_number, $l->ends_on->toDateString(), today()->diffInDays($l->ends_on), $l->rent])->values()],
            'tenant-history' => ['columns' => ['Tenant', 'Email', 'Property', 'Unit', 'Start', 'End', 'Lease status'], 'rows' => $leases->map(fn ($l) => [$l->tenant->name, $l->tenant->email, $l->unit->property->name, $l->unit->unit_number, $l->starts_on->toDateString(), $l->ends_on->toDateString(), $l->status])],
            'leads-applications' => ['columns' => ['Record', 'Name', 'Email', 'Property', 'Status', 'Created'], 'rows' => Lead::with('property')->where('organization_id', $orgId)->get()->map(fn ($l) => ['Lead', $l->name, $l->email, $l->property?->name, $l->status, $l->created_at->toDateString()])->concat(RentalApplication::with('property')->where('organization_id', $orgId)->get()->map(fn ($a) => ['Application', $a->name, $a->email, $a->property?->name, $a->status, $a->created_at->toDateString()]))],
            'maintenance' => ['columns' => ['Request', 'Property / unit', 'Priority', 'Maintainer', 'Status', 'Cost', 'Hours', 'Rating'], 'rows' => MaintenanceRequest::with('unit.property', 'maintainer')->where('organization_id', $orgId)->latest()->get()->map(fn ($r) => [$r->title, $r->unit->property->name.' '.$r->unit->unit_number, $r->priority, $r->maintainer?->name, $r->status, $r->cost, $r->labor_hours, $r->rating])],
            'maintainer-performance' => ['columns' => ['Maintainer', 'Assigned', 'Completed', 'Completion rate', 'Cost', 'Labor hours', 'Average rating'], 'rows' => User::where('organization_id', $orgId)->where('role', 'maintainer')->get()->map(function ($u) { $jobs = MaintenanceRequest::where('maintainer_id', $u->id)->get(); $completed = $jobs->where('status', 'completed'); return [$u->name, $jobs->count(), $completed->count(), $jobs->count() ? round($completed->count() / $jobs->count() * 100).'%' : '0%', $jobs->sum('cost'), $jobs->sum('labor_hours'), $completed->whereNotNull('rating')->avg('rating')]; })],
        };
    }

    private function ageBucket(Invoice $invoice): string
    {
        if (! $invoice->due_date->isPast()) return 'Current';
        $days = $invoice->due_date->diffInDays(today());
        return match (true) { $days <= 30 => '1–30 days', $days <= 60 => '31–60 days', $days <= 90 => '61–90 days', default => '90+ days' };
    }
}
