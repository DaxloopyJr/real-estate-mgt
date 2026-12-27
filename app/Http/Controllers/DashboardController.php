<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\Document;
use App\Models\Expense;
use App\Models\FacilityBooking;
use App\Models\Inspection;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PreventiveMaintenance;
use App\Models\Property;
use App\Models\RentalApplication;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = Auth::user();
        if ($user->role === 'super_admin' && ! session('active_organization_id')) {
            return $this->superAdminDashboard();
        }

        $role = $user->role === 'super_admin' ? 'owner' : $user->role;
        $data = ['role' => $role];

        if ($user->isManager()) {
            return $this->ownerDashboard($request, $data);
        }
        if ($role === 'tenant') {
            return $this->tenantDashboard($data);
        }
        if ($role === 'maintainer') {
            return $this->maintainerDashboard($data);
        }

        return $this->landlordDashboard($data);
    }

    private function ownerDashboard(Request $request, array $data): View
    {
        $user = Auth::user();
        $orgId = $this->organizationId();
        $properties = Property::withCount(['units', 'units as occupied_units_count' => fn ($q) => $q->where('status', 'occupied')])
            ->where('organization_id', $orgId)->get();
        $units = Unit::whereHas('property', fn ($q) => $q->where('organization_id', $orgId))->get();
        $invoices = Invoice::where('organization_id', $orgId)->get();
        $activeLeases = Lease::with('tenant', 'unit.property')->where('organization_id', $orgId)->where('status', 'active')->get();
        $paymentsMonth = Payment::where('organization_id', $orgId)->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount');
        $invoicedMonth = Invoice::where('organization_id', $orgId)->whereBetween('issue_date', [today()->startOfMonth(), today()->endOfMonth()])->sum('total');
        $expensesMonth = Expense::where('organization_id', $orgId)->whereBetween('expense_date', [today()->startOfMonth(), today()->endOfMonth()])->sum('amount');
        $overdueAll = Invoice::with('tenant', 'lease.unit.property')->where('organization_id', $orgId)
            ->where('status', '!=', 'paid')->where('due_date', '<', today())->orderBy('due_date')->get();
        $pendingAll = $invoices->where('status', '!=', 'paid');
        $openRepairs = MaintenanceRequest::with('unit.property', 'tenant')->where('organization_id', $orgId)->whereNot('status', 'completed')->latest()->get();
        $leasesEnding90 = $activeLeases->whereBetween('ends_on', [today(), today()->addDays(90)])->sortBy('ends_on')->values();
        $leasesEnding30 = $leasesEnding90->where('ends_on', '<=', today()->addDays(30));
        $vacantUnits = Unit::with('property')->whereHas('property', fn ($q) => $q->where('organization_id', $orgId))->where('status', 'vacant')->limit(8)->get();
        $recentPayments = Payment::with('invoice.tenant', 'invoice.lease.unit')->where('organization_id', $orgId)->latest('paid_at')->limit(5)->get();

        $schedule = collect();
        $leasesEnding90->where('ends_on', '<=', today()->addDays(7))->each(fn ($lease) => $schedule->push([
            'date' => $lease->ends_on, 'title' => __('Lease ends: ').$lease->tenant->name,
            'detail' => $lease->unit->property->name.' · '.$lease->unit->unit_number, 'url' => route('leases.index'), 'icon' => 'bi-file-earmark-text',
        ]));
        Inspection::with('unit.property')->where('organization_id', $orgId)->whereBetween('scheduled_at', [now(), now()->addDays(7)])->get()
            ->each(fn ($inspection) => $schedule->push([
                'date' => $inspection->scheduled_at, 'title' => ucfirst(str_replace('_', ' ', $inspection->type)).' inspection',
                'detail' => $inspection->unit->property->name.' · '.$inspection->unit->unit_number, 'url' => route('inspections.index'), 'icon' => 'bi-clipboard2-check',
            ]));
        $openRepairs->whereNotNull('preferred_visit_at')->where('preferred_visit_at', '<=', now()->addDays(7))->each(fn ($repair) => $schedule->push([
            'date' => $repair->preferred_visit_at, 'title' => $repair->title,
            'detail' => $repair->unit->property->name.' · '.$repair->unit->unit_number, 'url' => route('repairs.show', $repair), 'icon' => 'bi-tools',
        ]));
        Lead::where('organization_id', $orgId)->whereNotIn('status', ['closed', 'expired'])->whereBetween('follow_up_at', [now()->subDay(), now()->addDays(7)])->get()
            ->each(fn ($lead) => $schedule->push([
                'date' => $lead->follow_up_at, 'title' => __('Follow up: ').$lead->name,
                'detail' => ucfirst(str_replace('_', ' ', $lead->status)), 'url' => route('applications.index'), 'icon' => 'bi-person-lines-fill',
            ]));

        $ageing = ['1–30 days' => 0.0, '31–60 days' => 0.0, '61–90 days' => 0.0, '90+ days' => 0.0];
        foreach ($overdueAll as $invoice) {
            $days = (int) $invoice->due_date->diffInDays(today(), true);
            $bucket = $days <= 30 ? '1–30 days' : ($days <= 60 ? '31–60 days' : ($days <= 90 ? '61–90 days' : '90+ days'));
            $ageing[$bucket] += $invoice->balance();
        }

        $months = collect(range(0, 5))->map(fn ($index) => now()->subMonths(5 - $index)->startOfMonth());
        $paymentRows = Payment::where('organization_id', $orgId)->where('paid_at', '>=', $months->first())->get(['paid_at', 'amount']);
        $expenseRows = Expense::where('organization_id', $orgId)->where('expense_date', '>=', $months->first())->get(['expense_date', 'amount']);
        $incomeExpense = $months->map(fn ($month) => (object) [
            'label' => $month->format('M'),
            'income' => (float) $paymentRows->filter(fn ($payment) => $payment->paid_at->isSameMonth($month))->sum('amount'),
            'expense' => (float) $expenseRows->filter(fn ($expense) => $expense->expense_date->isSameMonth($month))->sum('amount'),
        ])->values();

        $range = $request->query('range', 'monthly');
        abort_unless(in_array($range, ['monthly', 'yearly', 'custom'], true), 404);
        if ($range === 'yearly') {
            $start = now()->subYears(4)->startOfYear();
            $end = now()->endOfDay();
            $format = 'Y';
        } elseif ($range === 'custom') {
            $validated = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
            $start = Carbon::parse($validated['from'])->startOfDay();
            $end = Carbon::parse($validated['to'])->endOfDay();
            $format = 'Y-m';
        } else {
            $start = $months->first();
            $end = now()->endOfDay();
            $format = 'Y-m';
        }
        $revenueTrend = Payment::where('organization_id', $orgId)->whereBetween('paid_at', [$start, $end])->orderBy('paid_at')->get(['paid_at', 'amount'])
            ->groupBy(fn ($payment) => $payment->paid_at->format($format))
            ->map(fn ($rows, $period) => (object) ['label' => $range === 'yearly' ? $period : Carbon::parse($period.'-01')->format('M Y'), 'total' => (float) $rows->sum('amount')])
            ->values();

        return view('dashboard', $data + [
            'properties' => $properties,
            'propertyCount' => $properties->count(),
            'tenantCount' => $activeLeases->pluck('tenant_id')->unique()->count(),
            'maintainerCount' => User::where('organization_id', $orgId)->where('role', 'maintainer')->where('is_active', true)->count(),
            'unitCount' => $units->count(),
            'occupancy' => $units->count() ? round($units->where('status', 'occupied')->count() / $units->count() * 100) : 0,
            'collected' => $paymentsMonth,
            'invoicedMonth' => $invoicedMonth,
            'collectionRate' => $invoicedMonth > 0 ? min(100, round($paymentsMonth / $invoicedMonth * 100, 1)) : 0,
            'expensesMonth' => $expensesMonth,
            'netMonth' => $paymentsMonth - $expensesMonth,
            'pendingAmount' => $pendingAll->sum(fn ($invoice) => $invoice->balance()),
            'overdueAmount' => $overdueAll->sum(fn ($invoice) => $invoice->balance()),
            'depositHeld' => $activeLeases->sum('deposit'),
            'openRepairs' => $openRepairs->count(),
            'repairPriority' => ['urgent' => $openRepairs->where('priority', 'urgent')->count(), 'high' => $openRepairs->where('priority', 'high')->count(), 'normal' => $openRepairs->where('priority', 'normal')->count(), 'low' => $openRepairs->where('priority', 'low')->count()],
            'leasesEnding30' => $leasesEnding30->count(),
            'documentsExpiring' => Document::where('organization_id', $orgId)->whereNotNull('expires_at')->whereBetween('expires_at', [today(), today()->addDays(30)])->count(),
            'newLeads' => Lead::where('organization_id', $orgId)->where('created_at', '>=', now()->subDays(30))->count(),
            'followupsDue' => Lead::where('organization_id', $orgId)->whereNotIn('status', ['closed', 'expired'])->whereNotNull('follow_up_at')->where('follow_up_at', '<=', now())->count(),
            'applications' => RentalApplication::where('organization_id', $orgId)->whereNot('status', 'approved')->count(),
            'schedule' => $schedule->sortBy('date')->values(),
            'recentPayments' => $recentPayments,
            'overdue' => $overdueAll->take(6),
            'ageing' => $ageing,
            'leasesEnding' => $leasesEnding90->take(6),
            'vacantUnits' => $vacantUnits,
            'unassigned' => $openRepairs->whereNull('maintainer_id')->take(5),
            'monthly' => $incomeExpense,
            'incomeExpense' => $incomeExpense,
            'revenueTrend' => $revenueTrend,
            'range' => $range,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'occupancyByProperty' => $properties,
            'notifications' => AppNotification::where('user_id', $user->id)->latest()->limit(4)->get(),
        ]);
    }

    private function tenantDashboard(array $data): View
    {
        $user = Auth::user();
        $orgId = $this->organizationId();
        $lease = Lease::with('unit.property', 'agreement')->where('tenant_id', $user->id)->where('status', 'active')->first();
        $invoices = $lease ? Invoice::where('lease_id', $lease->id)->where('status', '!=', 'paid')->orderBy('due_date')->get() : collect();

        return view('dashboard', $data + [
            'lease' => $lease,
            'invoices' => $invoices,
            'nextInvoice' => $invoices->first(),
            'daysLeft' => $lease ? max(0, (int) today()->diffInDays($lease->ends_on, false)) : 0,
            'repairs' => MaintenanceRequest::with('maintainer', 'unit.property')->where('tenant_id', $user->id)->latest()->limit(5)->get(),
            'recentPayments' => Payment::with('invoice')->where('tenant_id', $user->id)->latest('paid_at')->limit(5)->get(),
            'nextBooking' => FacilityBooking::with('facility')->where('tenant_id', $user->id)->where('starts_at', '>', now())->orderBy('starts_at')->first(),
            'notices' => Notice::where('organization_id', $orgId)->whereNotNull('published_at')->latest('published_at')->limit(4)->get(),
            'notifications' => AppNotification::where('user_id', $user->id)->latest()->limit(4)->get(),
        ]);
    }

    private function maintainerDashboard(array $data): View
    {
        $user = Auth::user();
        $jobs = MaintenanceRequest::with('unit.property', 'tenant')->where('maintainer_id', $user->id)->latest()->get();
        $open = $jobs->where('status', '!=', 'completed')->sortBy(fn ($job) => array_search($job->priority, ['urgent', 'high', 'normal', 'low'], true))->values();

        return view('dashboard', $data + [
            'todayJobs' => $open,
            'urgentCount' => $open->where('priority', 'urgent')->count(),
            'inProgressCount' => $open->where('status', 'in_progress')->count(),
            'completedCount' => $jobs->where('status', 'completed')->count(),
            'hours' => $jobs->where('status', 'completed')->sum('labor_hours'),
            'assignedProperties' => $jobs->pluck('unit.property')->filter()->unique('id')->values(),
            'preventiveTasks' => PreventiveMaintenance::with('unit.property')->where('maintainer_id', $user->id)->whereBetween('next_run_on', [today(), today()->addDays(14)])->orderBy('next_run_on')->get(),
            'feedback' => $jobs->whereNotNull('rating')->sortByDesc('completed_at')->take(5)->values(),
            'notices' => Notice::where('organization_id', $this->organizationId())->whereNotNull('published_at')->latest('published_at')->limit(4)->get(),
        ]);
    }

    private function landlordDashboard(array $data): View
    {
        $user = Auth::user();
        $propertyIds = Property::where('landlord_id', $user->id)->pluck('id');

        return view('dashboard', $data + [
            'properties' => Property::withCount('units')->where('landlord_id', $user->id)->get(),
            'collected' => Payment::where('organization_id', $this->organizationId())->whereHas('invoice.lease', fn ($q) => $q->where('landlord_id', $user->id))->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
            'unitCount' => Unit::whereIn('property_id', $propertyIds)->count(),
        ]);
    }

    private function superAdminDashboard(): View
    {
        $users = User::query();

        return view('dashboard', [
            'role' => 'super_admin',
            'organizations' => Organization::withCount(['users', 'properties'])->latest()->paginate(8),
            'userCount' => $users->count(),
            'activeUsers' => User::where('is_active', true)->count(),
            'inactiveUsers' => User::where('is_active', false)->count(),
            'roleCount' => User::distinct()->count('role') + Role::count(),
            'permissionCount' => Role::get()->sum(fn ($role) => count($role->permissions ?? [])),
            'rolesBreakdown' => User::select('role')->get()->countBy('role'),
            'organizationCount' => Organization::count(),
            'monthlyVolume' => Payment::where('status', 'approved')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
            'recentActivity' => ActivityLog::with('user')->latest()->limit(6)->get(),
        ]);
    }
}
